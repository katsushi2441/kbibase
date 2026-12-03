<?php

namespace App\Services;

use App\Models\Question;
use App\Models\ReportLog;
use Illuminate\Support\Facades\Mail;

/**
 * 定期のメール（2026-11-28）。保存した集計をその場で実行し直し、結果の表と「どう数えたか」を付けて送る。
 * 送れても送れなくても report_logs に残す。
 */
class ReportMailer
{
    public const MAX_ROWS = 50;   // メールに載せる行数（全部はリンク先で見る）

    public function send(Question $q, string $trigger = 'schedule', ?array $to = null): ReportLog
    {
        $to ??= $q->recipientList();
        $log = new ReportLog(['question_id' => $q->id, 'title' => $q->title, 'recipients' => implode(', ', $to), 'trigger' => $trigger]);
        try {
            if (! $to) {
                throw new \RuntimeException('送り先がありません');
            }
            if (config('kbibase.demo')) {
                throw new \RuntimeException('デモではメールを送りません');
            }
            $r = $q->runAndStore();
            $subject = '【Kurage BI Base】'.$q->title.'（'.now()->format('Y-m-d').'）';
            Mail::html($this->html($q, $r, $trigger), function ($m) use ($to, $subject) {
                $m->to($to)->subject($subject);
            });
            $log->fill(['ok' => true, 'row_count' => $r['row_count'] ?? 0, 'message' => '送りました']);
            if ($trigger === 'schedule') {
                $q->forceFill(['last_sent_at' => now()])->saveQuietly();
            }
        } catch (\Throwable $e) {
            $log->fill(['ok' => false, 'message' => mb_substr($e->getMessage(), 0, 500)]);
        }
        $log->save();
        return $log;
    }

    public function html(Question $q, array $r, string $trigger = 'schedule'): string
    {
        $cols = $r['columns'] ?? [];
        $rows = array_slice($r['rows'] ?? [], 0, self::MAX_ROWS);
        $url = rtrim((string) config('app.url'), '/').'/admin/questions/'.$q->id;
        $td = 'padding:6px 10px;border-bottom:1px solid #eef0f3;font-size:13px';
        $h = '<div style="font-family:-apple-system,Segoe UI,Hiragino Sans,Meiryo,sans-serif;color:#111827;max-width:760px">';
        $h .= '<p style="margin:0 0 4px;color:#6b7280;font-size:12px">Kurage BI Base ・ 定期のメール（'.e($q->scheduleText()).'）</p>';
        $h .= '<h2 style="margin:0 0 6px;font-size:19px">'.e($q->title).'</h2>';
        if (! empty($r['period']['label'])) {
            $h .= '<p style="margin:0 0 8px;font-size:14px"><b>期間：'.e($r['period']['label']).'</b></p>';
        }
        if ($q->description) {
            $h .= '<p style="margin:0 0 12px;color:#374151;font-size:14px">'.e($q->description).'</p>';
        }
        $h .= '<table style="border-collapse:collapse;margin:8px 0"><tr>';
        foreach ($cols as $c) {
            $h .= '<th style="'.$td.';text-align:left;background:#f3f4f6">'.e($c).'</th>';
        }
        $h .= '</tr>';
        foreach ($rows as $row) {
            $h .= '<tr>';
            foreach ($cols as $c) {
                $v = $row[$c] ?? '';
                $num = \App\Support\Cell::isNumber((string) $c, $v);
                $h .= '<td style="'.$td.($num ? ';text-align:right' : '').'">'.e($num ? \App\Support\Cell::text((string) $c, $v) : $v).'</td>';
            }
            $h .= '</tr>';
        }
        $h .= '</table>';
        $n = $r['row_count'] ?? 0;
        $h .= '<p style="color:#6b7280;font-size:12px;margin:4px 0 16px">'.$n.'行'.($n > self::MAX_ROWS ? '（メールには最初の'.self::MAX_ROWS.'行）' : '').'・'.now()->format('Y-m-d H:i').' に集計</p>';
        $h .= '<p style="margin:0 0 18px"><a href="'.e($url).'" style="background:#d97706;color:#fff;text-decoration:none;padding:8px 14px;border-radius:6px;font-size:14px">Kurage BI Base で開く</a></p>';
        $h .= '<div style="border-top:1px solid #e5e7eb;padding-top:10px;font-size:12.5px;color:#374151">';
        $h .= '<p style="margin:0 0 6px"><b>どう数えたか</b>（確認：'.($q->status === 'verified' ? e($q->verified_by ?: '済み').($q->verified_at ? ' '.$q->verified_at->format('Y-m-d') : '') : '<span style="color:#b45309">確認待ち（まだ人が確かめていません）</span>').'・データ：'.e(optional($q->dataSource)->name).'）</p>';
        foreach ($q->metrics() as $m) {
            $h .= '<p style="margin:0 0 4px">・<b>'.e($m->name).'</b>：'.e($m->definition).'</p>';
        }
        $h .= '<pre style="white-space:pre-wrap;background:#f9fafb;border:1px solid #e5e7eb;border-radius:6px;padding:8px 10px;font-size:12px">'.e($q->sql).'</pre>';
        $h .= '<p style="color:#9ca3af;font-size:11.5px">このメールは Kurage BI Base が自動で送っています。送り先や時刻は、集計の画面の「定期のメール」で変えられます。</p>';
        return $h.'</div></div>';
    }
}
