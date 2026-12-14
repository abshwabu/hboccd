<?php

namespace App\Modules\Empties\Filament\Resources\EmptiesReconciliationRunResource\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Empties\Contracts\EmptiesReconciliationServiceContract;
use App\Modules\Empties\Filament\Resources\EmptiesReconciliationRunResource;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListEmptiesReconciliationRuns extends ListRecords
{
    protected static string $resource = EmptiesReconciliationRunResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('runReconciliation')
                ->label('Run Reconciliation')
                ->icon('heroicon-o-play')
                ->form([
                    DatePicker::make('period_start')
                        ->required()
                        ->default(fn (): string => CarbonImmutable::now('Africa/Addis_Ababa')->subDays(7)->toDateString()),
                    DatePicker::make('period_end')
                        ->required()
                        ->default(fn (): string => CarbonImmutable::now('Africa/Addis_Ababa')->subDay()->toDateString()),
                ])
                ->action(function (array $data): void {
                    $branchId = (int) (app(BranchContextContract::class)->currentBranchId() ?? 0);
                    $user = auth()->user();
                    if ($branchId <= 0 || ! $user instanceof User) {
                        return;
                    }

                    $run = app(EmptiesReconciliationServiceContract::class)->runForBranch(
                        branchId: $branchId,
                        periodStart: (string) $data['period_start'],
                        periodEnd: (string) $data['period_end'],
                        actor: $user,
                    );

                    Notification::make()
                        ->title("Reconciliation {$run->run_no} complete")
                        ->body("Variance: {$run->variance_pct}% (threshold: {$run->threshold_pct}%)")
                        ->status($run->exceeded_threshold ? 'warning' : 'success')
                        ->send();
                }),
        ];
    }
}
