<?php

use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Parties\Database\Seeders\PartiesReferenceSeeder;
use App\Modules\Parties\Filament\Resources\BankResource;
use App\Modules\Parties\Filament\Resources\ReasonCodeResource;
use App\Modules\Parties\Filament\Resources\RouteResource;
use App\Modules\Parties\Filament\Resources\SupplierResource;
use App\Modules\Parties\Models\Bank;
use App\Modules\Parties\Models\BankAccount;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Outlet;
use App\Modules\Parties\Models\ReasonCode;
use App\Modules\Parties\Models\Route;
use App\Modules\Parties\Models\Supplier;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        RolesAndPermissionsSeeder::class,
        PartiesReferenceSeeder::class,
    ]);
});

it('seeds East Africa Bottling S.C. with plants, CBO and Awash Bank, and all required reason codes', function (): void {
    $bottler = Supplier::query()->where('code', 'EABSC')->firstOrFail();
    expect($bottler->name)->toBe('East Africa Bottling S.C.')
        ->and($bottler->type)->toBe(Supplier::TYPE_BOTTLER)
        ->and($bottler->plants()->count())->toBeGreaterThanOrEqual(4);

    $bankNames = Bank::query()->pluck('name')->all();
    expect($bankNames)->toContain('Commercial Bank of Oromia')
        ->toContain('Awash Bank');

    // Stock-count A..G
    $stockCountCodes = ReasonCode::query()
        ->where('type', ReasonCode::TYPE_STOCK_COUNT)
        ->pluck('label', 'code')
        ->all();
    expect($stockCountCodes)->toMatchArray([
        'A' => 'Counting error',
        'B' => 'Breakage',
        'C' => 'Receiving error',
        'D' => 'Picking or loading error',
        'E' => 'Expired',
        'F' => 'Unexplained or suspected theft',
        'G' => 'Other',
    ]);

    // Short-pick S, D, L, O
    $shortPickCodes = ReasonCode::query()
        ->where('type', ReasonCode::TYPE_SHORT_PICK)
        ->pluck('label', 'code')
        ->all();
    expect($shortPickCodes)->toMatchArray([
        'S' => 'Stock-out',
        'D' => 'Damaged',
        'L' => 'Lost or missing',
        'O' => 'Other',
    ]);

    // Adjustment and loss reasons exist
    expect(ReasonCode::query()->where('type', ReasonCode::TYPE_ADJUSTMENT)->count())->toBeGreaterThanOrEqual(4)
        ->and(ReasonCode::query()->where('type', ReasonCode::TYPE_LOSS)->count())->toBeGreaterThanOrEqual(4);
});

it('enforces branch isolation on bank_accounts, routes, and outlets', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    $kofId = (int) DB::table('branches')->where('code', 'KOF')->value('id');
    $branchContext = app(BranchContextContract::class);
    $cbo = Bank::query()->where('code', 'CBO')->firstOrFail();

    $branchContext->setBranch($shaId);

    $account = BankAccount::query()->create([
        'bank_id' => $cbo->id,
        'account_name' => 'Shashemene Collection',
        'account_no' => '1000123456789',
        'type' => BankAccount::TYPE_COLLECTION,
    ]);

    $route = Route::query()->create([
        'code' => 'SHA-R01',
        'name' => 'Shashemene Town Center',
    ]);

    $customer = Customer::query()->create([
        'code' => 'CUST-R01',
        'name' => 'Town Center Minimarket',
        'route_id' => $route->id,
    ]);

    $outlet = Outlet::query()->create([
        'route_id' => $route->id,
        'customer_id' => $customer->id,
        'code' => 'OUT-001',
        'name' => 'Main Square Kiosk',
    ]);

    expect($account->branch_id)->toBe($shaId)
        ->and($route->branch_id)->toBe($shaId)
        ->and($outlet->branch_id)->toBe($shaId)
        ->and($customer->route?->code)->toBe('SHA-R01');

    // Switch to Kofele -> Shashemene accounts/routes/outlets invisible
    $branchContext->setBranch($kofId);
    expect(BankAccount::query()->where('account_no', '1000123456789')->count())->toBe(0)
        ->and(Route::query()->where('code', 'SHA-R01')->count())->toBe(0)
        ->and(Outlet::query()->where('code', 'OUT-001')->count())->toBe(0);
});

it('discovers and renders Supplier, Bank, Route, and ReasonCode Filament maintenance screens', function (): void {
    $panel = Filament::getPanel('admin');
    expect($panel->getResources())
        ->toContain(SupplierResource::class)
        ->toContain(BankResource::class)
        ->toContain(RouteResource::class)
        ->toContain(ReasonCodeResource::class);

    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    $ownerRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');
    $owner = User::factory()->create();

    DB::table('role_assignments')->insert([
        'user_id' => $owner->id,
        'role_id' => $ownerRoleId,
        'branch_id' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($owner)->withSession(['core.branch_id' => $shaId])
        ->get('/admin/suppliers')
        ->assertOk()
        ->assertSee('East Africa Bottling S.C.');

    $this->actingAs($owner)->withSession(['core.branch_id' => $shaId])
        ->get('/admin/banks')
        ->assertOk()
        ->assertSee('Commercial Bank of Oromia')
        ->assertSee('Awash Bank');

    $this->actingAs($owner)->withSession(['core.branch_id' => $shaId])
        ->get('/admin/routes')
        ->assertOk();

    $this->actingAs($owner)->withSession(['core.branch_id' => $shaId])
        ->get('/admin/reason-codes')
        ->assertOk()
        ->assertSee('Counting error')
        ->assertSee('Stock-out');
});
