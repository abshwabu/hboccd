<?php

use App\Models\User;
use App\Modules\Core\Contracts\AttachmentServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Parties\Contracts\CustomerAccountServiceContract;
use App\Modules\Parties\DTOs\WalkInParty;
use App\Modules\Parties\Filament\Resources\CustomerResource;
use App\Modules\Parties\Models\AuthorisedCollector;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\CustomerTermChange;
use App\Modules\Parties\Models\CustomerVehicle;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        RolesAndPermissionsSeeder::class,
    ]);
});

it('validates WalkInParty value object (CUS-09) and forbids storing walk-ins in customers table', function (): void {
    expect(fn () => WalkInParty::atCounter('   '))
        ->toThrow(InvalidArgumentException::class);

    $walkIn = WalkInParty::atCounter('ETH-ID-998877', 'Abebe Bikila');
    expect($walkIn->idNumber)->toBe('ETH-ID-998877')
        ->and($walkIn->name)->toBe('Abebe Bikila')
        ->and($walkIn->hasCredit())->toBeFalse()
        ->and($walkIn->hasBalance())->toBeFalse()
        ->and(WalkInParty::fromArray($walkIn->toArray())->idNumber)->toBe('ETH-ID-998877');

    $anonymous = WalkInParty::atCounter('ETH-ID-112233');
    expect($anonymous->name)->toBeNull();

    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    expect(fn () => Customer::query()->create([
        'code' => 'WALK-01',
        'name' => 'Walk In Attempt',
        'type' => 'walk_in',
    ]))->toThrow(InvalidArgumentException::class);
});

it('enforces branch isolation, supports vehicles, authorised collectors, and shared private attachments', function (): void {
    Storage::fake('local');

    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    $kofId = (int) DB::table('branches')->where('code', 'KOF')->value('id');
    $branchContext = app(BranchContextContract::class);
    $user = User::factory()->create();

    $branchContext->setBranch($shaId);
    $customer = Customer::query()->create([
        'code' => 'CUST-SHA-001',
        'name' => 'Shashemene Supermart',
        'type' => Customer::TYPE_ACCOUNT,
        'phone' => '+251911223344',
        'id_number' => 'ID-SHA-001',
        'license_no' => 'LIC-2026-01',
    ]);

    CustomerVehicle::query()->create([
        'customer_id' => $customer->id,
        'plate' => 'OR-3-45678',
    ]);

    AuthorisedCollector::query()->create([
        'customer_id' => $customer->id,
        'name' => 'Kebede Tadesse',
        'id_number' => 'COL-ID-77',
        'phone' => '+251922334455',
        'is_active' => true,
    ]);

    $pdf = UploadedFile::fake()->create('trade-license.pdf', 120, 'application/pdf');
    app(AttachmentServiceContract::class)->store($pdf, Customer::class, $customer->id, $shaId, $user);

    expect($customer->vehicles()->count())->toBe(1)
        ->and($customer->authorisedCollectors()->count())->toBe(1)
        ->and(DB::table('attachments')->where('attachable_type', Customer::class)->where('attachable_id', $customer->id)->count())->toBe(1);

    // Kofele branch cannot see Shashemene customer
    $branchContext->setBranch($kofId);
    expect(Customer::query()->where('code', 'CUST-SHA-001')->count())->toBe(0);
});

