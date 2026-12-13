<?php

namespace App\Modules\Core\Filament\Resources;

use App\Models\User;
use App\Modules\Core\Filament\Resources\DeviationLogResource\Pages;
use App\Modules\Core\Models\DeviationLog;
use App\Modules\Core\Services\Deviations;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class DeviationLogResource extends Resource
{
    protected static ?string $model = DeviationLog::class;

    protected static ?string $navigationIcon = 'heroicon-o-exclamation-triangle';

    protected static ?string $navigationGroup = 'Operations';

    protected static ?int $navigationSort = 20;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('process')->required()->maxLength(80),
            Forms\Components\Textarea::make('reason')->required(),
            Forms\Components\TextInput::make('document_type')->required()->maxLength(160),
            Forms\Components\TextInput::make('document_id')->numeric()->required(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('branch.code')->label('Branch'),
                Tables\Columns\TextColumn::make('process')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('reason')->limit(50),
                Tables\Columns\TextColumn::make('status')->badge()->sortable(),
                Tables\Columns\TextColumn::make('requester.name')->label('Requested By'),
                Tables\Columns\TextColumn::make('approver.name')->label('Approved By')->placeholder('—'),
                Tables\Columns\TextColumn::make('approved_at')->dateTime()->placeholder('—'),
            ])
            ->actions([
                Tables\Actions\Action::make('approve')
                    ->label('Approve')
                    ->icon('heroicon-o-check')
                    ->visible(fn (DeviationLog $record): bool => $record->status === 'pending')
                    ->action(function (DeviationLog $record): void {
                        $user = auth()->user();
                        if ($user instanceof User) {
                            Deviations::approve($record, $user);
                        }
                    }),
                Tables\Actions\Action::make('reject')
                    ->label('Reject')
                    ->icon('heroicon-o-x-mark')
                    ->visible(fn (DeviationLog $record): bool => $record->status === 'pending')
                    ->action(function (DeviationLog $record): void {
                        $user = auth()->user();
                        if ($user instanceof User) {
                            Deviations::reject($record, $user);
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListDeviationLogs::route('/'),
        ];
    }
}
