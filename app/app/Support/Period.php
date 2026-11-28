<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use RuntimeException;

/**
 * 集計の期間（2026-11-28）。SQL に {{from}}・{{to}} と書いておくと、選んだ期間の日時（日本時間の文字列）が入る。
 *   {{from}} … 期間の最初（その日の 00:00:00 を含む）
 *   {{to}}   … 期間の終わりの翌日の 00:00:00（含まない）
 * 書き方: created_at >= {{from}} AND created_at < {{to}}
 * 入れるのはこちらで作った 'YYYY-MM-DD HH:MM:SS' の文字列だけなので、利用者が選んだ値がそのまま SQL に入ることはない。
 */
class Period
{
    public const PRESETS = [
        'today' => '今日', 'yesterday' => '昨日', 'this_week' => '今週', 'last_week' => '先週',
        'this_month' => '今月', 'last_month' => '先月', 'last_7' => '直近7日', 'last_30' => '直近30日',
        'this_year' => '今年', 'last_year' => '去年', 'all' => '全期間', 'custom' => '日付を指定',
    ];

    /** @return array{from: string, to: string, label: string, preset: string} */
    public static function resolve(?string $preset, ?string $from = null, ?string $to = null, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now('Asia/Tokyo');
        $d = $now->startOfDay();
        $preset = array_key_exists((string) $preset, self::PRESETS) ? $preset : 'this_month';
        [$a, $b] = match ($preset) {
            'today' => [$d, $d->addDay()],
            'yesterday' => [$d->subDay(), $d],
            'this_week' => [$d->startOfWeek(CarbonImmutable::MONDAY), $d->addDay()],
            'last_week' => [$d->startOfWeek(CarbonImmutable::MONDAY)->subWeek(), $d->startOfWeek(CarbonImmutable::MONDAY)],
            'this_month' => [$d->startOfMonth(), $d->addDay()],
            'last_month' => [$d->startOfMonth()->subMonthNoOverflow(), $d->startOfMonth()],
            'last_7' => [$d->subDays(6), $d->addDay()],
            'last_30' => [$d->subDays(29), $d->addDay()],
            'this_year' => [$d->startOfYear(), $d->addDay()],
            'last_year' => [$d->startOfYear()->subYear(), $d->startOfYear()],
            'all' => [CarbonImmutable::create(2000, 1, 1, 0, 0, 0, 'Asia/Tokyo'), CarbonImmutable::create(2100, 1, 1, 0, 0, 0, 'Asia/Tokyo')],
            'custom' => self::custom($from, $to, $d),
        };
        $label = $preset === 'custom' || $preset === 'all'
            ? ($preset === 'all' ? '全期間' : $a->format('Y-m-d').'〜'.$b->subDay()->format('Y-m-d'))
            : self::PRESETS[$preset].'（'.$a->format('n/j').'〜'.$b->subDay()->format('n/j').'）';
        return ['from' => $a->format('Y-m-d H:i:s'), 'to' => $b->format('Y-m-d H:i:s'), 'label' => $label, 'preset' => $preset];
    }

    private static function custom(?string $from, ?string $to, CarbonImmutable $today): array
    {
        $p = fn ($s) => preg_match('/^\d{4}-\d{2}-\d{2}/', (string) $s) ? CarbonImmutable::parse(substr($s, 0, 10), 'Asia/Tokyo')->startOfDay() : null;
        $a = $p($from) ?? $today->startOfMonth();
        $b = ($p($to) ?? $today)->addDay();
        if ($b->lte($a)) {
            throw new RuntimeException('期間の終わりが始まりより前です');
        }
        return [$a, $b];
    }

    public static function uses(string $sql): bool
    {
        return str_contains($sql, '{{from}}') || str_contains($sql, '{{to}}');
    }

    /** {{from}}・{{to}} を期間の文字列に置き換える。 */
    public static function apply(string $sql, array $period): string
    {
        return strtr($sql, ['{{from}}' => "'".$period['from']."'", '{{to}}' => "'".$period['to']."'"]);
    }
}