it('enforces account activation, effective-dated limit/tier changes, SoD Rule 10, and audit logging', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $salesMgrRoleId = (int) DB::table('roles')->where('name', 'Sales Manager')->value('id');
    $ownerRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');
    $orderDeskRoleId = (int) DB::table('roles')->where('name', 'Order Desk')->value('id');

    $orderDesk = User::factory()->create();
    $managerA = User::factory()->create();
    $managerB = User::factory()->create();

    DB::table('role_assignments')->insert([
        ['user_id' => $orderDesk->id, 'role_id' => $orderDeskRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $managerA->id, 'role_id' => $salesMgrRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $managerB->id, 'role_id' => $ownerRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $tierAId = (int) DB::table('price_lists')->insertGetId([
        'name' => 'Gold Tier',
        'channel' => 'tier',
        'tier_code' => 'GOLD',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $tierBId = (int) DB::table('price_lists')->insertGetId([
        'name' => 'Platinum Tier',
        'channel' => 'tier',
        'tier_code' => 'PLATINUM',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $customer = Customer::query()->create([
        'code' => 'CUST-002',
        'name' => 'Bole Hotel',
        'type' => Customer::TYPE_ACCOUNT,
        'status' => Customer::STATUS_PENDING,
    ]);

    $service = app(CustomerAccountServiceContract::class);

    // Order Desk cannot activate account
    expect(fn () => $service->activateAccount($customer, $orderDesk, '50000.00', 14, $tierAId, '2026-01-01'))
        ->toThrow(AuthorizationException::class);

    // Manager A activates account with initial limit, terms, and tier
    $service->activateAccount($customer, $managerA, '50000.00', 14, $tierAId, '2026-01-01');
    $customer->refresh();

    expect($customer->status)->toBe(Customer::STATUS_ACTIVE)
        ->and($customer->credit_limit)->toBe('50000.00')
        ->and($customer->terms_days)->toBe(14)
        ->and($customer->price_tier_id)->toBe($tierAId);

    // Manager A proposes a future limit & tier increase effective 2027-01-01
    $proposal = $service->proposeTermChange(
        customer: $customer,
        proposer: $managerA,
        creditLimit: '120000.00',
        termsDays: 30,
        priceTierId: $tierBId,
        effectiveFrom: '2027-01-01',
        reason: 'Annual volume growth',
    );

    // Pending proposal does NOT affect effectiveTerms
    $beforeApproval = $service->effectiveTerms($customer, '2027-02-01');
    expect((string) $beforeApproval->creditLimit)->toBe('50000.00')
        ->and($beforeApproval->tierCode)->toBe('GOLD');

    // Proposer cannot self-approve (SoD Rule 10)
    expect(fn () => $service->approveTermChange($proposal, $managerA))
        ->toThrow(AuthorizationException::class);

    // Manager B approves
    $approved = $service->approveTermChange($proposal, $managerB);
    expect($approved->status)->toBe(CustomerTermChange::STATUS_APPROVED);

    // Before effective_from -> still 50,000 / GOLD
    $in2026 = $service->effectiveTerms($customer, '2026-12-31');
    expect((string) $in2026->creditLimit)->toBe('50000.00')
        ->and($in2026->termsDays)->toBe(14)
        ->and($in2026->tierCode)->toBe('GOLD');

    // On and after effective_from -> 120,000 / 30 days / PLATINUM
    $in2027 = $service->effectiveTerms($customer, '2027-01-01');
    expect((string) $in2027->creditLimit)->toBe('120000.00')
        ->and($in2027->termsDays)->toBe(30)
        ->and($in2027->tierCode)->toBe('PLATINUM');

    // Audited
    expect(DB::table('audit_logs')->where('auditable_type', Customer::class)->where('auditable_id', $customer->id)->count())->toBeGreaterThanOrEqual(2)
        ->and(DB::table('audit_logs')->where('auditable_type', CustomerTermChange::class)->count())->toBeGreaterThanOrEqual(2);
});

it('discovers CustomerResource and restricts phone and ID visibility to roles with parties.customers.view_pii', function (): void {
    $panel = Filament::getPanel('admin');
    expect($panel->getResources())->toContain(CustomerResource::class);

    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $salesMgrRoleId = (int) DB::table('roles')->where('name', 'Sales Manager')->value('id');
    $vanRoleId = (int) DB::table('roles')->where('name', 'Salesman/Van driver')->value('id');

    $manager = User::factory()->create();
    $vanDriver = User::factory()->create();

    DB::table('role_assignments')->insert([
        ['user_id' => $manager->id, 'role_id' => $salesMgrRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $vanDriver->id, 'role_id' => $vanRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
    ]);

    Customer::query()->create([
        'code' => 'CUST-PII-01',
        'name' => 'Privacy Test Shop',
        'type' => Customer::TYPE_ACCOUNT,
        'phone' => '+251988776655',
        'id_number' => 'SECRET-ID-9900',
    ]);

    // Sales Manager has parties.customers.view_pii -> sees phone & ID
    $this->actingAs($manager)
        ->withSession(['core.branch_id' => $shaId])
        ->get('/admin/customers')
        ->assertOk()
        ->assertSee('Privacy Test Shop')
        ->assertSee('+251988776655')
        ->assertSee('SECRET-ID-9900');

    // Salesman/Van driver has parties.customers.view but NOT view_pii -> phone & ID hidden
    $this->actingAs($vanDriver)
        ->withSession(['core.branch_id' => $shaId])
        ->get('/admin/customers')
        ->assertOk()
        ->assertSee('Privacy Test Shop')
        ->assertDontSee('+251988776655')
        ->assertDontSee('SECRET-ID-9900');
});
