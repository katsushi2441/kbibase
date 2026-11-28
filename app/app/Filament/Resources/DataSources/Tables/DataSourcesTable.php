<?php

namespace App\Filament\Resources\DataSources\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class DataSourcesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('名前')->searchable(),
                TextColumn::make('driver')->label('種類'),
                TextColumn::make('allowed_tables')->label('見てよい表')->badge(),
                IconColumn::make('enabled')->label('使う')->boolean(),
                TextColumn::make('updated_at')->label('更新')->dateTime('Y-m-d H:i')->sortable(),
            ])
            ->recordActions([EditAction::make()]);
    }
}
