<?php

namespace App\Modules\Parties\Filament\Resources;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Filament\Components\AttachmentUpload;
use App\Modules\Parties\Contracts\CustomerAccountServiceContract;
use App\Modules\Parties\Filament\Resources\CustomerResource\Pages;
use App\Modules\Parties\Filament\Resources\CustomerResource\RelationManagers\TermChangesRelationManager;
use App\Modules\Parties\Models\Customer;
use App\Support\CodeGenerator;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

class CustomerResource extends Resource
{
    protected static ?string $model = Customer::class;

    protected static ?string $navigationGroup = 'Sales';

    protected static ?string $navigationIcon = 'heroicon-o-user-group';

    protected static ?int $navigationSort = 10;

    public static function canViewPii(): bool
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return false;
        }

        return app(AccessServiceContract::class)->can($user, 'parties.customers.view_pii');
    }

    /**
     * @return array<int, string>
     */
    public static function tierPriceListOptions(): array
    {
        /** @var array<int, string> $options */
        $options = DB::table('price_lists')
            ->where('channel', 'tier')
            ->where('is_active', true)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();

        return $options;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Tabs::make('CustomerTabs')
                ->tabs([
                    Forms\Components\Tabs\Tab::make('Profile')
                        ->schema([
                            Forms\Components\TextInput::make('name')
                                ->required()
                                ->maxLength(200)
                                ->live(onBlur: true)
                                ->afterStateUpdated(static function (?string $state, Get $get, Set $set): void {
                                    if (blank($state) || filled($get('code'))) {
                                        return;
                                    }

                                    $set('code', CodeGenerator::fromName($state, 60, 'customers'));
                                }),
                            Forms\Components\TextInput::make('code')
                                ->required()
                                ->maxLength(60)
                                ->helperText('Auto-generated from customer name. You can still edit it.'),
                            Forms\Components\Select::make('type')
                                ->options([
                                    Customer::TYPE_ACCOUNT => 'Account',
                                    Customer::TYPE_OTHER_PARTY => 'Other Party',
                                ])
                                ->default(Customer::TYPE_ACCOUNT)
                                ->required(),
                            Forms\Components\Select::make('status')
                                ->options([
                                    Customer::STATUS_PENDING => 'Pending Activation',
                                    Customer::STATUS_ACTIVE => 'Active',
                                    Customer::STATUS_BLOCKED => 'Blocked',
                                    Customer::STATUS_CLOSED => 'Closed',
                                ])
                                ->default(Customer::STATUS_PENDING)
                                ->disabled()
                                ->dehydrated(false),
                            Forms\Components\TextInput::make('phone')
                                ->tel()
                                ->maxLength(40)
                                ->visible(fn (): bool => self::canViewPii()),
                            Forms\Components\TextInput::make('id_number')
                                ->label('ID Number')
                                ->maxLength(80)
                                ->visible(fn (): bool => self::canViewPii()),
                            Forms\Components\TextInput::make('license_no')
                                ->label('TIN Number')
                                ->placeholder('e.g. 0012345678')
                                ->maxLength(100),
                            Forms\Components\Select::make('route_id')
                                ->label('Delivery Route')
                                ->relationship('route', 'name')
                                ->searchable()
                                ->preload()
                                ->nullable(),
                            Forms\Components\Textarea::make('address')
                                ->rows(2)
                                ->columnSpanFull(),
                            Forms\Components\Textarea::make('notes')
                                ->rows(2)
                                ->columnSpanFull(),
                        ])
                        ->columns(2),

                    Forms\Components\Tabs\Tab::make('Credit')
                        ->schema([
                            Forms\Components\TextInput::make('credit_limit')
                                ->label('Current Credit Limit (ETB)')
                                ->disabled()
                                ->dehydrated(false)
                                ->helperText('Updated via Account Activation or approved effective-dated Term Changes below.'),
                            Forms\Components\TextInput::make('terms_days')
                                ->label('Current Payment Terms (Days)')
                                ->disabled()
                                ->dehydrated(false),
                            Forms\Components\Select::make('price_tier_id')
                                ->label('Current Price Tier')
                                ->options(fn (): array => self::tierPriceListOptions())
                                ->disabled()
                                ->dehydrated(false),
                            Forms\Components\DateTimePicker::make('credit_blocked_at')
                                ->label('Credit Blocked At')
                                ->disabled()
                                ->dehydrated(false),
                        ])
                        ->columns(2),

                    Forms\Components\Tabs\Tab::make('Collectors')
                        ->schema([
                            Forms\Components\Repeater::make('authorisedCollectors')
                                ->relationship('authorisedCollectors')
                                ->schema([
                                    Forms\Components\TextInput::make('name')
                                        ->required()
                                        ->maxLength(160),
                                    Forms\Components\TextInput::make('id_number')
                                        ->label('ID Number')
                                        ->required()
                                        ->maxLength(80)
                                        ->visible(fn (): bool => self::canViewPii()),
                                    Forms\Components\TextInput::make('phone')
                                        ->tel()
                                        ->maxLength(40)
                                        ->visible(fn (): bool => self::canViewPii()),
                                    Forms\Components\Toggle::make('is_active')
                                        ->default(true),
                                ])
                                ->columns(2)
                                ->defaultItems(0)
                                ->addActionLabel('Add Authorised Collector'),
                        ]),

                    Forms\Components\Tabs\Tab::make('Vehicles')
                        ->schema([
                            Forms\Components\Repeater::make('vehicles')
                                ->relationship('vehicles')
                                ->schema([
                                    Forms\Components\TextInput::make('plate')
                                        ->label('Plate Number')
                                        ->required()
                                        ->maxLength(40),
                                ])
                                ->defaultItems(0)
                                ->addActionLabel('Add Vehicle'),
                        ]),

                    Forms\Components\Tabs\Tab::make('Documents')
                        ->schema([
                            AttachmentUpload::make('document_uploads')
                                ->label('Upload Trade Licence / ID Copies')
                                ->dehydrated(false)
                                ->helperText('Stored on the private disk with MIME and 10 MB size validation.'),
                            Forms\Components\Placeholder::make('existing_documents')
                                ->label('Uploaded Documents')
                                ->content(static function (?Customer $record): string {
                                    if ($record === null) {
                                        return 'Save customer first to view uploaded documents.';
                                    }

                                    $names = DB::table('attachments')
                                        ->where('attachable_type', Customer::class)
                                        ->where('attachable_id', $record->id)
                                        ->orderByDesc('id')
                                        ->pluck('original_name')
                                        ->all();

                                    return $names === [] ? 'No documents uploaded yet.' : implode(', ', $names);
                                }),
                        ]),
                ])
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('code')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('name')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('type')->badge(),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(static fn (string $state): string => match ($state) {
                        Customer::STATUS_ACTIVE => 'success',
                        Customer::STATUS_PENDING => 'warning',
                        Customer::STATUS_BLOCKED => 'danger',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('phone')
                    ->visible(fn (): bool => self::canViewPii()),
                Tables\Columns\TextColumn::make('id_number')
                    ->label('ID Number')
                    ->visible(fn (): bool => self::canViewPii()),
                Tables\Columns\TextColumn::make('credit_limit')
                    ->label('Credit Limit (ETB)')
                    ->sortable(),
                Tables\Columns\TextColumn::make('terms_days')
                    ->label('Terms (Days)'),
                Tables\Columns\TextColumn::make('credit_blocked_at')
                    ->dateTime()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options([
                    Customer::STATUS_PENDING => 'Pending',
                    Customer::STATUS_ACTIVE => 'Active',
                    Customer::STATUS_BLOCKED => 'Blocked',
                    Customer::STATUS_CLOSED => 'Closed',
                ]),
                Tables\Filters\SelectFilter::make('type')->options([
                    Customer::TYPE_ACCOUNT => 'Account',
                    Customer::TYPE_OTHER_PARTY => 'Other Party',
                ]),
            ])
            ->actions([
                Tables\Actions\Action::make('activate')
                    ->label('Activate Account')
                    ->icon('heroicon-o-check-badge')
                    ->color('success')
                    ->visible(static function (Customer $record): bool {
                        $user = auth()->user();

                        return $record->isPending()
                            && $user instanceof User
                            && app(AccessServiceContract::class)->can($user, 'parties.customers.approve', $record->branch_id);
                    })
                    ->form([
                        Forms\Components\TextInput::make('credit_limit')
                            ->label('Initial Credit Limit (ETB)')
                            ->required()
                            ->numeric()
                            ->default('0.00'),
                        Forms\Components\TextInput::make('terms_days')
                            ->label('Payment Terms (Days)')
                            ->required()
                            ->integer()
                            ->minValue(0)
                            ->default(0),
                        Forms\Components\Select::make('price_tier_id')
                            ->label('Price Tier')
                            ->options(fn (): array => self::tierPriceListOptions())
                            ->nullable(),
                        Forms\Components\DatePicker::make('effective_from')
                            ->default(now()->toDateString())
                            ->required(),
                        Forms\Components\TextInput::make('reason')
                            ->maxLength(255)
                            ->default('Initial account activation'),
                    ])
                    ->action(static function (Customer $record, array $data): void {
                        $user = auth()->user();
                        if (! $user instanceof User) {
                            return;
                        }

                        app(CustomerAccountServiceContract::class)->activateAccount(
                            customer: $record,
                            manager: $user,
                            creditLimit: (string) $data['credit_limit'],
                            termsDays: (int) $data['terms_days'],
                            priceTierId: isset($data['price_tier_id']) && $data['price_tier_id'] !== '' ? (int) $data['price_tier_id'] : null,
                            effectiveFrom: (string) $data['effective_from'],
                            reason: isset($data['reason']) ? (string) $data['reason'] : null,
                        );

                        Notification::make()
                            ->title('Customer account activated')
                            ->success()
                            ->send();
                    }),
                Tables\Actions\EditAction::make(),
            ]);
    }

    /**
     * @return array<int, class-string>
     */
    public static function getRelations(): array
    {
        return [
            TermChangesRelationManager::class,
        ];
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCustomers::route('/'),
            'create' => Pages\CreateCustomer::route('/create'),
            'edit' => Pages\EditCustomer::route('/{record}/edit'),
        ];
    }
}
