<?php

namespace App\Modules\Core\Filament\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Models\AuditLog;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;

class DowntimeAuditReport extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-clock';

    protected static ?string $navigationGroup = 'Reports';

    protected static ?string $navigationLabel = 'Downtime / Late Entries';

    protected static ?string $title = 'Downtime & Backdated Entries Audit Report';

    protected static ?int $navigationSort = 20;

    protected static ?string $slug = 'downtime-audit-report';

    protected static string $view = 'filament.pages.downtime-audit-report';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return false;
        }

        $access = app(AccessServiceContract::class);

        return $access->can($user, 'reporting.reports.view')
            || $access->can($user, 'core.audit_logs.view');
    }

    /**
     * @return Collection<int, AuditLog>
     */
    public function getLateEntriesProperty(): Collection
    {
        return AuditLog::query()
            ->with(['branch', 'user'])
            ->where('is_late_entry', true)
            ->orderByDesc('occurred_at')
            ->get();
    }
}
