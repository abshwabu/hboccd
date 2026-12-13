<?php

use App\Models\User;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Core\Exceptions\ConsolidatedModeWriteException;
use App\Modules\Core\Models\ApprovalRule;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\RoleAssignment;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Services\AccessService;
use App\Modules\Core\Services\Approvals;
use App\Modules\Core\Services\BranchContext;
use App\Modules\Core\Services\DocumentGapDetector;
use App\Modules\Core\Services\DocumentNumber;
use App\Modules\Core\Services\Settings;
use App\Support\BaseDocument;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;

final class AcceptanceBranchDoc extends BaseDocument
{
    protected $table = 'acceptance_branch_docs';

    protected $guarded = [];

    public function approvalDocumentType(): string
    {
        return 'purchase_order';
    }
}

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        RolesAndPermissionsSeeder::class,
        SettingsSeeder::class,
        DocumentSequenceSeeder::class,
    ]);
});

afterEach(function (): void {
    app(BranchContext::class)->clear();
});

it('generates 20 unique sequential numbers across 20 parallel processes without duplicates and detects a seeded gap', function (): void {
    $connection = (string) config('database.default');
    $database = (string) config("database.connections.{$connection}.database");
    $tempSqlite = null;

    if ($connection === 'sqlite' && $database === ':memory:') {
        $tempSqlite = storage_path('framework/testing/concurrent-seq-'.uniqid().'.sqlite');
        touch($tempSqlite);

        $env = array_merge($_ENV, [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => $tempSqlite,
            'DB_SQLITE_BUSY_TIMEOUT' => '15000',
            'DB_SQLITE_JOURNAL_MODE' => 'WAL',
            'DB_SQLITE_TRANSACTION_MODE' => 'IMMEDIATE',
            'CACHE_STORE' => 'array',
            'QUEUE_CONNECTION' => 'sync',
        ]);

        $pdo = new PDO("sqlite:{$tempSqlite}");
        $pdo->exec('PRAGMA journal_mode=WAL; PRAGMA busy_timeout=15000;');
        unset($pdo);

        $migrate = new Process([PHP_BINARY, 'artisan', 'migrate', '--force'], base_path(), $env);
        $migrate->mustRun();

        $seed = new Process([PHP_BINARY, 'artisan', 'db:seed', '--force'], base_path(), $env);
        $seed->mustRun();
    } else {
        $env = array_merge($_ENV, [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => $connection,
            'DB_DATABASE' => $database,
            'CACHE_STORE' => 'array',
            'QUEUE_CONNECTION' => 'sync',
        ]);
    }

    try {
        $workerScript = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('database.default') === 'sqlite') {
    Illuminate\Support\Facades\DB::statement('PRAGMA busy_timeout = 15000');
}
$shaId = App\Modules\Core\Models\Branch::query()->where('code', 'SHA')->value('id');
echo App\Modules\Core\Services\DocumentNumber::next('purchase_order', (int) $shaId);
PHP;

        $processes = [];
        for ($i = 0; $i < 20; $i++) {
            $process = new Process([PHP_BINARY, '-r', $workerScript], base_path(), $env);
            $process->setTimeout(60);
            $process->start();
            $processes[] = $process;
        }

        $numbers = [];
        foreach ($processes as $process) {
            $process->wait();
            expect($process->isSuccessful())->toBeTrue($process->getErrorOutput());
            $numbers[] = trim($process->getOutput());
        }

        sort($numbers);

        expect(array_unique($numbers))->toHaveCount(20)
            ->and($numbers[0])->toBe('SHA-PO-000001')
            ->and($numbers[19])->toBe('SHA-PO-000020');
    } finally {
        if ($tempSqlite !== null) {
            @unlink($tempSqlite);
            @unlink($tempSqlite.'-wal');
            @unlink($tempSqlite.'-shm');
        }
    }

    // Gap report finds a seeded gap on the active test database
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    DocumentNumber::next('goods_receipt', $sha->id);
    DocumentNumber::next('goods_receipt', $sha->id);
    DocumentNumber::next('goods_receipt', $sha->id);
    DB::table('document_numbers')
        ->where('branch_id', $sha->id)
        ->where('type', 'goods_receipt')
        ->where('sequence_number', 2)
        ->delete();

    $gaps = app(DocumentGapDetector::class)->detect('goods_receipt', $sha->id);
    expect($gaps[0]['missing_numbers'])->toBe(['SHA-GRN-000002']);
});

