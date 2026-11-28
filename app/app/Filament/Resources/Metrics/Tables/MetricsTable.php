<?php

namespace App\Filament\Resources\Metrics\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class MetricsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('数字')->weight('bold')->searchable(),
                TextColumn::make('definition')->label('数え方')->wrap()->limit(90),
                TextColumn::make('date_column')->label('数える日付'),
                TextColumn::make('dataSource.name')->label('つなぎ先')->toggleable(),
                TextColumn::make('updated_by')->label('最後に直した人'),
            ])
            ->recordActions([EditAction::make()]);
    }
}
