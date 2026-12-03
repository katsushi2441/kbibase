<?php

namespace App\Filament\Widgets;

use App\Models\Question;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** 数字1つの集計（結果の1行目・最後の列）をカードで出す。 */
class QuestionStat extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    public ?int $questionId = null;

    protected static bool $isDiscovered = false;

    protected int|string|array $columnSpan = 1;

    protected static bool $isLazy = false;

    protected function getStats(): array
    {
        $q = Question::find($this->questionId);
        if (! $q) {
            return [];
        }
        $r = $q->resultFor($this->pageFilters);
        $row = $r['rows'][0] ?? [];
        $v = $row ? end($row) : null;
        $label = is_numeric($v) ? number_format((float) $v) : (string) ($v ?? '—');
        return [Stat::make($q->title, $label)->description(! empty($r['error']) ? '実行できませんでした' : implode('・', array_filter([$r['period']['label'] ?? '確認済み・'.($r['ran_at'] ?? optional($q->last_run_at)->format('m-d H:i')).' 時点', $q->importedLabel()])))];
    }

    protected function getColumns(): int
    {
        return 1;
    }
}
