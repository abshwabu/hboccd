<?php

namespace App\Modules\Purchasing\Filament\Resources;

use App\Modules\Purchasing\Filament\Resources\CreditNoteResource\Pages;
use App\Modules\Purchasing\Models\CreditNote;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class CreditNoteResource extends Resource
{
    protected static ?string $model = CreditNote::class;

    protected static ?string $navigationGroup = 'Purchasing';

    protected static ?string $navigationIcon = 'heroicon-o-receipt-refund';

    protected static ?int $navigationSort = 35;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Select::make('supplier_id')
                ->label('Supplier')
                ->options(fn (): array => PurchaseOrderResource::supplierOptions())
                ->required(),
            Forms\Components\TextInput::make('credit_note_no')->required()->maxLength(100),
            Forms\Components\DatePicker::make('credit_date')->default(now()->toDateString())->required(),
            Forms\Components\TextInput::make('amount')->label('Amount (ETB)')->numeric()->required(),
            Forms\Components\Select::make('claim_id')
                ->relationship('claim', 'claim_no')
                ->searchable()
                ->preload()
                ->nullable(),
            Forms\Components\Select::make('applied_to_invoice_id')
                ->label('Applied to Supplier Invoice')
                ->relationship('appliedInvoice', 'supplier_invoice_no')
                ->searchable()
                ->preload()
                ->nullable(),
            Forms\Components\Textarea::make('notes')->rows(2)->columnSpanFull(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('credit_note_no')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('credit_date')->date()->sortable(),
                Tables\Columns\TextColumn::make('amount')->label('Amount (ETB)')->numeric(decimalPlaces: 2),
                Tables\Columns\TextColumn::make('claim.claim_no')->label('Claim')->placeholder('—'),
                Tables\Columns\TextColumn::make('appliedInvoice.supplier_invoice_no')->label('Applied Invoice')->placeholder('—'),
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
            'index' => Pages\ListCreditNotes::route('/'),
            'create' => Pages\CreateCreditNote::route('/create'),
            'edit' => Pages\EditCreditNote::route('/{record}/edit'),
        ];
    }
}
