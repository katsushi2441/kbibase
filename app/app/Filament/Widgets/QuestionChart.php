<?php

namespace App\Filament\Widgets;

use App\Models\Question;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\ChartWidget;

/** 棒グラフ・折れ線の集計。1列目を横軸、2列目から先の数の列を系列にする。 */
class QuestionChart extends ChartWidget
{
    use InteractsWithPageFilters;

    public ?int $questionId = null;

    protected static bool $isDiscovered = false;

    protected ?string $maxHeight = '320px';

    protected int|string|array $columnSpan = 2;

    protected static bool $isLazy = false;

    private function question(): ?Question
    {
        return Question::find($this->questionId);
    }

    private function result(): array
    {
        return $this->question()?->resultFor($this->pageFilters) ?? [];
    }

    public function getHeading(): ?string
    {
        return $this->question()?->title;
    }

    public function getDescription(): ?string
    {
        $q = $this->question();
        if (! $q) {
            return null;
        }
        $r = $this->result();
        return ! empty($r['error']) ? '実行できませんでした：'.$r['error'] : implode('・', array_filter([$r['period']['label'] ?? '確認済み・'.optional($q->last_run_at)->format('m-d H:i').' 時点', $q->importedLabel()]));
    }

    protected function getType(): string
    {
        return $this->question()?->chart === 'line' ? 'line' : 'bar';
    }

    protected function getOptions(): array
    {
        $two = count($this->result()['columns'] ?? []) > 2;
        return ['scales' => array_filter([
            'y' => ['position' => 'left', 'beginAtZero' => true],
            'y1' => $two ? ['position' => 'right', 'beginAtZero' => true, 'grid' => ['drawOnChartArea' => false]] : null,
        ])];
    }

    protected function getData(): array
    {
        $q = $this->question();
        if (! $q) {
            return ['datasets' => [], 'labels' => []];
        }
        $r = $this->result();
        $cols = $r['columns'] ?? [];
        $rows = $r['rows'] ?? [];
        if (! $cols) {
            return ['datasets' => [], 'labels' => []];
        }
        $labelCol = $cols[0];
        $colors = ['#14b8a6', '#6366f1', '#f59e0b', '#ef4444'];
        $datasets = [];
        foreach (array_slice($cols, 1) as $i => $c) {
            // 2つ目の数は右の目盛り（件数と金額のように桁が違うと、左だけでは片方が見えなくなる）
            $datasets[] = ['label' => $c, 'data' => array_map(fn ($row) => is_numeric($row[$c] ?? null) ? (float) $row[$c] : null, $rows),
                'backgroundColor' => $colors[$i % 4], 'borderColor' => $colors[$i % 4], 'yAxisID' => $i === 1 ? 'y1' : 'y'];
        }
        return ['datasets' => $datasets, 'labels' => array_map(fn ($row) => (string) ($row[$labelCol] ?? ''), $rows)];
    }
}
