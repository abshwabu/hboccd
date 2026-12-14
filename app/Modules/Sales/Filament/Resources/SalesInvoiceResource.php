<?php

namespace App\Modules\Sales\Filament\Resources;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Sales\Filament\Resources\SalesInvoiceResource\Pages\ListSalesInvoices;
use App\Modules\Sales\Models\SalesInvoice;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class SalesInvoiceResource extends Resource
{
    protected static ?string $model = SalesInvoice::class;

    protected static ?string $navigationIcon = 'heroicon-o-document-currency-dollar';

    protected static ?string $navigationGroup = 'Sales';

    protected static ?string $navigationLabel = 'Sales Invoices';

    protected static ?int $navigationSort = 20;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && app(AccessServiceContract::class)->can($user, 'sales.invoices.view');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('invoice_no')->label('Invoice #')->searchable()->sortable(),
                TextColumn::make('fs_number')->label('FS #')->searchable()->placeholder('—'),
                TextColumn::make('channel')->badge(),
                TextColumn::make('status')->badge()->sortable(),
                TextColumn::make('goods_incl_vat')->label('Full Goods')->money('ETB'),
                TextColumn::make('deposit_total')->label('Deposit')->money('ETB'),
                TextColumn::make('empties_credit_total')->label('Empties Credit')->money('ETB'),
                TextColumn::make('net_due')->label('Net Due')->money('ETB')->weight('bold'),
                TextColumn::make('posted_at')->dateTime()->placeholder('Draft'),
            ])
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSalesInvoices::route('/'),
        ];
    }
}
