<?php

namespace App\Modules\Purchasing\Filament\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Purchasing\Contracts\ReplenishmentSuggesterContract;
use App\Modules\Purchasing\DTOs\ReplenishmentSuggestionDTO;
use App\Modules\Warehouse\Contracts\StockQueryServiceContract;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

class ReplenishmentPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-arrow-path';

    protected static ?string $navigationGroup = 'Purchasing';

    protected static ?string $navigationLabel = 'Replenishment';

    protected static ?string $title = 'Replenishment Suggestions';

    protected static ?string $slug = 'replenishment';

    protected static ?int $navigationSort = 5;

    protected static string $view = 'purchasing::replenishment';

    public int $windowDays = 30;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && app(AccessServiceContract::class)->can($user, 'purchasing.purchase_orders.view');
    }

    /**
     * @return list<ReplenishmentSuggestionDTO>
     */
    public function getSuggestions(): array
    {
        $branchId = app(BranchContextContract::class)->currentBranchId();
        if ($branchId === null) {
            return [];
        }

        return app(ReplenishmentSuggesterContract::class)->suggestForBranch($branchId, [
            'window_days' => max(1, $this->windowDays),
        ]);
    }

    public function formatQty(int $units, int $unitsPerCase): string
    {
        return app(StockQueryServiceContract::class)->formatQty($units, $unitsPerCase);
    }

    public function createDraftPoFromAll(): void
    {
        $user = auth()->user();
        $branchId = app(BranchContextContract::class)->currentBranchId();

        if (! $user instanceof User || $branchId === null) {
            Notification::make()->title('Select a branch first')->warning()->send();

            return;
        }

        $suggestions = $this->getSuggestions();
        if ($suggestions === []) {
            Notification::make()->title('No replenishment suggestions to order')->warning()->send();

            return;
        }

        $items = array_map(
            static fn (ReplenishmentSuggestionDTO $s): array => [
                'product_id' => $s->productId,
                'qty_cases' => $s->suggestedCases,
            ],
            $suggestions,
        );

        $po = app(ReplenishmentSuggesterContract::class)->createDraftPo($branchId, $items, $user);

        Notification::make()
            ->title("Draft PO {$po->po_no} created with ".count($items).' line(s)')
            ->success()
            ->send();
    }
}
