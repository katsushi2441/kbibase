<?php

namespace App\Models;

use App\Services\ReadOnlyQuery;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 保存した集計（2026-11-28）。AI か人が作った「読むだけの SQL」と、その結果。
 * AI が作ったものは確認待ち（pending）で入り、人が中身（使った定義・SQL・結果）を見てから確認済み（verified）にする。
 */
class Question extends Model
{
    protected $fillable = ['data_source_id', 'title', 'description', 'sql', 'metric_ids', 'chart', 'status',
        'created_by', 'verified_by', 'verified_at', 'last_result', 'last_run_at', 'on_dashboard', 'dashboard_sort',
        'schedule', 'schedule_hour', 'schedule_weekday', 'schedule_day', 'recipients', 'last_sent_at'];

    public const CHARTS = ['table' => '表', 'number' => '数字1つ', 'bar' => '棒グラフ', 'line' => '折れ線'];

    public const STATUSES = ['pending' => '確認待ち', 'verified' => '確認済み'];

    public const SCHEDULES = ['none' => '送らない', 'daily' => '毎日', 'weekly' => '毎週', 'monthly' => '毎月'];

    public const WEEKDAYS = ['日', '月', '火', '水', '木', '金', '土'];

    protected function casts(): array
    {
        return ['metric_ids' => 'array', 'last_result' => 'array', 'verified_at' => 'datetime', 'last_run_at' => 'datetime', 'on_dashboard' => 'boolean', 'last_sent_at' => 'datetime'];
    }

    public function dataSource(): BelongsTo
    {
        return $this->belongsTo(DataSource::class);
    }

    /** 使った数字の定義（Metric）。 */
    public function metrics()
    {
        return Metric::whereIn('id', (array) $this->metric_ids)->get();
    }

    /** 読むだけで実行し、結果を残す。 */
    public function runAndStore(int $limit = 1000): array
    {
        $r = (new ReadOnlyQuery($this->dataSource))->run($this->sql, $limit);
        $this->forceFill(['last_result' => $r, 'last_run_at' => now()])->save();
        return $r;
    }

    /** ダッシュボード用の結果。最後の実行から5分以上たっていれば実行し直す（読むだけなので軽い）。 */
    public function freshResult(): array
    {
        if (! $this->last_result || ! $this->last_run_at || $this->last_run_at->lt(now()->subMinutes(5))) {
            try {
                return $this->runAndStore();
            } catch (\Throwable $e) {
                return $this->last_result ?: ['columns' => [], 'rows' => [], 'error' => $e->getMessage()];
            }
        }
        return $this->last_result;
    }

    /** 送り先のメールアドレス（カンマ・改行・空白で区切ったもの）。 */
    public function recipientList(): array
    {
        $list = preg_split('/[\s,、]+/u', (string) $this->recipients, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return array_values(array_unique(array_filter($list, fn ($a) => filter_var($a, FILTER_VALIDATE_EMAIL))));
    }

    /** 「毎月1日 8時」のような読める形。 */
    public function scheduleText(): string
    {
        return match ($this->schedule) {
            'daily' => '毎日 '.$this->schedule_hour.'時',
            'weekly' => '毎週'.(self::WEEKDAYS[$this->schedule_weekday] ?? '?').'曜 '.$this->schedule_hour.'時',
            'monthly' => '毎月'.$this->schedule_day.'日 '.$this->schedule_hour.'時',
            default => '送らない',
        };
    }

    /** いまから見て、直近の「送る時刻」（日本時間）。送らない設定なら null。 */
    public function lastDueAt(?\Carbon\CarbonInterface $now = null): ?\Carbon\CarbonInterface
    {
        $now = ($now ?? now())->copy()->setTimezone('Asia/Tokyo');
        $h = (int) $this->schedule_hour;
        switch ($this->schedule) {
            case 'daily':
                $t = $now->copy()->setTime($h, 0);
                return $t->gt($now) ? $t->subDay() : $t;
            case 'weekly':
                $t = $now->copy()->setTime($h, 0);
                $back = ($t->dayOfWeek - (int) $this->schedule_weekday + 7) % 7;
                $t->subDays($back);
                return $t->gt($now) ? $t->subWeek() : $t;
            case 'monthly':
                $d = max(1, min(28, (int) $this->schedule_day));
                $t = $now->copy()->setDate($now->year, $now->month, $d)->setTime($h, 0);
                return $t->gt($now) ? $t->subMonthNoOverflow() : $t;
        }
        return null;
    }

    /**
     * いま送るべきか。確認済みで、送り先があり、直近の送る時刻から6時間以内で、その時刻のあとにまだ送っていないもの。
     * 6時間を過ぎたら、その回は飛ばす（止まっていた仕組みが動き出したときに、古い回をまとめて送らないため）。
     */
    public function isDue(?\Carbon\CarbonInterface $now = null): bool
    {
        $now ??= now();
        $due = $this->lastDueAt($now);
        if (! $due || $this->status !== 'verified' || ! $this->recipientList()) {
            return false;
        }
        if ($due->lt($now->copy()->subHours(6))) {
            return false;
        }
        return ! $this->last_sent_at || $this->last_sent_at->lt($due);
    }

    /** SQL を直したら、確認済みの印は外す（中身が変わったので確かめ直す）。 */
    protected static function booted(): void
    {
        static::saving(function (Question $q) {
            ReadOnlyQuery::validate((string) $q->sql);
            if ($q->isDirty('sql') && $q->exists && $q->status === 'verified') {
                $q->status = 'pending';
                $q->verified_by = null;
                $q->verified_at = null;
            }
        });
    }
}
