<?php

namespace App\Modules\Warehouse\Filament\Resources;

use App\Modules\Warehouse\Filament\Resources\BatchResource\Pages;
use App\Modules\Warehouse\Models\Batch;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

class BatchResource extends Resource
{
    protected static ?string $model = Batch::class;

    protected static ?string $navigationGroup = 'Warehouse';

    protected static ?string $navigationIcon = 'heroicon-o-qr-code';

    protected static ?int $navigationSort = 30;

    /**
     * @return array<int, string>
     */
    public static function productOptions(): array
    {
        /** @var array<int, string> $options */
        $options = DB::table('products')
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->mapWithKeys(static fn (object $row): array => [(int) $row->id => "{$row->code} — {$row->name}"])
            ->all();

        return $options;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Select::make('product_id')
                ->label('Product')
                ->options(fn (): array => self::productOptions())
                ->searchable()
                ->required(),
            Forms\Components\TextInput::make('batch_code')
                ->label('Load Number')
                ->placeholder('e.g. LOAD-2026-0001')
                ->helperText('Bottler load number (used in place of batch number).')
                ->required()
                ->maxLength(80),
            Forms\Components\DatePicker::make('production_date'),
            Forms\Components\DatePicker::make('expiry_date')
                ->required(),
            Forms\Components\DateTimePicker::make('blocked_at')
                ->disabled()
                ->dehydrated(false),
            Forms\Components\TextInput::make('blocked_reason')
                ->disabled()
                ->dehydrated(false),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('product_id')
                    ->label('Product')
                    ->formatStateUsing(static function (int $state): string {
                        $code = DB::table('products')->where('id', $state)->value('code');

                        return is_string($code) ? $code : "#{$state}";
                    })
                    ->sortable(),
                Tables\Columns\TextColumn::make('batch_code')
                    ->label('Load Number')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('production_date')->date()->sortable(),
                Tables\Columns\TextColumn::make('expiry_date')->date()->sortable(),
                Tables\Columns\IconColumn::make('blocked_at')
                    ->label('Blocked')
                    ->boolean()
                    ->getStateUsing(static fn (Batch $record): bool => $record->isBlocked()),
                Tables\Columns\TextColumn::make('blocked_reason')->limit(40),
            ])
            ->actions([
                Tables\Actions\Action::make('block')
                    ->label('Block')
                    ->color('danger')
                    ->visible(static fn (Batch $record): bool => ! $record->isBlocked())
                    ->form([
                        Forms\Components\TextInput::make('reason')->required()->maxLength(255),
                    ])
                    ->action(static function (Batch $record, array $data): void {
                        $record->block((string) $data['reason']);
                        Notification::make()->title('Batch blocked')->warning()->send();
                    }),
                Tables\Actions\Action::make('unblock')
                    ->label('Unblock')
                    ->color('success')
                    ->visible(static fn (Batch $record): bool => $record->isBlocked())
                    ->requiresConfirmation()
                    ->action(static function (Batch $record): void {
                        $record->unblock();
                        Notification::make()->title('Batch unblocked')->success()->send();
                    }),
                Tables\Actions\EditAction::make(),
            ]);
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => Pages\ListBatches::route('/'),
            'create' => Pages\CreateBatch::route('/create'),
            'edit' => Pages\EditBatch::route('/{record}/edit'),
        ];
    }
}
