<?php

use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Credit\Filament\Pages\AccountReviewPage;
use App\Modules\Credit\Filament\Pages\AgingAndStatementsPage;
use App\Modules\Credit\Filament\Pages\CollectionsAndChequesPage;
use App\Modules\Credit\Filament\Pages\CustomerReturnsPage;
use App\Modules\Credit\Filament\Pages\PromotionsManagerPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

test('all Module 12 back-office Filament pages are accessible to authorised users and load cleanly', function (): void {
    $this->seed([
        BranchSeeder::class,
        RolesAndPermissionsSeeder::class,
    ]);

    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($sha->id);

    $gmRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');
    $gm = User::factory()->create();
    DB::table('role_assignments')->insert([
        'user_id' => $gm->id,
        'role_id' => $gmRoleId,
        'branch_id' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($gm);

    expect(AccountReviewPage::canAccess())->toBeTrue();
    expect(CollectionsAndChequesPage::canAccess())->toBeTrue();
    expect(AgingAndStatementsPage::canAccess())->toBeTrue();
    expect(CustomerReturnsPage::canAccess())->toBeTrue();
    expect(PromotionsManagerPage::canAccess())->toBeTrue();

    $promoPage = new PromotionsManagerPage;
    $promoPage->name = 'Test Screen Promo';
    $promoPage->createPromotion();
    expect($promoPage->getPromotionsProperty())->toHaveCount(1);
});
