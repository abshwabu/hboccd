<?php

use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Finance\Contracts\JournalServiceContract;
use App\Modules\Finance\Database\Seeders\ChartOfAccountsSeeder;
use App\Modules\Finance\Models\Account;
use App\Modules\Finance\Models\CostCentre;
use App\Modules\Finance\Models\FiscalPeriod;
use App\Modules\Finance\Models\Journal;
use App\Modules\Parties\Database\Seeders\PartiesReferenceSeeder;
use App\Support\Exceptions\ImmutableDocumentException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        RolesAndPermissionsSeeder::class,
        DocumentSequenceSeeder::class,
        PartiesReferenceSeeder::class,
    ]);

    $this->sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($this->sha->id);

    $bankId = (int) DB::table('banks')->value('id');
    DB::table('bank_accounts')->insert([
        'branch_id' => $this->sha->id,
        'bank_id' => $bankId,
        'account_name' => 'CBO Shashemene Main',
        'account_no' => '1000123456',
        'type' => 'collection',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->seed([ChartOfAccountsSeeder::class]);

    $gmRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');
    $this->gm = User::factory()->create();
    DB::table('role_assignments')->insert([
        'user_id' => $this->gm->id,
        'role_id' => $gmRoleId,
        'branch_id' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
});

test('ChartOfAccountsSeeder seeds trading chart, bank child accounts, cost centres, and 12 open fiscal periods', function (): void {
    expect(Account::query()->where('code', '1010')->exists())->toBeTrue();
    expect(Account::query()->where('code', '1200')->exists())->toBeTrue();
    expect(Account::query()->where('code', '1210')->exists())->toBeTrue();
    expect(Account::query()->where('code', '2020')->exists())->toBeTrue();
    expect(Account::query()->where('code', '2110')->exists())->toBeTrue();
    expect(Account::query()->whereNotNull('bank_account_id')->count())->toBe(1);
    expect(CostCentre::withoutGlobalScopes()->where('branch_id', $this->sha->id)->count())->toBe(4);
    expect(FiscalPeriod::query()->count())->toBe(12);
});

test('JournalService enforces balanced debits=credits, append-only immutability, reversing journals, and locked-period blocking', function (): void {
    /** @var JournalServiceContract $journals */
    $journals = app(JournalServiceContract::class);

    // 1. Unbalanced journal rejected
    expect(fn () => $journals->post($this->sha->id, '2026-12-15', [
        ['account_code' => '1010', 'debit' => '1000.00'],
        ['account_code' => '4010', 'credit' => '999.00'],
    ], null, null, 'Unbalanced test', $this->gm))->toThrow(DomainException::class, 'unbalanced');

    // 2. Non-postable parent account rejected
    expect(fn () => $journals->post($this->sha->id, '2026-12-15', [
        ['account_code' => '1020', 'debit' => '1000.00'],
        ['account_code' => '4010', 'credit' => '1000.00'],
    ], null, null, 'Parent account', $this->gm))->toThrow(DomainException::class, 'not an active postable');

    // 3. Balanced journal posts cleanly
    $journal = $journals->post($this->sha->id, '2026-12-15', [
        ['account_code' => '1010', 'debit' => '7050.00'],
        ['account_code' => '4010', 'credit' => '6130.43'],
        ['account_code' => '2100', 'credit' => '919.57'],
    ], 'sales_invoice', 1, 'Cash sale', $this->gm);

    expect($journal->status)->toBe(Journal::STATUS_POSTED);
    expect($journal->total_debit)->toBe('7050.00');
    expect($journal->total_credit)->toBe('7050.00');
    expect($journal->lines)->toHaveCount(3);

    // 4. Append-only: editing memo or deleting journal/line throws ImmutableDocumentException
    expect(fn () => $journal->update(['memo' => 'Tampered']))->toThrow(ImmutableDocumentException::class);
    expect(fn () => $journal->delete())->toThrow(ImmutableDocumentException::class);
    expect(fn () => $journal->lines->first()->delete())->toThrow(ImmutableDocumentException::class);

    // 5. Reversing journal swaps debits and credits and marks original reversed
    $reversal = $journals->reverse($journal, $this->gm, 'Correction', '2026-12-15');
    expect($reversal->reverses_journal_id)->toBe($journal->id);
    expect($reversal->total_debit)->toBe('7050.00');
    expect($journal->refresh()->status)->toBe(Journal::STATUS_REVERSED);
    expect($journal->reversed_by_journal_id)->toBe($reversal->id);

    // 6. Locking fiscal period blocks posting in that period
    /** @var FiscalPeriod $decPeriod */
    $decPeriod = FiscalPeriod::query()->where('period_no', 12)->firstOrFail();
    $journals->lockPeriod($decPeriod, $this->gm);

    expect(fn () => $journals->post($this->sha->id, '2026-12-20', [
        ['account_code' => '1010', 'debit' => '500.00'],
        ['account_code' => '4010', 'credit' => '500.00'],
    ], null, null, 'Locked period test', $this->gm))->toThrow(DomainException::class, 'locked');
});
