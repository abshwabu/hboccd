<?php

namespace App\Modules\Warehouse\Filament\Resources;

use App\Modules\Warehouse\Filament\Resources\DestructionCertificateResource\Pages;
use App\Modules\Warehouse\Models\DestructionCertificate;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class DestructionCertificateResource extends Resource
{
    protected static ?string $model = DestructionCertificate::class;

    protected static ?string $navigationIcon = 'heroicon-o-fire';

    protected static ?string $navigationGroup = 'Warehouse';

    protected static ?string $navigationLabel = 'Destruction Certificates';

    protected static ?int $navigationSort = 34;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('cert_no')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('reason')->badge(),
                Tables\Columns\TextColumn::make('status')->badge(),
                Tables\Columns\TextColumn::make('witness1.name')->label('Witness 1')->placeholder('—'),
                Tables\Columns\TextColumn::make('witness2.name')->label('Witness 2')->placeholder('—'),
                Tables\Columns\TextColumn::make('posted_at')->dateTime('Y-m-d H:i')->placeholder('—'),
            ])
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListDestructionCertificates::route('/'),
        ];
    }
}
