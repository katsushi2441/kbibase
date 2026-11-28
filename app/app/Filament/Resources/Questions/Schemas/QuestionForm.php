<?php

namespace App\Filament\Resources\Questions\Schemas;

use App\Models\Metric;
use App\Models\Question;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class QuestionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('title')->label('集計の名前')->required()->placeholder('仕入先別の受注（月別）')->columnSpanFull(),
                Select::make('data_source_id')->label('データのつなぎ先')->relationship('dataSource', 'name')->required(),
                Select::make('chart')->label('見せ方')->options(Question::CHARTS)->default('table')->required(),
                Select::make('metric_ids')->label('使った数字の定義')->multiple()
                    ->options(fn () => Metric::orderBy('id')->pluck('name', 'id')->all())->columnSpanFull(),
                Textarea::make('description')->label('何を見るための集計か')->rows(2)->columnSpanFull(),
                Textarea::make('sql')->label('SQL（読むだけ）')->required()->rows(8)->columnSpanFull()
                    ->extraInputAttributes(['style' => 'font-family:monospace;font-size:13px'])
                    ->helperText('SELECT か WITH で始まる1文だけ。保存すると確認済みの印は外れ、確かめ直しになります。'),
                Toggle::make('on_dashboard')->label('ダッシュボードに出す')->helperText('確認済みの集計だけが出ます。'),
                TextInput::make('dashboard_sort')->label('ダッシュボードの並び順')->numeric()->default(100)->helperText('小さいほど上に出ます。'),
                TextInput::make('created_by')->label('作った人')->default(fn () => auth()->user()?->name),
            ]);
    }
}
