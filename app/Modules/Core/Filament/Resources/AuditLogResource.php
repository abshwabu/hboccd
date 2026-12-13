<?php

namespace App\Modules\Core\Filament\Resources;

use App\Modules\Core\Filament\Resources\AuditLogResource\Pages;
use App\Modules\Core\Models\AuditLog;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class AuditLogResource extends Resource
{
    protected static ?string $model = AuditLog::class;

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $navigationGroup = 'Administration';

    protected static ?int $navigationSort = 60;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('occurred_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('occurred_at')->dateTime()->sortable(),
                Tables\Columns\TextColumn::make('branch.code')->label('Branch')->placeholder('Global'),
                Tables\Columns\TextColumn::make('user.name')->label('User')->placeholder('System')->searchable(),
                Tables\Columns\TextColumn::make('action')->badge()->sortable(),
                Tables\Columns\TextColumn::make('auditable_type')->label('Model')->searchable(),
                Tables\Columns\TextColumn::make('auditable_id')->label('ID'),
                Tables\Columns\IconColumn::make('is_late_entry')->label('Late')->boolean(),
                Tables\Columns\TextColumn::make('ip')->label('IP'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('action')
                    ->options([
                        'created' => 'Created',
                        'updated' => 'Updated',
                        'approved' => 'Approved',
                        'posted' => 'Posted',
                        'reversed' => 'Reversed',
                        'late_entry' => 'Late Entry',
                    ]),
                Tables\Filters\TernaryFilter::make('is_late_entry')->label('Downtime / Late Entry'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAuditLogs::route('/'),
        ];
    }
}