it('enforces branch isolation: SHA user cannot read KOF rows, Owner can, and Consolidated mode is read-only', function (): void {
    Schema::create('acceptance_branch_docs', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('branch_id');
        $table->string('document_no');
        $table->string('status')->default('draft');
        $table->timestamps();
    });

    try {
        $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
        $kof = Branch::query()->where('code', 'KOF')->firstOrFail();
        $access = app(AccessService::class);
        $context = app(BranchContext::class);

        $shaUser = User::factory()->create();
        $shaUser->branches()->attach($sha->id, ['is_default' => true]);
        $access->assignRole($shaUser, 'Storekeeper', $sha->id);

        $owner = User::factory()->create();
        $owner->branches()->attach($sha->id, ['is_default' => true]);
        $access->assignRole($owner, 'Owner/General Manager', null);

        $context->setBranch($sha->id);
        AcceptanceBranchDoc::query()->create(['document_no' => 'SHA-DOC-1']);

        $context->setBranch($kof->id);
        AcceptanceBranchDoc::query()->create(['document_no' => 'KOF-DOC-1']);

        // Shashemene user sees only Shashemene rows
        $context->clear();
        $context->resolveForUser($shaUser);
        expect(AcceptanceBranchDoc::query()->pluck('document_no')->all())->toBe(['SHA-DOC-1']);

        // Owner switches to Kofele and sees Kofele rows, then Consolidated sees both read-only
        $context->switchToBranch($owner, $kof->id);
        expect(AcceptanceBranchDoc::query()->pluck('document_no')->all())->toBe(['KOF-DOC-1']);

        $context->switchToConsolidated($owner);
        expect(AcceptanceBranchDoc::query()->orderBy('id')->pluck('document_no')->all())
            ->toBe(['SHA-DOC-1', 'KOF-DOC-1']);

        expect(fn () => AcceptanceBranchDoc::query()->create(['branch_id' => $sha->id, 'document_no' => 'BLOCKED']))
            ->toThrow(ConsolidatedModeWriteException::class);
    } finally {
        Schema::dropIfExists('acceptance_branch_docs');
    }
});

it('selects approval rules by value tier and applies future-dated settings only on and after their effective date', function (): void {
    Notification::fake();

    Schema::create('acceptance_branch_docs', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('branch_id');
        $table->string('document_no');
        $table->string('status')->default('draft');
        $table->timestamps();
    });

    try {
        $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
        $requester = User::factory()->create();
        app(BranchContext::class)->setBranch($sha->id);

        ApprovalRule::query()->create([
            'document_type' => 'purchase_order',
            'branch_id' => null,
            'min_value' => '10000.00',
            'max_value' => '50000.00',
            'steps' => ['Operations Manager'],
            'is_active' => true,
        ]);

        ApprovalRule::query()->create([
            'document_type' => 'purchase_order',
            'branch_id' => null,
            'min_value' => '50000.01',
            'max_value' => null,
            'steps' => ['Operations Manager', 'Owner/General Manager'],
            'is_active' => true,
        ]);

        $doc = AcceptanceBranchDoc::query()->create(['document_no' => DocumentNumber::next('purchase_order', $sha->id)]);

        expect(Approvals::request($doc, '9999.99', $requester))->toBeNull();

        $tier1 = Approvals::request($doc, '25000.00', $requester);
        expect($tier1?->steps->pluck('role_key')->all())->toBe(['Operations Manager']);

        $tier2 = Approvals::request($doc, '75000.00', $requester);
        expect($tier2?->steps->pluck('role_key')->all())->toBe(['Operations Manager', 'Owner/General Manager']);

        // Future-dated setting is NOT active today, active on and after future date; branch override wins
        $kof = Branch::query()->where('code', 'KOF')->firstOrFail();
        $today = CarbonImmutable::now('Africa/Addis_Ababa')->toDateString();
        $futureDate = CarbonImmutable::now('Africa/Addis_Ababa')->addDays(10)->toDateString();

        Settings::set('returns_window_hours', 72, null, $futureDate);
        Settings::set('returns_window_hours', 24, $sha->id, $futureDate);

        expect(Settings::get('returns_window_hours', $sha->id, $today))->toBe(48)
            ->and(Settings::get('returns_window_hours', $sha->id, $futureDate))->toBe(24)
            ->and(Settings::get('returns_window_hours', $kof->id, $futureDate))->toBe(72);
    } finally {
        Schema::dropIfExists('acceptance_branch_docs');
    }
});

it('audits admin user creation, per-branch role assignment, settings edits, and approval rule edits without leaking passwords', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    $kof = Branch::query()->where('code', 'KOF')->firstOrFail();
    $access = app(AccessService::class);
    $context = app(BranchContext::class);

    $admin = User::factory()->create();
    $access->assignRole($admin, 'Owner/General Manager', null);
    $context->setBranch($sha->id);
    $this->actingAs($admin);

    $newUser = User::factory()->create([
        'username' => 'kof.clerk',
        'password' => 'StrongPass#2026',
    ]);

    $assignment = $access->assignRole($newUser, 'Cashier', $kof->id);
    $context->switchToBranch($admin, $kof->id);
    $setting = Settings::set('returns_window_hours', 36, $kof->id);
    $rule = ApprovalRule::query()->create([
        'document_type' => 'sales_order',
        'branch_id' => $kof->id,
        'min_value' => '100000.00',
        'max_value' => null,
        'steps' => ['Sales Manager'],
        'is_active' => true,
    ]);

    $userAudit = AuditLog::query()->withoutGlobalScope('branch')
        ->where('auditable_type', User::class)
        ->where('auditable_id', $newUser->id)
        ->where('action', 'created')
        ->first();

    expect($userAudit)->not->toBeNull()
        ->and($userAudit?->new_values)->not->toHaveKey('password')
        ->and(AuditLog::query()->withoutGlobalScope('branch')->where('auditable_type', RoleAssignment::class)->where('auditable_id', $assignment->id)->exists())->toBeTrue()
        ->and(AuditLog::query()->withoutGlobalScope('branch')->where('auditable_type', Setting::class)->where('auditable_id', $setting->id)->exists())->toBeTrue()
        ->and(AuditLog::query()->withoutGlobalScope('branch')->where('auditable_type', ApprovalRule::class)->where('auditable_id', $rule->id)->exists())->toBeTrue();
});
