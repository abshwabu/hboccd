<?php

namespace App\Modules\Receiving\Filament\Resources;

use App\Modules\Receiving\Filament\Resources\ChecklistRunResource\Pages;
use App\Modules\Receiving\Models\ChecklistRun;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class ChecklistRunResource extends Resource
{
    protected static ?string $model = ChecklistRun::class;

    protected static ?string $navigationIcon = 'heroicon-o-check-badge';

    protected static ?string $navigationGroup = 'Operations';

    protected static ?string $navigationLabel = 'Checklist Runs';

    protected static ?int $navigationSort = 11;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('Checklist Summary')->schema([
                Infolists\Components\TextEntry::make('template.name')->label('Template'),
                Infolists\Components\TextEntry::make('subject_type')->label('Subject Type'),
                Infolists\Components\TextEntry::make('subject_id')->label('Subject ID'),
                Infolists\Components\IconEntry::make('is_complete')->boolean()->label('Complete'),
                Infolists\Components\TextEntry::make('completedBy.name')->label('Completed By')->placeholder('—'),
                Infolists\Components\TextEntry::make('completed_at')->dateTime('Y-m-d H:i')->placeholder('—'),
            ])->columns(3),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('template.name')->label('Template')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('subject_type')
                    ->label('Subject')
                    ->formatStateUsing(static fn (string $state, ChecklistRun $record): string => class_basename($state).' #'.$record->subject_id),
                Tables\Columns\IconColumn::make('is_complete')->boolean()->label('Complete'),
                Tables\Columns\TextColumn::make('completedBy.name')->label('Completed By')->placeholder('—'),
                Tables\Columns\TextColumn::make('completed_at')->dateTime('Y-m-d H:i')->sortable()->placeholder('—'),
            ])
            ->defaultSort('id', 'desc')
            ->actions([
                Tables\Actions\ViewAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListChecklistRuns::route('/'),
            'view' => Pages\ViewChecklistRun::route('/{record}'),
        ];
    }
}
