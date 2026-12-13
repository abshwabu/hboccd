<?php

namespace App\Modules\Catalog\Filament\Resources\PriceListResource\RelationManagers;

use App\Models\User;
use App\Modules\Catalog\Contracts\LandedCostCalculatorContract;
use App\Modules\Catalog\Models\PriceListItem;
use App\Modules\Catalog\Services\PriceApprovalService;
use App\Support\Rounding;
use Brick\Math\RoundingMode;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Throwable;

class ItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'items';

    protected static ?string $title = 'Selling Prices (with Landed Cost & Margin)';

    public function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Select::make('product_id')->relationship('product', 'name')->searchable()->preload()->required(),
            Forms\Components\TextInput::make('min_qty_cases')->numeric()->default(1)->minValue(1)->required(),
            Forms\Components\TextInput::make('price_pre_vat')->label('Selling Price Pre-VAT (4 decimals)')->numeric()->required(),
            Forms\Components\DatePicker::make('effective_from')->required(),
            Forms\Components\DatePicker::make('effective_to')->nullable(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('product.code')->label('SKU')->searchable(),
                Tables\Columns\TextColumn::make('min_qty_cases')->label('Min Cases'),
                Tables\Columns\TextColumn::make('price_pre_vat')->label('Price Pre-VAT'),
                Tables\Columns\TextColumn::make('landed_cost')
                    ->label('Landed Cost Ex-VAT')
                    ->state(static function (PriceListItem $record): string {
                        if ($record->product === null) {
                            return '—';
                        }

                        try {
                            return (string) app(LandedCostCalculatorContract::class)
                                ->forProduct($record->product, $record->effective_from)
                                ->costExVat;
                        } catch (Throwable) {
                            return '—';
                        }
                    }),
                Tables\Columns\TextColumn::make('margin_pct')
                    ->label('Margin %')
                    ->badge()
                    ->state(static function (PriceListItem $record): string {
                        if ($record->product === null) {
                            return '—';
                        }

                        try {
                            $landed = app(LandedCostCalculatorContract::class)
                                ->forProduct($record->product, $record->effective_from)
                                ->costExVat;
                            $sell = Rounding::money($record->price_pre_vat);

                            if ($sell->isZero()) {
                                return '0.00%';
                            }

                            $pct = Rounding::money(
                                $sell->minus($landed)->multipliedBy(100)->dividedBy($sell, 6, RoundingMode::HalfUp),
                            );

                            return "{$pct}%";
                        } catch (Throwable) {
                            return '—';
                        }
                    })
                    ->color(static fn (string $state): string => str_starts_with($state, '-') ? 'danger' : 'success'),
                Tables\Columns\TextColumn::make('effective_from')->date(),
                Tables\Columns\TextColumn::make('approver.name')->label('Approved By')->placeholder('Pending'),
            ])
            ->headerActions([
                Tables\Actions\CreateAction::make()
                    ->mutateFormDataUsing(static function (array $data): array {
                        $data['proposed_by'] = auth()->id();
                        $data['approved_by'] = null;

                        return $data;
                    })
                    ->after(static function (PriceListItem $record): void {
                        $user = auth()->user();
                        if ($user instanceof User) {
                            app(PriceApprovalService::class)->proposePriceListItem($record, $user);
                        }
                    }),
            ])
            ->actions([
                Tables\Actions\Action::make('approve')
                    ->label('Approve')
                    ->icon('heroicon-o-check-circle')
                    ->visible(fn (PriceListItem $record): bool => $record->approved_by === null && $record->proposed_by !== auth()->id())
                    ->action(function (PriceListItem $record): void {
                        $user = auth()->user();
                        if ($user instanceof User) {
                            app(PriceApprovalService::class)->approvePriceListItem($record, $user);
                        }
                    }),
            ]);
    }
}
