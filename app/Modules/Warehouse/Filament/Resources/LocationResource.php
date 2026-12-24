<?php

namespace App\Modules\Warehouse\Filament\Resources;

use App\Modules\Warehouse\Filament\Resources\LocationResource\Pages;
use App\Modules\Warehouse\Models\Location;
use App\Support\BranchOptions;
use App\Support\CodeGenerator;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

class LocationResource extends Resource
{
    protected static ?string $model = Location::class;

    protected static ?string $navigationGroup = 'Warehouse';

    protected static ?string $navigationIcon = 'heroicon-o-map-pin';

    protected static ?int $navigationSort = 20;

    public static function form(Form $form): Form
    {
        $syncCode = static function (Get $get, Set $set, string $operation): void {
            if ($operation !== 'create' || (bool) $get('code_manually_edited')) {
                return;
            }

            $parts = [];
            $zoneId = $get('zone_id');
            if (is_numeric($zoneId)) {
                $zoneCode = DB::table('zones')->where('id', (int) $zoneId)->value('code');
                if (is_string($zoneCode) && trim($zoneCode) !== '') {
                    $parts[] = trim($zoneCode);
                }
            }

            foreach (['aisle', 'rack', 'level'] as $field) {
                $val = $get($field);
                if (is_string($val) && trim($val) !== '') {
                    $parts[] = trim($val);
                }
            }

            if ($parts === []) {
                return;
            }

            $base = CodeGenerator::fromName(implode('-', $parts), 60);
            $branchId = BranchOptions::currentBranchId();
            $code = $base;
            $suffix = 2;

            while (DB::table('locations')
                ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
                ->where('code', $code)
                ->exists()) {
                $code = "{$base}-{$suffix}";
                $suffix++;
            }

            $set('code', $code);
        };

        return $form->schema([
            Forms\Components\Hidden::make('code_manually_edited')
                ->default(false)
                ->dehydrated(false),
            Forms\Components\Select::make('zone_id')
                ->label('Zone')
                ->options(static fn (): array => BranchOptions::zones())
                ->required()
                ->searchable()
                ->live()
                ->afterStateUpdated($syncCode),
            Forms\Components\TextInput::make('aisle')
                ->maxLength(20)
                ->live(debounce: 250)
                ->afterStateUpdated($syncCode),
            Forms\Components\TextInput::make('rack')
                ->maxLength(20)
                ->live(debounce: 250)
                ->afterStateUpdated($syncCode),
            Forms\Components\TextInput::make('level')
                ->maxLength(20)
                ->live(debounce: 250)
                ->afterStateUpdated($syncCode),
            Forms\Components\TextInput::make('code')
                ->required()
                ->maxLength(60)
                ->placeholder('MAIN-A-03-2')
                ->live(onBlur: true)
                ->afterStateUpdated(static function (?string $state, Set $set): void {
                    if (filled($state)) {
                        $set('code_manually_edited', true);
                    }
                })
                ->helperText('Auto-generated from zone / aisle / rack / level. You can still edit it.'),
            Forms\Components\TextInput::make('capacity_units')
                ->label('Capacity (Base Units)')
                ->integer()
                ->minValue(0)
                ->default(0),
            Forms\Components\TextInput::make('max_stack_height')
                ->integer()
                ->minValue(1)
                ->nullable(),
            Forms\Components\TextInput::make('pick_priority')
                ->integer()
                ->default(100)
                ->helperText('Lower number = higher pick priority.'),
            Forms\Components\Select::make('status')
                ->options([
                    Location::STATUS_ACTIVE => 'Active',
                    Location::STATUS_INACTIVE => 'Inactive',
                    Location::STATUS_BLOCKED => 'Blocked',
                ])
                ->default(Location::STATUS_ACTIVE)
                ->required(),
            Forms\Components\Toggle::make('shareable_rule.allow_mixed_skus')
                ->label('Allow Mixed SKUs')
                ->default(false),
            Forms\Components\Toggle::make('shareable_rule.allow_mixed_batches')
                ->label('Allow Mixed Batches')
                ->default(false),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('code')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('zone.code')->label('Zone')->badge()->sortable(),
                Tables\Columns\TextColumn::make('aisle'),
                Tables\Columns\TextColumn::make('rack'),
                Tables\Columns\TextColumn::make('level'),
                Tables\Columns\TextColumn::make('capacity_units')->label('Capacity (Units)')->sortable(),
                Tables\Columns\TextColumn::make('pick_priority')->sortable(),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(static fn (string $state): string => match ($state) {
                        Location::STATUS_ACTIVE => 'success',
                        Location::STATUS_BLOCKED => 'danger',
                        default => 'gray',
                    }),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('zone_id')
                    ->label('Zone')
                    ->relationship('zone', 'name'),
                Tables\Filters\SelectFilter::make('status')->options([
                    Location::STATUS_ACTIVE => 'Active',
                    Location::STATUS_INACTIVE => 'Inactive',
                    Location::STATUS_BLOCKED => 'Blocked',
                ]),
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
            'index' => Pages\ListLocations::route('/'),
            'create' => Pages\CreateLocation::route('/create'),
            'edit' => Pages\EditLocation::route('/{record}/edit'),
        ];
    }
}
