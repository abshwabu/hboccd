<?php

namespace App\Modules\Purchasing\Filament\Resources;

use App\Modules\Core\Filament\Components\AttachmentUpload;
use App\Modules\Purchasing\Filament\Resources\ClaimResource\Pages;
use App\Modules\Purchasing\Models\Claim;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class ClaimResource extends Resource
{
    protected static ?string $model = Claim::class;

    protected static ?string $navigationGroup = 'Purchasing';

    protected static ?string $navigationIcon = 'heroicon-o-exclamation-triangle';

    protected static ?int $navigationSort = 30;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('claim_no')->disabled()->dehydrated(false)->placeholder('Auto-generated'),
            Forms\Components\Select::make('supplier_id')
                ->label('Supplier')
                ->options(fn (): array => PurchaseOrderResource::supplierOptions())
                ->required(),
            Forms\Components\Select::make('claim_type')
                ->options([
                    Claim::TYPE_SHORTAGE => 'Shortage',
                    Claim::TYPE_DAMAGE => 'Damage',
                    Claim::TYPE_QUALITY => 'Quality',
                    Claim::TYPE_EXPIRY => 'Expiry',
                ])
                ->required(),
            Forms\Components\TextInput::make('qty_cases')->integer()->minValue(0)->default(0),
            Forms\Components\TextInput::make('amount')->label('Claim Amount (ETB)')->numeric()->required(),
            Forms\Components\DatePicker::make('delivery_date')->required(),
            Forms\Components\DatePicker::make('deadline')->required(),
            Forms\Components\Select::make('status')
                ->options([
                    Claim::STATUS_OPEN => 'Open',
                    Claim::STATUS_SUBMITTED => 'Submitted',
                    Claim::STATUS_ACCEPTED => 'Accepted',
                    Claim::STATUS_REJECTED => 'Rejected',
                    Claim::STATUS_CREDITED => 'Credited',
                ])
                ->default(Claim::STATUS_OPEN)
                ->required(),
            Forms\Components\TagsInput::make('batch_codes')->label('Affected Batch Codes'),
            AttachmentUpload::make('claim_photos')->label('Evidence Photos')->dehydrated(false),
            Forms\Components\Textarea::make('notes')->rows(2)->columnSpanFull(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('claim_no')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('claim_type')->badge(),
                Tables\Columns\TextColumn::make('qty_cases')->label('Cases'),
                Tables\Columns\TextColumn::make('amount')->label('Amount (ETB)')->numeric(decimalPlaces: 2),
                Tables\Columns\TextColumn::make('deadline')->date()->sortable(),
                Tables\Columns\TextColumn::make('status')->badge(),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
            ]);
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => Pages\ListClaims::route('/'),
            'create' => Pages\CreateClaim::route('/create'),
            'edit' => Pages\EditClaim::route('/{record}/edit'),
        ];
    }
}
