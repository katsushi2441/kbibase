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
        'created_by', 'verified_by', 'verified_at', 'last_result', 'last_run_at', 'on_dashboard', 'dashboard_sort'];

    public const CHARTS = ['table' => '表', 'number' => '数字1つ', 'bar' => '棒グラフ', 'line' => '折れ線'];

    public const STATUSES = ['pending' => '確認待ち', 'verified' => '確認済み'];

    protected function casts(): array
    {
        return ['metric_ids' => 'array', 'last_result' => 'array', 'verified_at' => 'datetime', 'last_run_at' => 'datetime', 'on_dashboard' => 'boolean'];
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
