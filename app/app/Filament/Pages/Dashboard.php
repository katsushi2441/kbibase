<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\QuestionChart;
use App\Filament\Widgets\QuestionStat;
use App\Filament\Widgets\QuestionTable;
use App\Models\Question;
use Filament\Pages\Dashboard as BaseDashboard;

/**
 * ダッシュボード（2026-11-28）。確認済み（verified）で「ダッシュボードに出す」印の付いた集計を、
 * 見せ方（数字1つ・棒・折れ線・表）に合わせた部品で並べる。確認待ちのものは出さない。
 */
class Dashboard extends BaseDashboard
{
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
        return ['md' => 2, 'xl' => 3];
    }
}
