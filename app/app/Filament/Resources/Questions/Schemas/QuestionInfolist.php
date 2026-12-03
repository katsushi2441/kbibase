<?php

namespace App\Filament\Resources\Questions\Schemas;

use App\Models\Question;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

class QuestionInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('結果')->columnSpanFull()->schema([
                    TextEntry::make('last_result')->hiddenLabel()->state(fn (Question $record) => self::resultHtml($record)),
                ]),
                Section::make('中身（どう数えたか）')->columnSpanFull()->columns(2)->schema([
                    TextEntry::make('status')->label('確認')->badge()
                        ->formatStateUsing(fn ($state) => Question::STATUSES[$state] ?? $state)
                        ->color(fn ($state) => $state === 'verified' ? 'success' : 'warning'),
                    TextEntry::make('verified_by')->label('確認した人')->placeholder('—')
                        ->formatStateUsing(fn ($state, Question $record) => $state.($record->verified_at ? '（'.$record->verified_at->format('Y-m-d H:i').'）' : '')),
                    TextEntry::make('created_by')->label('作った人')->placeholder('—'),
                    TextEntry::make('dataSource.name')->label('データ'),
                    TextEntry::make('metric_ids')->label('使った数字の定義')->columnSpanFull()
                        ->state(fn (Question $record) => new HtmlString($record->metrics()->map(fn ($m) => '<b>'.e($m->name).'</b>：'.e($m->definition))->implode('<br>') ?: '—')),
                    TextEntry::make('default_period')->label('期間')
                        ->state(fn (Question $record) => $record->usesPeriod()
                            ? 'いつもは'.$record->defaultPeriod()['label'].'。ダッシュボードで選んだ期間に切り替わります'
                            : '期間を使わない集計（SQL に {{from}}・{{to}} がありません）'),
                    TextEntry::make('schedule')->label('定期のメール')
                        ->state(fn (Question $record) => $record->schedule === 'none' ? '送らない'
                            : $record->scheduleText().' → '.implode(', ', $record->recipientList())
                              .($record->status !== 'verified' ? '（確認済みになるまで送りません）' : '')
                              .($record->last_sent_at ? '・前回 '.$record->last_sent_at->format('Y-m-d H:i') : '')),
                    TextEntry::make('description')->label('何を見るための集計か')->placeholder('—')->columnSpanFull(),
                    TextEntry::make('sql')->label('SQL')->columnSpanFull()
                        ->state(fn (Question $record) => new HtmlString('<pre style="white-space:pre-wrap;font-size:12.5px;background:#111827;color:#d1fae5;border-radius:8px;padding:10px 12px">'.e($record->sql).'</pre>')),
                ]),
            ]);
    }

    /** 最後に実行した結果を表にする（最初の200行まで）。 */
    public static function resultHtml(Question $q, ?array $r = null): HtmlString
    {
        $r ??= $q->last_result;
        if (! empty($r['error'])) {
            return new HtmlString('<p style="color:#b91c1c">実行できませんでした：'.e($r['error']).'</p>');
        }
        if (! $r) {
            return new HtmlString('<p style="color:#6b7280">まだ実行していません。右上の「実行する」を押してください。</p>');
        }
        $cols = $r['columns'] ?? [];
        $rows = array_slice($r['rows'] ?? [], 0, 200);
        $h = '<div style="overflow-x:auto"><table style="border-collapse:collapse;font-size:13px;min-width:50%"><thead><tr>';
        foreach ($cols as $c) {
            $h .= '<th style="text-align:left;padding:6px 10px;border-bottom:1px solid #e5e7eb;background:#f9fafb">'.e($c).'</th>';
        }
        $h .= '</tr></thead><tbody>';
        foreach ($rows as $row) {
            $h .= '<tr>';
            foreach ($cols as $c) {
                $v = $row[$c] ?? '';
                $num = \App\Support\Cell::isNumber((string) $c, $v);
                $h .= '<td style="padding:6px 10px;border-bottom:1px solid #f3f4f6;'.($num ? 'text-align:right;font-variant-numeric:tabular-nums' : '').'">'.e($num ? \App\Support\Cell::text((string) $c, $v) : $v).'</td>';
            }
            $h .= '</tr>';
        }
        $h .= '</tbody></table></div><p style="color:#6b7280;font-size:12px;margin-top:6px">'.($r['row_count'] ?? 0).'行'.(! empty($r['truncated']) ? '（上限で打ち切り）' : '')
            .'・'.($r['elapsed_ms'] ?? 0).'ミリ秒・'.e($r['ran_at'] ?? optional($q->last_run_at)->format('Y-m-d H:i')).' に実行'
            .(! empty($r['period']['label']) ? '・期間：'.e($r['period']['label']) : '').'</p>';
        return new HtmlString($h);
    }
}
