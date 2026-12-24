<?php

namespace App\Modules\Receiving\Filament\Resources;

use App\Models\User;
use App\Modules\Receiving\Contracts\ChecklistServiceContract;
use App\Modules\Receiving\Contracts\GateLogServiceContract;
use App\Modules\Receiving\Filament\Resources\GateLogResource\Pages;
use App\Modules\Receiving\Models\ChecklistTemplate;
use App\Modules\Receiving\Models\GateLog;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use Throwable;

class GateLogResource extends Resource
{
    protected static ?string $model = GateLog::class;

    protected static ?string $navigationIcon = 'heroicon-o-truck';

    protected static ?string $navigationGroup = 'Operations';

    protected static ?string $navigationLabel = 'Gate Logs';

    protected static ?int $navigationSort = 12;

    /**
     * @return array<int, string>
     */
    public static function purchaseOrderOptions(): array
    {
        /** @var array<int, string> $options */
        $options = DB::table('purchase_orders')
            ->leftJoin('suppliers', 'suppliers.id', '=', 'purchase_orders.supplier_id')
            ->whereNotIn('purchase_orders.status', ['cancelled'])
            ->orderByDesc('purchase_orders.id')
            ->limit(100)
            ->get(['purchase_orders.id', 'purchase_orders.po_no', 'purchase_orders.load_number', 'suppliers.name as supplier_name'])
            ->mapWithKeys(static function (object $row): array {
                $load = is_string($row->load_number) && trim($row->load_number) !== '' ? " · Load {$row->load_number}" : '';
                $supplier = is_string($row->supplier_name) && $row->supplier_name !== '' ? " — {$row->supplier_name}" : '';

                return [(int) $row->id => "{$row->po_no}{$supplier}{$load}"];
            })
            ->all();

        return $options;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Purchase Order Link')
                ->description('Pick the Purchase Order to automatically bring in the Load Number and notify Finance when the truck arrives.')
                ->schema([
                    Forms\Components\Select::make('po_id')
                        ->label('Purchase Order')
                        ->options(fn (): array => self::purchaseOrderOptions())
                        ->searchable()
                        ->live()
                        ->afterStateUpdated(static function (?string $state, Set $set): void {
                            if ($state === null || $state === '') {
                                return;
                            }
                            $poLoad = DB::table('purchase_orders')->where('id', (int) $state)->value('load_number');
                            if (is_string($poLoad) && trim($poLoad) !== '') {
                                $set('load_number', trim($poLoad));
                            }
                        })
                        ->nullable()
                        ->columnSpan(2),
                    Forms\Components\TextInput::make('load_number')
                        ->label('Load Number')
                        ->helperText('Auto-filled from PO if available. Used to create warehouse batches automatically after offloading.')
                        ->maxLength(60),
                ])->columns(3),
            Forms\Components\Section::make('Truck & Driver Details')->schema([
                Forms\Components\TextInput::make('truck_plate')->required()->maxLength(40),
                Forms\Components\TextInput::make('driver_name')->required()->maxLength(120),
                Forms\Components\TextInput::make('driver_id_number')->required()->maxLength(60),
                Forms\Components\TextInput::make('seal_number')->maxLength(60),
            ])->columns(2),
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
                    ->modalHeading('Gate Pre-Offload Safety Checklist')
                    ->modalDescription('Confirm all mandatory pre-offload checks below to start offloading this truck.')
                    ->modalSubmitActionLabel('Confirm & Start Offloading')
                    ->visible(static fn (GateLog $record): bool => $record->status === GateLog::STATUS_ADMITTED)
                    ->form(static function (GateLog $record): array {
                        $template = ChecklistTemplate::query()
                            ->where('code', ChecklistTemplate::CODE_GATE_PRE_OFFLOAD)
                            ->where('is_active', true)
                            ->first();

                        if ($template === null) {
                            return [];
                        }

                        $existingAnswers = [];
                        try {
                            $existingAnswers = app(ChecklistServiceContract::class)
                                ->status(ChecklistTemplate::CODE_GATE_PRE_OFFLOAD, $record)
                                ->answers;
                        } catch (Throwable) {
                            $existingAnswers = [];
                        }

                        $fields = [];
                        foreach ($template->items as $item) {
                            $key = (string) ($item['key'] ?? '');
                            $label = (string) ($item['label'] ?? $key);
                            $mandatory = (bool) ($item['mandatory'] ?? true);
                            if ($key === '') {
                                continue;
                            }

                            $checkbox = Forms\Components\Checkbox::make("checks.{$key}")
                                ->label($label)
                                ->default((bool) ($existingAnswers[$key]['checked'] ?? false));

                            if ($mandatory) {
                                $checkbox->accepted();
                            }

                            $fields[] = $checkbox;
                        }

                        return $fields;
                    })
                    ->action(function (GateLog $record, array $data): void {
                        $user = auth()->user();
                        if (! $user instanceof User) {
                            return;
                        }

                        try {
                            /** @var array<string, mixed> $rawChecks */
                            $rawChecks = is_array($data['checks'] ?? null) ? $data['checks'] : [];
                            $answers = [];
                            foreach ($rawChecks as $key => $val) {
                                $answers[(string) $key] = (bool) $val;
                            }

                            if ($answers !== []) {
                                app(ChecklistServiceContract::class)->recordRun(
                                    ChecklistTemplate::CODE_GATE_PRE_OFFLOAD,
                                    $record,
                                    $record->branch_id,
                                    $answers,
                                    $user,
                                );
                            }

                            app(GateLogServiceContract::class)->startOffloading($record, $user);
                            Notification::make()
                                ->title('Checklist completed & offloading started')
                                ->success()
                                ->send();
                        } catch (Throwable $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
                Tables\Actions\Action::make('release')
                    ->label('Finish Offloading & Release')
                    ->color('success')
                    ->visible(static fn (GateLog $record): bool => in_array($record->status, [GateLog::STATUS_ADMITTED, GateLog::STATUS_OFFLOADING], true))
                    ->action(function (GateLog $record): void {
                        $user = auth()->user();
                        if (! $user instanceof User) {
                            return;
                        }

                        try {
                            app(GateLogServiceContract::class)->release($record, $user);
                            Notification::make()
                                ->title('Offloading finished & truck released')
                                ->body('Batches were added with the Load Number and Finance/Admin were notified.')
                                ->success()
                                ->send();
                        } catch (Throwable $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
                Tables\Actions\Action::make('create_supplier_invoice')
                    ->label('Create Supplier Invoice')
                    ->icon('heroicon-o-document-currency-dollar')
                    ->color('primary')
                    ->url(static function (GateLog $record): string {
                        $query = ['gate_log_id' => $record->id];
                        if ($record->po_id !== null) {
                            $query['po_id'] = $record->po_id;
                        }

                        return url('/admin/supplier-invoices/create').'?'.http_build_query($query);
                    }),
                Tables\Actions\Action::make('view_batches')
                    ->label('View Batches')
                    ->icon('heroicon-o-archive-box')
                    ->color('gray')
                    ->visible(static fn (GateLog $record): bool => $record->status === GateLog::STATUS_RELEASED)
                    ->url(static fn (): string => url('/admin/batches')),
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
