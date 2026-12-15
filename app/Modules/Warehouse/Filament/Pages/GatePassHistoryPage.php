<?php

namespace App\Modules\Warehouse\Filament\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;

/**
 * Outbound gate-out / gate-pass history view for security and warehouse supervisors.
 */
class GatePassHistoryPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-shield-check';

    protected static ?string $navigationGroup = 'Warehouse';

    protected static ?string $navigationLabel = 'Outbound Gate Log History';

    protected static ?string $slug = 'gate-pass-history';

    protected static ?int $navigationSort = 67;

    protected static string $view = 'warehouse::gate-pass-history';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && (app(AccessServiceContract::class)->can($user, 'receiving.gate_logs.view')
                || app(AccessServiceContract::class)->can($user, 'warehouse.stock.view'));
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $branchId = (int) (app(BranchContextContract::class)->currentBranchId() ?? 0);

        $passes = $branchId > 0
            ? DB::table('gate_passes')
                ->where('branch_id', $branchId)
                ->orderByDesc('id')
                ->limit(100)
                ->get()
            : collect();

        return [
            'passes' => $passes,
        ];
    }
}
