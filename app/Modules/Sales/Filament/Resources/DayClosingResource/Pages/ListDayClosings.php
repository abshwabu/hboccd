<?php

namespace App\Modules\Sales\Filament\Resources\DayClosingResource\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Sales\Contracts\DayClosingServiceContract;
use App\Modules\Sales\Filament\Resources\DayClosingResource;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListDayClosings extends ListRecords
{
    protected static string $resource = DayClosingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('closeDay')
                ->label('Co-Sign & Close Day')
                ->icon('heroicon-o-check-badge')
                ->form([
                    DatePicker::make('business_date')
                        ->required()
                        ->default(fn (): string => CarbonImmutable::now('Africa/Addis_Ababa')->toDateString()),
                    Select::make('cashier_id')
                        ->label('Cashier (SoD Rule 7: must differ from Supervisor)')
                        ->options(fn (): array => User::query()->pluck('name', 'id')->map(static fn (mixed $v): string => (string) $v)->all())
                        ->searchable()
                        ->required(),
                    TextInput::make('counted_cash')->label('Counted Cash (ETB)')->numeric()->required(),
                    TextInput::make('confirmed_bank')->label('Confirmed Bank (ETB)')->numeric()->required(),
                    Checkbox::make('cash_and_bank_reconciled')->label('Cash and bank receipts reconciled vs system')->required(),
                    Checkbox::make('stock_issued_matches_docs')->label('Stock issued matches delivery notes & gate passes')->required(),
                    Checkbox::make('empties_counted_matches_records')->label('Empties counted match recorded receipts')->required(),
                    Checkbox::make('gate_log_matches_passes')->label('Security gate log matches issued gate passes')->required(),
                    Checkbox::make('uncollected_orders_listed')->label('Paid-but-uncollected orders reviewed & listed')->required(),
                    Checkbox::make('voids_reviewed')->label('All voids & reversals reviewed')->required(),
                    Textarea::make('notes')->rows(2),
                ])
                ->action(function (array $data): void {
                    $branchId = (int) (app(BranchContextContract::class)->currentBranchId() ?? 0);
                    $supervisor = auth()->user();
                    if ($branchId <= 0 || ! $supervisor instanceof User) {
                        return;
                    }

                    /** @var User $cashier */
                    $cashier = User::query()->findOrFail((int) $data['cashier_id']);

                    $closed = app(DayClosingServiceContract::class)->closeDay(
                        branchId: $branchId,
                        businessDate: (string) $data['business_date'],
                        countedCash: (string) $data['counted_cash'],
                        confirmedBank: (string) $data['confirmed_bank'],
                        checklistAnswers: [
                            'cash_and_bank_reconciled' => (bool) ($data['cash_and_bank_reconciled'] ?? false),
                            'stock_issued_matches_docs' => (bool) ($data['stock_issued_matches_docs'] ?? false),
                            'empties_counted_matches_records' => (bool) ($data['empties_counted_matches_records'] ?? false),
                            'gate_log_matches_passes' => (bool) ($data['gate_log_matches_passes'] ?? false),
                            'uncollected_orders_listed' => (bool) ($data['uncollected_orders_listed'] ?? false),
                            'voids_reviewed' => (bool) ($data['voids_reviewed'] ?? false),
                        ],
                        cashier: $cashier,
                        supervisor: $supervisor,
                        notes: isset($data['notes']) ? (string) $data['notes'] : null,
                    );

                    Notification::make()
                        ->title("Business day {$closed->business_date->toDateString()} closed")
                        ->body("Cash variance: {$closed->cash_variance} ETB · Bank variance: {$closed->bank_variance} ETB")
                        ->success()
                        ->send();
                }),
        ];
    }
}
