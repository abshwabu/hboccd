<?php

namespace App\Modules\Empties\Filament\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Empties\Contracts\EmptiesLedgerServiceContract;
use App\Modules\Empties\DTOs\EmptiesPartyBalanceDTO;
use App\Modules\Empties\Models\EmptiesLedgerEntry;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;

class EmptiesBalancesPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-archive-box';

    protected static ?string $navigationGroup = 'Empties';

    protected static ?string $navigationLabel = 'Empties Balances';

    protected static ?string $slug = 'empties-balances';

    protected static ?int $navigationSort = 10;

    protected static string $view = 'empties::balances';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && app(AccessServiceContract::class)->can($user, 'empties.empties_ledger.view');
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $branchId = (int) (app(BranchContextContract::class)->currentBranchId() ?? 0);
        $service = app(EmptiesLedgerServiceContract::class);

        $depotStock = $branchId > 0 ? $service->depotStockSummary($branchId) : [];

        $customerBalances = [];
        $bottlerBalances = [];

        if ($branchId > 0) {
            $customerIds = DB::table('empties_ledger')
                ->where('branch_id', $branchId)
                ->where('party_type', EmptiesLedgerEntry::PARTY_CUSTOMER)
                ->whereNotNull('party_id')
                ->distinct()
                ->pluck('party_id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

            foreach ($customerIds as $cid) {
                $name = (string) (DB::table('customers')->where('id', $cid)->value('name') ?? "Customer #{$cid}");
                /** @var EmptiesPartyBalanceDTO $bal */
                $bal = $service->partyBalance($branchId, EmptiesLedgerEntry::PARTY_CUSTOMER, $cid);
                $customerBalances[] = ['name' => $name, 'balance' => $bal];
            }

            $bottlerIds = DB::table('empties_ledger')
                ->where('branch_id', $branchId)
                ->where('party_type', EmptiesLedgerEntry::PARTY_BOTTLER)
                ->whereNotNull('party_id')
                ->distinct()
                ->pluck('party_id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

            foreach ($bottlerIds as $bid) {
                $name = (string) (DB::table('suppliers')->where('id', $bid)->value('name') ?? "Bottler #{$bid}");
                /** @var EmptiesPartyBalanceDTO $bal */
                $bal = $service->partyBalance($branchId, EmptiesLedgerEntry::PARTY_BOTTLER, $bid);
                $bottlerBalances[] = ['name' => $name, 'balance' => $bal];
            }
        }

        return [
            'depotStock' => $depotStock,
            'customerBalances' => $customerBalances,
            'bottlerBalances' => $bottlerBalances,
        ];
    }
}
