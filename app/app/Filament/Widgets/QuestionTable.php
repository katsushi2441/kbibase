<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Questions\Schemas\QuestionInfolist;
use App\Models\Question;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\Widget;

/** 表の集計。保存した集計の詳細と同じ表を出す（最初の200行）。 */
class QuestionTable extends Widget
{
    use InteractsWithPageFilters;

    public ?int $questionId = null;

    protected static bool $isDiscovered = false;

    protected string $view = 'filament.widgets.question-table';

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    protected function getViewData(): array
    {
        $q = Question::find($this->questionId);
        $r = $q?->resultFor($this->pageFilters);
        $html = $q ? QuestionInfolist::resultHtml($q, $r) : '';
        if ($q && empty($r['error']) && ($daily = $this->dailyHtml($q, $r))) {
            $html = new \Illuminate\Support\HtmlString('<p style="font-weight:700;font-size:13px;margin:0 0 6px">期間の合計</p>'.$html
                .'<p style="font-weight:700;font-size:13px;margin:18px 0 6px">日別</p>'.$daily);
        }
        return ['q' => $q, 'html' => $html,
            'sub' => $q ? implode('・', array_filter([$r['period']['label'] ?? '確認済み・'.optional($q->last_run_at)->format('m-d H:i').' 時点', $q->importedLabel()])) : null];
    }

    /**
     * 期間が2日以上のとき、同じ集計を1日ずつ実行して日別の表も出す（2026-12-03 ユーザー「グラフは日別なのに、表は合計値しかない。表も日別と合計とみたいよ」）。
     * 集計の SQL は変えず、{{from}}・{{to}} に1日ずつの日付を入れて実行し、先頭に「日付」の列を足して新しい日から並べる。
     * もともと日付の列がある集計（日別の表）と、62日を超える期間（全期間など）は出さない。
     */
    private function dailyHtml(Question $q, array $r): ?string
    {
        $p = $r['period'] ?? null;
        if (! $p || empty($p['from']) || empty($p['to'])) {
            return null;
        }
        foreach ((array) ($r['columns'] ?? []) as $c) {
            if (preg_match('/^(date|day|日付|日)$/iu', (string) $c)) {
                return null;
            }
        }
        $a = \Carbon\CarbonImmutable::parse($p['from'], 'Asia/Tokyo');
        $b = \Carbon\CarbonImmutable::parse($p['to'], 'Asia/Tokyo');
        $days = (int) $a->diffInDays($b);
        if ($days < 2) {
            return null;
        }
        if ($days > 62) {
            return '<p style="color:#6b7280;font-size:12px">日別の表は62日までの期間で出します。</p>';
        }
        $cols = null;
        $rows = [];
        for ($d = $b->subDay(); $d->gte($a); $d = $d->subDay()) {
            $one = ['from' => $d->format('Y-m-d H:i:s'), 'to' => $d->addDay()->format('Y-m-d H:i:s'), 'label' => $d->format('n/j'), 'preset' => 'custom'];
            try {
                $res = \Illuminate\Support\Facades\Cache::remember('qd'.$q->id.':'.md5($q->sql).':'.$one['from'], 300, fn () => $q->runFor($one, 200));
            } catch (\Throwable $e) {
                return '<p style="color:#b91c1c;font-size:12px">日別の表を作れませんでした：'.e($e->getMessage()).'</p>';
            }
            $cols ??= $res['columns'] ?? null;
            foreach ((array) ($res['rows'] ?? []) as $row) {
                $rows[] = ['日付' => $d->format('n/j').'（'.['日', '月', '火', '水', '木', '金', '土'][$d->dayOfWeek].'）'] + $row;
            }
        }
        if (! $rows) {
            return '<p style="color:#6b7280;font-size:12px">どの日もデータがありません。</p>';
        }
        $all = array_merge(['日付'], $cols ?: array_keys(array_slice($rows[0], 1)));
        $h = '<div style="overflow-x:auto;max-height:520px;overflow-y:auto"><table style="border-collapse:collapse;font-size:13px;min-width:50%"><thead><tr>';
        foreach ($all as $c) {
            $h .= '<th style="text-align:left;padding:6px 10px;border-bottom:1px solid #e5e7eb;background:#f9fafb;position:sticky;top:0">'.e($c).'</th>';
        }
        $h .= '</tr></thead><tbody>';
        $prev = null;
        foreach ($rows as $row) {
            $first = $row['日付'] !== $prev;
            $prev = $row['日付'];
            $h .= '<tr'.($first ? ' style="border-top:2px solid #e5e7eb"' : '').'>';
            foreach ($all as $c) {
                $v = $row[$c] ?? '';
                if ($c === '日付' && ! $first) {
                    $v = '';
                }
                $num = $c !== '日付' && \App\Support\Cell::isNumber((string) $c, $v);
                $h .= '<td style="padding:6px 10px;border-bottom:1px solid #f3f4f6;'.($num ? 'text-align:right;font-variant-numeric:tabular-nums' : '').($c === '日付' ? 'white-space:nowrap;font-weight:600' : '').'">'
                    .e($num ? \App\Support\Cell::text((string) $c, $v) : $v).'</td>';
            }
            $h .= '</tr>';
        }
        return $h.'</tbody></table></div><p style="color:#6b7280;font-size:12px;margin-top:6px">'.count($rows).'行・1日ずつ同じ集計を実行（データの無い日は出していません）</p>';
    }
}
