<?php

namespace App\Filament\Resources\Questions\Schemas;

use App\Models\Metric;
use App\Models\Question;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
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
                Section::make('定期のメール')->columnSpanFull()->columns(4)
                    ->description('決まった時刻に、この集計を実行し直して結果をメールで送ります。確認済みの集計だけが送られます。')
                    ->schema([
                        Select::make('schedule')->label('送る間隔')->options(Question::SCHEDULES)->default('none')->required()->live(),
                        Select::make('schedule_weekday')->label('曜日')->options(Question::WEEKDAYS)->default(1)
                            ->visible(fn (Get $get) => $get('schedule') === 'weekly'),
                        Select::make('schedule_day')->label('日')->options(array_combine(range(1, 28), array_map(fn ($d) => $d.'日', range(1, 28))))->default(1)
                            ->visible(fn (Get $get) => $get('schedule') === 'monthly'),
                        Select::make('schedule_hour')->label('時刻（日本時間）')->options(array_map(fn ($h) => $h.'時', range(0, 23)))->default(8)
                            ->visible(fn (Get $get) => $get('schedule') !== 'none'),
                        Textarea::make('recipients')->label('送り先')->rows(2)->columnSpanFull()
                            ->placeholder("tanaka@example.co.jp, suzuki@example.co.jp")
                            ->helperText('カンマか改行で区切ります。')
                            ->visible(fn (Get $get) => $get('schedule') !== 'none')
                            ->required(fn (Get $get) => $get('schedule') !== 'none'),
                    ]),
            ]);
    }
}
