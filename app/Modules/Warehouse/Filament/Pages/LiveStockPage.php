<?php

namespace App\Modules\Warehouse\Filament\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Warehouse\Contracts\StockQueryServiceContract;
use Filament\Pages\Page;

class LiveStockPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-cube';

    protected static ?string $navigationGroup = 'Warehouse';

    protected static ?string $navigationLabel = 'Live Stock';

    protected static ?string $title = 'Live Stock Views';

    protected static ?string $slug = 'live-stock';

    protected static ?int $navigationSort = 50;

    protected static string $view = 'warehouse::live-stock';

    public string $activeTab = 'sku';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && app(AccessServiceContract::class)->can($user, 'warehouse.stock.view');
    }

    public function setTab(string $tab): void
    {
        if (in_array($tab, ['sku', 'batch', 'location', 'status', 'minmax'], true)) {
            $this->activeTab = $tab;
        }
    }

    public function currentBranchId(): ?int
    {
        return app(BranchContextContract::class)->currentBranchId();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getRows(): array
    {
        $branchId = $this->currentBranchId();
        $queries = app(StockQueryServiceContract::class);

        if ($this->activeTab === 'minmax') {
            return $queries->minMaxStatus($branchId);
        }

        if ($branchId === null) {
            return [];
        }

        return match ($this->activeTab) {
            'batch' => $queries->byBatch($branchId),
            'location' => $queries->byLocation($branchId),
            'status' => $queries->byStatus($branchId),
            default => $queries->bySku($branchId),
        };
    }
}
