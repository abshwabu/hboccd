<?php

namespace App\Modules\Catalog\Filament\Resources;

use App\Models\User;
use App\Modules\Catalog\Contracts\LandedCostCalculatorContract;
use App\Modules\Catalog\Filament\Resources\PriceComponentResource\Pages;
use App\Modules\Catalog\Models\PriceComponent;
use App\Modules\Catalog\Services\PriceApprovalService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Throwable;

class PriceComponentResource extends Resource
{
    protected static ?string $model = PriceComponent::class;

    protected static ?string $navigationIcon = 'heroicon-o-calculator';

    protected static ?string $navigationGroup = 'Purchasing';

    protected static ?int $navigationSort = 10;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Select::make('product_id')->relationship('product', 'name')->searchable()->preload()->required(),
            Forms\Components\TextInput::make('bottler_unit_price')->label('Bottler Unit Price (4 decimals)')->numeric()->required(),
            Forms\Components\TextInput::make('service_charge_per_case')->label('Fixed Service Charge / Case (ETB)')->numeric()->required(),
            Forms\Components\DatePicker::make('effective_from')->required(),
            Forms\Components\DatePicker::make('effective_to')->nullable(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('effective_from', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('product.code')->label('SKU')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('bottler_unit_price')->label('Bottler Price'),
                Tables\Columns\TextColumn::make('service_charge_per_case')->label('Service Charge'),
                Tables\Columns\TextColumn::make('landed_cost_ex_vat')
                    ->label('Landed Ex-VAT')
                    ->state(static function (PriceComponent $record): string {
                        if ($record->approved_by === null || $record->product === null) {
                            return 'Pending';
                        }

                        try {
                            return (string) app(LandedCostCalculatorContract::class)
                                ->forProduct($record->product, $record->effective_from)
                                ->costExVat;
                        } catch (Throwable) {
                            return '—';
                        }
                    }),
                Tables\Columns\TextColumn::make('effective_from')->date()->sortable(),
                Tables\Columns\TextColumn::make('proposer.name')->label('Proposed By')->placeholder('—'),
                Tables\Columns\TextColumn::make('approver.name')->label('Approved By')->placeholder('Pending'),
            ])
            ->actions([
                Tables\Actions\Action::make('approve')
                    ->label('Approve')
                    ->icon('heroicon-o-check-circle')
                    ->visible(fn (PriceComponent $record): bool => $record->approved_by === null && $record->proposed_by !== auth()->id())
                    ->action(function (PriceComponent $record): void {
                        $user = auth()->user();
                        if ($user instanceof User) {
                            app(PriceApprovalService::class)->approvePriceComponent($record, $user);
                        }
                    }),
                Tables\Actions\EditAction::make()
                    ->visible(fn (PriceComponent $record): bool => $record->approved_by === null),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPriceComponents::route('/'),
            'create' => Pages\CreatePriceComponent::route('/create'),
            'edit' => Pages\EditPriceComponent::route('/{record}/edit'),
        ];
    }
}
