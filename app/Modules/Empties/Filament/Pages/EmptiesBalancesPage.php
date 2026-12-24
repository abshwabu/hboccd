<?php

namespace App\Modules\Empties\Filament\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Empties\Contracts\EmptiesLedgerServiceContract;
use App\Modules\Empties\Contracts\EmptiesServiceContract;
use App\Modules\Empties\DTOs\EmptiesPartyBalanceDTO;
use App\Modules\Empties\Models\EmptiesLedgerEntry;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;

class EmptiesBalancesPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-archive-box';

    protected static ?string $navigationGroup = 'Empties';

    protected static ?string $navigationLabel = 'Empties Balances';

    protected static ?string $title = 'Empties & Returnables Balances';

    protected static ?string $slug = 'empties-balances';

    protected static ?int $navigationSort = 10;

    protected static string $view = 'empties::balances';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && app(AccessServiceContract::class)->can($user, 'empties.empties_ledger.view');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('settleInCash')
                ->label('Settle Balance in Cash')
                ->icon('heroicon-o-banknotes')
                ->visible(function (): bool {
                    $user = auth()->user();

                    return $user instanceof User
                        && app(AccessServiceContract::class)->can($user, 'empties.empties_returns.approve');
                })
                ->form(function (): array {
                    $branchId = (int) (app(BranchContextContract::class)->currentBranchId() ?? 0);

                    return [
                        Select::make('customer_id')
                            ->label('Account Customer')
                            ->options(fn (): array => DB::table('customers')
                                ->where('branch_id', $branchId)
                                ->pluck('name', 'id')
                                ->map(static fn (mixed $v): string => (string) $v)
                                ->all())
                            ->searchable()
                            ->required(),
                        Select::make('empty_case_product_id')
                            ->label('Empty Case SKU')
                            ->options(fn (): array => DB::table('products')
                                ->whereIn('id', DB::table('returnable_links')->whereNotNull('empty_case_product_id')->pluck('empty_case_product_id'))
                                ->pluck('name', 'id')
                                ->map(static fn (mixed $v): string => (string) $v)
                                ->all())
                            ->required(),
                        TextInput::make('cases_to_settle')
                            ->label('Cases to Settle')
                            ->numeric()
                            ->minValue(1)
                            ->required(),
                        Select::make('direction')
                            ->label('Settlement Direction')
                            ->options([
                                'charge_customer' => 'Charge Customer (clears owed empties)',
                                'payout_customer' => 'Payout Customer (refunds deposit)',
                            ])
                            ->default('charge_customer')
                            ->required(),
                        Textarea::make('notes')
                            ->label('Reason / Notes')
                            ->rows(2),
                    ];
                })
                ->action(function (array $data): void {
                    $branchId = (int) (app(BranchContextContract::class)->currentBranchId() ?? 0);
                    $user = auth()->user();
                    if ($branchId <= 0 || ! $user instanceof User) {
                        return;
                    }

                    $result = app(EmptiesServiceContract::class)->settleInCash(
                        branchId: $branchId,
                        customerId: (int) $data['customer_id'],
                        emptyCaseProductId: (int) $data['empty_case_product_id'],
                        casesToSettle: (int) $data['cases_to_settle'],
                        direction: (string) $data['direction'],
                        approver: $user,
                        notes: isset($data['notes']) ? (string) $data['notes'] : null,
                    );

                    Notification::make()
                        ->title('Cash settlement recorded')
                        ->body("{$result['cases_settled']} cases settled for {$result['settlement_etb']} ETB.")
                        ->success()
                        ->send();
                }),
        ];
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
