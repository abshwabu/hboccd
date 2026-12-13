<?php

namespace App\Modules\Core\Filament\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Services\DocumentGapDetector;
use Filament\Pages\Page;

class DocumentGapReport extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-document-magnifying-glass';

    protected static ?string $navigationGroup = 'Reports';

    protected static ?string $navigationLabel = 'Document Number Gaps';

    protected static ?string $title = 'Document Number Gap Report';

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'document-gap-report';

    protected static string $view = 'filament.pages.document-gap-report';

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
     * @return list<array{
     *     branch_id: int,
     *     branch_code: string,
     *     type: string,
     *     prefix: string,
     *     expected_max: int,
     *     missing_numbers: list<string>,
     *     missing_count: int,
     * }>
     */
    public function getReportRowsProperty(): array
    {
        $branchId = app(BranchContextContract::class)->currentBranchId();

        return app(DocumentGapDetector::class)->detect(branchId: $branchId);
    }
}
