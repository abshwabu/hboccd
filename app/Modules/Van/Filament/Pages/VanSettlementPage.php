<?php

namespace App\Modules\Van\Filament\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Van\Contracts\VanSettlementServiceContract;
use App\Modules\Van\Models\Trip;
use DomainException;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;

class VanSettlementPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-calculator';

    protected static ?string $navigationGroup = 'Van';

    protected static ?string $navigationLabel = 'Van Settlement';

    protected static ?string $title = 'Van Settlement (Cashier)';

    protected static ?string $slug = 'van-settlement';

    protected static string $view = 'filament.pages.van-settlement';

    public ?int $selectedTripId = null;

    public string $countedCash = '0.00';

    public string $countedBank = '0.00';

    public string $collectionsOfOldDebts = '0.00';

    public ?int $storekeeperId = null;

    public ?int $supervisorId = null;

    public string $settlementNotes = '';

    // Credit declaration form fields
    public ?int $declCustomerId = null;

    public ?int $declProductId = null;

    public int $declQtyCases = 1;

    public int $declReturnedEmptyCases = 0;

    public string $declSupportingInvoiceNo = '';

    public static function canAccess(): bool
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return false;
        }

        $branchId = app(BranchContextContract::class)->currentBranchId();

        return app(AccessServiceContract::class)->can($user, 'van.settlements.view', $branchId)
            || app(AccessServiceContract::class)->can($user, 'van.settlements.create', $branchId);
    }

    public function mount(): void
    {
        $first = $this->availableTrips()[0] ?? null;
        if ($first !== null) {
            $this->selectedTripId = (int) $first['id'];
        }
    }

    /**
     * @return list<array{id: int, trip_no: string, vehicle: string, trip_date: string, status: string}>
     */
    public function availableTrips(): array
    {
        $branchId = app(BranchContextContract::class)->currentBranchId();
        $query = Trip::withoutGlobalScopes()->orderByDesc('id')->limit(30);
        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        return $query->get()->map(static fn (Trip $t): array => [
            'id' => $t->id,
            'trip_no' => $t->trip_no,
            'vehicle' => $t->vehicle,
            'trip_date' => $t->trip_date->toDateString(),
            'status' => $t->status,
        ])->values()->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getBreakdownProperty(): ?array
    {
        if ($this->selectedTripId === null) {
            return null;
        }

        $trip = Trip::withoutGlobalScopes()
            ->with(['loadLines', 'emptiesLines', 'creditDeclarations', 'expenses', 'settlement'])
            ->find($this->selectedTripId);

        if ($trip === null) {
            return null;
        }

        return [
            'trip' => $trip,
            'expected' => app(VanSettlementServiceContract::class)->calculateExpected($trip, $this->collectionsOfOldDebts),
        ];
    }

    /**
     * @return array<int, string>
     */
    public function getCustomersOptionsProperty(): array
    {
        $branchId = app(BranchContextContract::class)->currentBranchId();
        $query = DB::table('customers')->where('type', 'account')->where('status', 'active');
        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        return $query->pluck('name', 'id')->map(static fn (mixed $v): string => (string) $v)->all();
    }

    /**
     * @return array<int, string>
     */
    public function getProductsOptionsProperty(): array
    {
        return DB::table('products')->where('status', 'active')->pluck('code', 'id')
            ->map(static fn (mixed $v): string => (string) $v)
            ->all();
    }

    /**
     * @return array<int, string>
     */
    public function getUsersOptionsProperty(): array
    {
        return User::query()->orderBy('name')->pluck('name', 'id')
            ->map(static fn (mixed $v): string => (string) $v)
            ->all();
    }

    public function addCreditDeclaration(): void
    {
        if ($this->selectedTripId === null || $this->declCustomerId === null || $this->declProductId === null) {
            Notification::make()->title('Select trip, customer, and product')->danger()->send();

            return;
        }

        /** @var User $cashier */
        $cashier = auth()->user();
        /** @var Trip $trip */
        $trip = Trip::withoutGlobalScopes()->findOrFail($this->selectedTripId);

        try {
            $emptiesReturned = $this->declReturnedEmptyCases > 0
                ? [['product_id' => $this->declProductId, 'qty_good' => $this->declReturnedEmptyCases]]
                : [];

            app(VanSettlementServiceContract::class)->declareCreditSale($trip, [
                'customer_id' => $this->declCustomerId,
                'lines' => [['product_id' => $this->declProductId, 'qty_cases' => max(1, $this->declQtyCases)]],
                'empties_returned_by_customer' => $emptiesReturned,
                'supporting_invoice_no' => $this->declSupportingInvoiceNo !== '' ? $this->declSupportingInvoiceNo : null,
            ], $cashier);

            $this->declSupportingInvoiceNo = '';
            $this->declReturnedEmptyCases = 0;

            Notification::make()->title('Credit sale declared and posted')->success()->send();
        } catch (DomainException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public function settleTrip(): void
    {
        if ($this->selectedTripId === null || $this->storekeeperId === null) {
            Notification::make()->title('Select trip and storekeeper')->danger()->send();

            return;
        }

        /** @var User $cashier */
        $cashier = auth()->user();
        /** @var Trip $trip */
        $trip = Trip::withoutGlobalScopes()->findOrFail($this->selectedTripId);
        /** @var User $salesman */
        $salesman = User::query()->findOrFail($trip->salesman_id);
        /** @var User $storekeeper */
        $storekeeper = User::query()->findOrFail($this->storekeeperId);
        $supervisor = $this->supervisorId !== null ? User::query()->find($this->supervisorId) : null;

        try {
            $settlement = app(VanSettlementServiceContract::class)->settleAndSign(
                $trip,
                [
                    'counted_cash' => $this->countedCash,
                    'counted_bank' => $this->countedBank,
                    'collections_of_old_debts' => $this->collectionsOfOldDebts,
                    'notes' => $this->settlementNotes !== '' ? $this->settlementNotes : null,
                ],
                $salesman,
                $storekeeper,
                $cashier,
                $supervisor,
            );

            Notification::make()
                ->title("Settlement {$settlement->settlement_no} posted and signed")
                ->success()
                ->send();
        } catch (DomainException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }
}
