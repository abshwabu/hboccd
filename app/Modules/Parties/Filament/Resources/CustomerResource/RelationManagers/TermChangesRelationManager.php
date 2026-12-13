<?php

namespace App\Modules\Parties\Filament\Resources\CustomerResource\RelationManagers;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Parties\Contracts\CustomerAccountServiceContract;
use App\Modules\Parties\Filament\Resources\CustomerResource;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\CustomerTermChange;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

class TermChangesRelationManager extends RelationManager
{
    protected static string $relationship = 'termChanges';

    protected static ?string $title = 'Effective-Dated Credit & Tier Changes';

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('effective_from')->date()->sortable(),
                Tables\Columns\TextColumn::make('effective_to')->date()->placeholder('Open'),
                Tables\Columns\TextColumn::make('credit_limit')->label('Credit Limit (ETB)'),
                Tables\Columns\TextColumn::make('terms_days')->label('Terms (Days)'),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(static fn (string $state): string => match ($state) {
                        CustomerTermChange::STATUS_APPROVED => 'success',
                        CustomerTermChange::STATUS_PENDING => 'warning',
                        CustomerTermChange::STATUS_REJECTED => 'danger',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('proposer.name')->label('Proposed By'),
                Tables\Columns\TextColumn::make('approver.name')->label('Approved By')->placeholder('Pending'),
                Tables\Columns\TextColumn::make('reason')->limit(40),
            ])
            ->headerActions([
                Tables\Actions\Action::make('propose')
                    ->label('Propose Limit / Tier Change')
                    ->icon('heroicon-o-plus-circle')
                    ->form([
                        Forms\Components\TextInput::make('credit_limit')
                            ->label('Proposed Credit Limit (ETB)')
                            ->required()
                            ->numeric(),
                        Forms\Components\TextInput::make('terms_days')
                            ->label('Proposed Terms (Days)')
                            ->required()
                            ->integer()
                            ->minValue(0),
                        Forms\Components\Select::make('price_tier_id')
                            ->label('Proposed Price Tier')
                            ->options(fn (): array => CustomerResource::tierPriceListOptions())
                            ->nullable(),
                        Forms\Components\DatePicker::make('effective_from')
                            ->required()
                            ->default(now()->toDateString()),
                        Forms\Components\TextInput::make('reason')
                            ->required()
                            ->maxLength(255),
                    ])
                    ->action(function (array $data): void {
                        $user = auth()->user();
                        $customer = $this->getOwnerRecord();
                        if (! $user instanceof User || ! $customer instanceof Customer) {
                            return;
                        }

                        app(CustomerAccountServiceContract::class)->proposeTermChange(
                            customer: $customer,
                            proposer: $user,
                            creditLimit: (string) $data['credit_limit'],
                            termsDays: (int) $data['terms_days'],
                            priceTierId: isset($data['price_tier_id']) && $data['price_tier_id'] !== '' ? (int) $data['price_tier_id'] : null,
                            effectiveFrom: (string) $data['effective_from'],
                            reason: (string) $data['reason'],
                        );

                        Notification::make()
                            ->title('Credit / tier change proposed (awaiting manager approval)')
                            ->success()
                            ->send();
                    }),
            ])
            ->actions([
                Tables\Actions\Action::make('approve')
                    ->label('Approve')
                    ->icon('heroicon-o-check')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(static function (CustomerTermChange $record): bool {
                        $user = auth()->user();

                        return $record->isPending()
                            && $user instanceof User
                            && $record->proposed_by !== $user->id
                            && app(AccessServiceContract::class)->can($user, 'parties.customers.approve', $record->branch_id);
                    })
                    ->action(static function (CustomerTermChange $record): void {
                        $user = auth()->user();
                        if (! $user instanceof User) {
                            return;
                        }

                        app(CustomerAccountServiceContract::class)->approveTermChange($record, $user);

                        Notification::make()
                            ->title('Credit / tier change approved')
                            ->success()
                            ->send();
                    }),
            ]);
    }
}
