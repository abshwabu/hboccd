<?php

namespace App\Modules\Receiving\Filament\Resources;

use App\Models\User;
use App\Modules\Receiving\Contracts\GrnPostingServiceContract;
use App\Modules\Receiving\Filament\Resources\GoodsReceiptResource\Pages;
use App\Modules\Receiving\Models\GoodsReceipt;
use App\Modules\Receiving\Models\GoodsReceiptLine;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use Throwable;

class GoodsReceiptResource extends Resource
{
    protected static ?string $model = GoodsReceipt::class;

    protected static ?string $navigationIcon = 'heroicon-o-inbox-arrow-down';

    protected static ?string $navigationGroup = 'Operations';

    protected static ?string $navigationLabel = 'Goods Receipts (GRN)';

    protected static ?int $navigationSort = 13;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('GRN Header')->schema([
                Infolists\Components\TextEntry::make('grn_no')->label('GRN No'),
                Infolists\Components\TextEntry::make('status')->badge(),
                Infolists\Components\TextEntry::make('gateLog.truck_plate')->label('Truck Plate'),
                Infolists\Components\TextEntry::make('received_at')->dateTime('Y-m-d H:i'),
                Infolists\Components\IconEntry::make('is_unordered')->boolean()->label('Unordered'),
                Infolists\Components\IconEntry::make('requires_supervisor_signoff')->boolean()->label('Supervisor Sign-Off Required'),
                Infolists\Components\TextEntry::make('storekeeper.name')->label('Storekeeper'),
                Infolists\Components\TextEntry::make('supervisor.name')->label('Supervisor')->placeholder('—'),
            ])->columns(4),
            Infolists\Components\Section::make('Count & Comparison')->schema([
                Infolists\Components\RepeatableEntry::make('lines')
                    ->schema([
                        Infolists\Components\TextEntry::make('product_id')
                            ->label('SKU')
                            ->formatStateUsing(static fn (int $state): string => (string) (DB::table('products')->where('id', $state)->value('code') ?? "SKU #{$state}")),
                        Infolists\Components\TextEntry::make('ordered_qty')
                            ->label('Ordered')
                            ->visible(static fn (GoodsReceiptLine $record): bool => $record->goodsReceipt->status !== GoodsReceipt::STATUS_DRAFT),
                        Infolists\Components\TextEntry::make('delivery_note_qty')
                            ->label('On Delivery Note')
                            ->visible(static fn (GoodsReceiptLine $record): bool => $record->goodsReceipt->status !== GoodsReceipt::STATUS_DRAFT),
                        Infolists\Components\TextEntry::make('counted_qty')->label('Received (Counted)')->placeholder('Pending'),
                        Infolists\Components\TextEntry::make('accepted_qty')->label('Accepted'),
                        Infolists\Components\TextEntry::make('damaged_or_rejected')
                            ->label('Damaged / Rejected')
                            ->getStateUsing(static fn (GoodsReceiptLine $record): int => max(0, (int) ($record->counted_qty ?? 0) - $record->accepted_qty)),
                        Infolists\Components\TextEntry::make('decision')->badge(),
                        Infolists\Components\IconEntry::make('shelf_life_flagged')->boolean()->label('Shelf-Life Flag'),
                    ])
                    ->columns(4),
            ]),
            Infolists\Components\Section::make('Returnables Balance')->schema([
                Infolists\Components\TextEntry::make('empties_balance.total_received')->label('Empties Received')->placeholder('0'),
                Infolists\Components\TextEntry::make('empties_balance.total_returned')->label('Empties Returned')->placeholder('0'),
                Infolists\Components\TextEntry::make('empties_balance.net_balance')->label('Net Balance')->placeholder('0'),
                Infolists\Components\TextEntry::make('empties_balance.direction')->label('Direction')->badge()->placeholder('balanced'),
            ])->columns(4),
            Infolists\Components\Section::make('Sign-Offs')->schema([
                Infolists\Components\RepeatableEntry::make('signoffs')
                    ->schema([
                        Infolists\Components\TextEntry::make('role_label')->label('Role')->badge(),
                        Infolists\Components\TextEntry::make('signer_name')->label('Signed By'),
                        Infolists\Components\TextEntry::make('method')->label('Method'),
                        Infolists\Components\TextEntry::make('signed_at')->dateTime('Y-m-d H:i'),
                    ])
                    ->columns(4),
            ]),
            Infolists\Components\Section::make('Linked Supplier Claims')->schema([
                Infolists\Components\TextEntry::make('linked_claims')
                    ->label('Auto-Raised Claims')
                    ->getStateUsing(static function (GoodsReceipt $record): string {
                        $claims = DB::table('claims')
                            ->where('grn_id', $record->id)
                            ->orderBy('id')
                            ->get(['claim_no', 'claim_type', 'qty_cases', 'amount', 'status']);

                        if ($claims->isEmpty()) {
                            return 'No claims linked to this GRN.';
                        }

                        return $claims->map(static fn (object $c): string => sprintf(
                            '%s (%s, %d cases, %s ETB, %s)',
                            $c->claim_no,
                            $c->claim_type,
                            (int) $c->qty_cases,
                            $c->amount,
                            $c->status,
                        ))->implode(' | ');
                    })
                    ->url('/admin/claims')
                    ->color('primary'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('grn_no')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('received_at')->dateTime('Y-m-d H:i')->sortable(),
                Tables\Columns\TextColumn::make('gateLog.truck_plate')->label('Truck Plate')->searchable(),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(static fn (string $state): string => match ($state) {
                        GoodsReceipt::STATUS_DRAFT => 'gray',
                        GoodsReceipt::STATUS_COUNTED => 'warning',
                        GoodsReceipt::STATUS_COMPARED => 'info',
                        GoodsReceipt::STATUS_SIGNED => 'primary',
                        GoodsReceipt::STATUS_POSTED => 'success',
                        default => 'gray',
                    }),
                Tables\Columns\IconColumn::make('is_unordered')->boolean()->label('Unordered'),
                Tables\Columns\IconColumn::make('requires_supervisor_signoff')->boolean()->label('Sup. Sign-Off'),
                Tables\Columns\TextColumn::make('storekeeper.name')->label('Storekeeper'),
            ])
            ->defaultSort('id', 'desc')
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\Action::make('post')
                    ->label('Post GRN')
                    ->color('success')
                    ->visible(static fn (GoodsReceipt $record): bool => in_array($record->status, [GoodsReceipt::STATUS_COMPARED, GoodsReceipt::STATUS_SIGNED], true))
                    ->action(function (GoodsReceipt $record): void {
                        $user = auth()->user();
                        if (! $user instanceof User) {
                            return;
                        }

                        try {
                            app(GrnPostingServiceContract::class)->post($record, $user);
                            Notification::make()->title("GRN {$record->grn_no} posted to stock")->success()->send();
                        } catch (Throwable $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListGoodsReceipts::route('/'),
            'view' => Pages\ViewGoodsReceipt::route('/{record}'),
        ];
    }
}
