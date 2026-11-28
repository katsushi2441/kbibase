<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\QuestionChart;
use App\Filament\Widgets\QuestionStat;
use App\Filament\Widgets\QuestionTable;
use App\Models\Question;
use App\Support\Period;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

/**
 * ダッシュボード（2026-11-28）。確認済み（verified）で「ダッシュボードに出す」印の付いた集計を、
 * 見せ方（数字1つ・棒・折れ線・表）に合わせた部品で並べる。確認待ちのものは出さない。
 */
class Dashboard extends BaseDashboard
{
    use HasFiltersForm;

    /**
     * 期間の絞り込み（2026-11-28）。SQL に {{from}}・{{to}} がある集計だけが切り替わる。
     * 選ばないときは、集計ごとの「いつもの期間」で出す。
     */
    public function filtersForm(Schema $schema): Schema
    {
        $uses = Question::where('status', 'verified')->where('on_dashboard', true)->get()->filter->usesPeriod()->count();
        return $schema->components([
            Section::make()->columnSpanFull()->columns(['md' => 4])->schema([
                Select::make('period')->label('期間')->options(Period::PRESETS)->placeholder('集計ごとのいつもの期間')
                    ->helperText($uses ? "期間で切り替わる集計：{$uses}件" : '期間で切り替わる集計はまだありません'),
                DatePicker::make('from')->label('から')->native(false)->displayFormat('Y-m-d')
                    ->visible(fn (Get $get) => $get('period') === 'custom'),
                DatePicker::make('to')->label('まで')->native(false)->displayFormat('Y-m-d')
                    ->visible(fn (Get $get) => $get('period') === 'custom'),
            ]),
        ]);
    }

    public function getWidgets(): array
    {
        return Question::where('status', 'verified')->where('on_dashboard', true)
            ->orderBy('dashboard_sort')->orderBy('id')->get()
            ->map(fn (Question $q) => match ($q->chart) {
                'number' => QuestionStat::make(['questionId' => $q->id]),
                'bar', 'line' => QuestionChart::make(['questionId' => $q->id]),
                default => QuestionTable::make(['questionId' => $q->id]),
            })->all();
    }

    /** 出せる集計が無いときの案内。 */
    public function getSubheading(): ?string
    {
        $n = Question::where('status', 'verified')->where('on_dashboard', true)->count();
        if ($n > 0) {
            return null;
        }
        $wait = Question::where('status', 'pending')->count();
        return 'ダッシュボードに出せる集計がまだありません。「保存した集計」で中身を確かめて「確認済みにする」を押し、「ダッシュボードに出す」に印を付けてください。'
            .($wait ? "（確認待ち {$wait} 件）" : '');
    }

    public function getColumns(): int|array
    {
        return ['md' => 2, 'xl' => 4];   // 数字のカードは4つ並び、グラフは2つ並び、表は横いっぱい
    }
}
