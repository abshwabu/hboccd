<?php

namespace App\Modules\Receiving\Filament\Resources;

use App\Models\User;
use App\Modules\Receiving\Contracts\GateLogServiceContract;
use App\Modules\Receiving\Filament\Resources\GateLogResource\Pages;
use App\Modules\Receiving\Models\GateLog;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Throwable;

class GateLogResource extends Resource
{
    protected static ?string $model = GateLog::class;

    protected static ?string $navigationIcon = 'heroicon-o-truck';

    protected static ?string $navigationGroup = 'Operations';

    protected static ?string $navigationLabel = 'Gate Logs';

    protected static ?int $navigationSort = 12;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Truck & Driver Details')->schema([
                Forms\Components\TextInput::make('truck_plate')->required()->maxLength(40),
                Forms\Components\TextInput::make('driver_name')->required()->maxLength(120),
                Forms\Components\TextInput::make('driver_id_number')->required()->maxLength(60),
                Forms\Components\TextInput::make('load_number')->maxLength(60),
                Forms\Components\TextInput::make('seal_number')->maxLength(60),
                Forms\Components\TextInput::make('po_id')->numeric()->label('PO ID'),
            ])->columns(3),
            Forms\Components\Section::make('Documents Received')->schema([
                Forms\Components\Toggle::make('documents_received.delivery_note')->label('Delivery Note'),
                Forms\Components\Toggle::make('documents_received.bottler_invoice')->label('Bottler Invoice'),
                Forms\Components\Toggle::make('documents_received.waybill')->label('Waybill'),
            ])->columns(3),
            Forms\Components\Textarea::make('notes')->rows(2)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('gate_log_no')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('arrived_at')->dateTime('Y-m-d H:i')->sortable(),
                Tables\Columns\TextColumn::make('truck_plate')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('driver_name')->searchable(),
                Tables\Columns\TextColumn::make('seal_number')->placeholder('—'),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(static fn (string $state): string => match ($state) {
                        GateLog::STATUS_ARRIVED => 'warning',
                        GateLog::STATUS_ADMITTED => 'info',
                        GateLog::STATUS_OFFLOADING => 'primary',
                        GateLog::STATUS_RELEASED => 'success',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('securityUser.name')->label('Security Officer'),
            ])
            ->defaultSort('id', 'desc')
            ->actions([
                Tables\Actions\Action::make('admit')
                    ->label('Admit')
                    ->color('info')
                    ->visible(static fn (GateLog $record): bool => $record->status === GateLog::STATUS_ARRIVED)
                    ->form([
                        Forms\Components\Toggle::make('delivery_note')->label('Delivery Note')->default(true),
                        Forms\Components\Toggle::make('bottler_invoice')->label('Bottler Invoice')->default(true),
                        Forms\Components\Toggle::make('waybill')->label('Waybill')->default(false),
                    ])
                    ->action(function (GateLog $record, array $data): void {
                        $user = auth()->user();
                        if (! $user instanceof User) {
                            return;
                        }

                        try {
                            app(GateLogServiceContract::class)->admit($record, [
                                'delivery_note' => (bool) ($data['delivery_note'] ?? false),
                                'bottler_invoice' => (bool) ($data['bottler_invoice'] ?? false),
                                'waybill' => (bool) ($data['waybill'] ?? false),
                            ], $user);
                            Notification::make()->title('Truck admitted')->success()->send();
                        } catch (Throwable $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
                Tables\Actions\Action::make('start_offloading')
                    ->label('Start Offloading')
                    ->color('primary')
                    ->visible(static fn (GateLog $record): bool => $record->status === GateLog::STATUS_ADMITTED)
                    ->action(function (GateLog $record): void {
                        $user = auth()->user();
                        if (! $user instanceof User) {
                            return;
                        }

                        try {
                            app(GateLogServiceContract::class)->startOffloading($record, $user);
                            Notification::make()->title('Offloading started')->success()->send();
                        } catch (Throwable $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
                Tables\Actions\Action::make('release')
                    ->label('Release')
                    ->color('success')
                    ->visible(static fn (GateLog $record): bool => in_array($record->status, [GateLog::STATUS_ADMITTED, GateLog::STATUS_OFFLOADING], true))
                    ->action(function (GateLog $record): void {
                        $user = auth()->user();
                        if (! $user instanceof User) {
                            return;
                        }

                        try {
                            app(GateLogServiceContract::class)->release($record, $user);
                            Notification::make()->title('Truck released')->success()->send();
                        } catch (Throwable $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListGateLogs::route('/'),
            'create' => Pages\CreateGateLog::route('/create'),
        ];
    }
}
