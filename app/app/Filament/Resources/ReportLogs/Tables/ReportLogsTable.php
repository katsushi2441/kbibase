<?php

namespace App\Filament\Resources\ReportLogs\Tables;

use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ReportLogsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->label('時刻')->dateTime('m-d H:i')->sortable(),
                TextColumn::make('title')->label('集計')->wrap(),
                TextColumn::make('trigger')->label('きっかけ')->badge()->formatStateUsing(fn ($state) => $state === 'manual' ? '試し' : '定期'),
                IconColumn::make('ok')->label('結果')->boolean(),
                TextColumn::make('row_count')->label('行')->numeric(),
                TextColumn::make('recipients')->label('送り先')->wrap()->limit(80),
                TextColumn::make('message')->label('メッセージ')->wrap()->limit(120),
            ])
            ->defaultSort('id', 'desc');
    }
}
