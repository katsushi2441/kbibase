<?php

namespace App\Filament\Resources\Questions\Tables;

use App\Models\Question;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class QuestionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->label('集計')->weight('bold')->searchable(),
                TextColumn::make('status')->label('確認')->badge()
                    ->formatStateUsing(fn ($state) => Question::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => $state === 'verified' ? 'success' : 'warning'),
                TextColumn::make('chart')->label('見せ方')->formatStateUsing(fn ($state) => Question::CHARTS[$state] ?? $state),
                TextColumn::make('created_by')->label('作った人'),
                TextColumn::make('last_run_at')->label('最後に実行')->dateTime('m-d H:i')->sortable(),
            ])
            ->filters([SelectFilter::make('status')->label('確認')->options(Question::STATUSES)])
            ->defaultSort('updated_at', 'desc')
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }
}
