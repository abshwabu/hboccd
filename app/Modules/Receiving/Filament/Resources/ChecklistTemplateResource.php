<?php

namespace App\Modules\Receiving\Filament\Resources;

use App\Modules\Receiving\Filament\Resources\ChecklistTemplateResource\Pages;
use App\Modules\Receiving\Models\ChecklistTemplate;
use App\Support\CodeGenerator;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class ChecklistTemplateResource extends Resource
{
    protected static ?string $model = ChecklistTemplate::class;

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static ?string $navigationGroup = 'Operations';

    protected static ?string $navigationLabel = 'Checklist Templates';

    protected static ?int $navigationSort = 10;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Template Details')->schema([
                Forms\Components\TextInput::make('name')
                    ->required()
                    ->maxLength(160)
                    ->live(onBlur: true)
                    ->afterStateUpdated(static function (?string $state, Get $get, Set $set): void {
                        if (blank($state) || filled($get('code'))) {
                            return;
                        }

                        $set('code', CodeGenerator::fromName($state, 64, 'checklist_templates'));
                    }),
                Forms\Components\TextInput::make('code')
                    ->required()
                    ->maxLength(64)
                    ->unique(ignoreRecord: true)
                    ->helperText('Auto-generated from template name. You can still edit it.'),
                Forms\Components\Textarea::make('description')
                    ->rows(2)
                    ->columnSpanFull(),
                Forms\Components\Toggle::make('is_active')
                    ->default(true),
            ])->columns(2),
            Forms\Components\Section::make('Checklist Items')->schema([
                Forms\Components\Repeater::make('items')
                    ->schema([
                        Forms\Components\TextInput::make('label')
                            ->required()
                            ->maxLength(255)
                            ->live(onBlur: true)
                            ->afterStateUpdated(static function (?string $state, Get $get, Set $set): void {
                                if (blank($state) || filled($get('key'))) {
                                    return;
                                }

                                $set('key', CodeGenerator::fromName($state, 64, null, 'key', '_', false));
                            })
                            ->columnSpan(2),
                        Forms\Components\TextInput::make('key')
                            ->required()
                            ->maxLength(64)
                            ->helperText('Auto-generated from label.'),
                        Forms\Components\Toggle::make('mandatory')
                            ->default(true),
                    ])
                    ->columns(4)
                    ->minItems(1)
                    ->required(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('code')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('name')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('items_count')
                    ->label('Items')
                    ->getStateUsing(static fn (ChecklistTemplate $record): int => count($record->items)),
                Tables\Columns\IconColumn::make('is_active')->boolean()->label('Active'),
                Tables\Columns\TextColumn::make('updated_at')->dateTime('Y-m-d H:i')->sortable(),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListChecklistTemplates::route('/'),
            'create' => Pages\CreateChecklistTemplate::route('/create'),
            'edit' => Pages\EditChecklistTemplate::route('/{record}/edit'),
        ];
    }
}
