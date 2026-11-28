<?php

namespace App\Mcp;

use App\Models\DataSource;
use App\Models\Metric;
use App\Models\Question;
use App\Services\ReadOnlyQuery;
use App\Support\Period;
use RuntimeException;

/**
 * MCP の道具（2026-11-28）。AI ができるのは、ここにある操作だけ。
 * 集計は ReadOnlyQuery を通すので読むだけ。保存した集計は必ず確認待ちで入り、人が確認済みにするまでダッシュボードに出ない。
 */
class Tools
{
    public static function definitions(): array
    {
        $o = fn (array $props = [], array $req = []) => ['type' => 'object', 'properties' => (object) $props, 'required' => $req];
        $int = fn (string $d) => ['type' => 'integer', 'description' => $d];
        $str = fn (string $d) => ['type' => 'string', 'description' => $d];
        $period = ['type' => 'string', 'enum' => array_keys(Period::PRESETS), 'description' => '{{from}}・{{to}} に入れる期間（既定 this_month）。'.implode('・', array_map(fn ($k, $v) => "$k=$v", array_keys(Period::PRESETS), Period::PRESETS))];
        return [
            ['name' => 'list_sources', 'description' => 'データのつなぎ先の一覧（id・名前・見てよい表）。', 'inputSchema' => $o()],
            ['name' => 'describe_source', 'description' => 'つなぎ先で集計に使える表と列（個人情報などの見せない列は除かれている）。SQL を書く前に必ず読む。', 'inputSchema' => $o(['source_id' => $int('つなぎ先の id')], ['source_id'])],
            ['name' => 'list_metrics', 'description' => '数字の定義集（受注・売上などの数え方・数える日付・見本の SQL）。集計の前に必ず読み、数え方を守る。', 'inputSchema' => $o(['source_id' => $int('つなぎ先の id（省略ですべて）')])],
            ['name' => 'run_query', 'description' => '読むだけの SQL（SELECT か WITH で始まる1文）を実行する。書き換えはできない。結果に実行した SQL が付く。日時は日本時間の文字列（YYYY-MM-DD HH:MM:SS）で入っている。期間で区切る集計は、日付を直接書かずに created_at >= {{from}} AND created_at < {{to}} のように {{from}}・{{to}} を書く（引用符は付けない）。period で選んだ期間が入り、保存するとダッシュボードの期間の絞り込みで切り替わる。', 'inputSchema' => $o(['source_id' => $int('つなぎ先の id'), 'sql' => $str('読むだけの SQL'), 'limit' => $int('最大の行数（既定 200・最大 10000）'),
                'period' => $period, 'from' => $str('period が custom のときの始まり（YYYY-MM-DD）'), 'to' => $str('period が custom のときの終わり（YYYY-MM-DD・その日を含む）')], ['source_id', 'sql'])],
            ['name' => 'list_questions', 'description' => '保存した集計の一覧（id・名前・確認の状態・ダッシュボードに出すか）。', 'inputSchema' => $o()],
            ['name' => 'get_question', 'description' => '保存した集計の中身（SQL・使った定義・最後の結果）。run を true にすると読むだけで実行し直す。', 'inputSchema' => $o(['question_id' => $int('集計の id'), 'run' => ['type' => 'boolean', 'description' => '実行し直すか']], ['question_id'])],
            ['name' => 'save_question', 'description' => '集計を保存する。必ず「確認待ち」で入り、人が中身を確かめて確認済みにするまでダッシュボードには出ない。使った数字の定義の id を metric_ids に入れる。', 'inputSchema' => $o([
                'source_id' => $int('つなぎ先の id'), 'title' => $str('集計の名前'), 'sql' => $str('読むだけの SQL'),
                'description' => $str('何を見るための集計か'), 'chart' => ['type' => 'string', 'enum' => array_keys(Question::CHARTS), 'description' => '見せ方（table / number / bar / line）'],
                'metric_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => '使った数字の定義の id'],
                'default_period' => ['type' => 'string', 'enum' => array_keys(array_diff_key(Period::PRESETS, ['custom' => 1])), 'description' => 'SQL に {{from}}・{{to}} があるときの、いつもの期間（メールと最初の表示。既定 this_month）'],
            ], ['source_id', 'title', 'sql'])],
            ['name' => 'add_to_dashboard', 'description' => '保存した集計に「ダッシュボードに出す」の印を付ける。確認待ちのものは、人が確認済みにするまで出ない。', 'inputSchema' => $o(['question_id' => $int('集計の id'), 'sort' => $int('並び順（小さいほど上・既定 100）')], ['question_id'])],
            ['name' => 'read_dashboard', 'description' => 'ダッシュボードに出ている集計（確認済みのものだけ）と、その数字。', 'inputSchema' => $o()],
        ];
    }

    /** 道具を実行する。返り値は [結果の配列, 記録に残す要約]。 */
    public static function call(string $name, array $a, string $client): array
    {
        $src = fn () => DataSource::where('enabled', true)->findOrFail((int) ($a['source_id'] ?? 0));
        switch ($name) {
            case 'list_sources':
                $rows = DataSource::where('enabled', true)->get(['id', 'name', 'allowed_tables', 'note'])->toArray();
                return [$rows, count($rows).'件'];
            case 'describe_source':
                $s = $src();
                return [['source' => $s->name, 'tables' => (new ReadOnlyQuery($s))->schema()], $s->name];
            case 'list_metrics':
                $q = Metric::query();
                if (! empty($a['source_id'])) {
                    $q->where('data_source_id', (int) $a['source_id']);
                }
                $rows = $q->get(['id', 'data_source_id', 'name', 'unit', 'definition', 'date_column', 'sql'])->toArray();
                return [$rows, count($rows).'件'];
            case 'run_query':
                $sql = (string) ($a['sql'] ?? '');
                $p = Period::uses($sql) ? Period::resolve($a['period'] ?? null, $a['from'] ?? null, $a['to'] ?? null) : null;
                $r = (new ReadOnlyQuery($src()))->run($p ? Period::apply($sql, $p) : $sql, (int) ($a['limit'] ?? 200));
                $r['period'] = $p;
                return [$r, $r['row_count'].'行・'.$r['elapsed_ms'].'ms'];
            case 'list_questions':
                $rows = Question::orderBy('id')->get(['id', 'title', 'status', 'chart', 'on_dashboard', 'created_by', 'last_run_at'])->toArray();
                return [$rows, count($rows).'件'];
            case 'get_question':
                $q = Question::findOrFail((int) ($a['question_id'] ?? 0));
                if (! empty($a['run'])) {
                    $q->runAndStore();
                }
                return [array_merge($q->only(['id', 'title', 'description', 'sql', 'default_period', 'chart', 'status', 'created_by', 'verified_by', 'on_dashboard', 'last_run_at', 'last_result']),
                    ['metrics' => $q->metrics()->map->only(['id', 'name', 'definition'])->values()]), $q->title];
            case 'save_question':
                $s = $src();
                $q = Question::create([
                    'data_source_id' => $s->id, 'title' => (string) ($a['title'] ?? ''), 'sql' => (string) ($a['sql'] ?? ''),
                    'description' => $a['description'] ?? null, 'chart' => in_array($a['chart'] ?? '', array_keys(Question::CHARTS), true) ? $a['chart'] : 'table',
                    'metric_ids' => array_values(array_map('intval', (array) ($a['metric_ids'] ?? []))),
                    'status' => 'pending', 'created_by' => 'AI（'.$client.'）',
                    'default_period' => array_key_exists($a['default_period'] ?? '', Period::PRESETS) && ($a['default_period'] ?? '') !== 'custom' ? $a['default_period'] : 'this_month',
                ]);
                $r = $q->runAndStore();
                return [['question_id' => $q->id, 'status' => '確認待ち', 'row_count' => $r['row_count'],
                    'url' => rtrim(config('app.url'), '/').'/admin/questions/'.$q->id,
                    'note' => '人が中身を確かめて「確認済みにする」を押すまで、ダッシュボードには出ません。'], '作成 #'.$q->id.' '.$q->title];
            case 'add_to_dashboard':
                $q = Question::findOrFail((int) ($a['question_id'] ?? 0));
                $q->forceFill(['on_dashboard' => true, 'dashboard_sort' => (int) ($a['sort'] ?? 100)])->saveQuietly();
                return [['question_id' => $q->id, 'on_dashboard' => true, 'status' => $q->status,
                    'note' => $q->status === 'verified' ? 'ダッシュボードに出ます。' : '確認待ちなので、人が確認済みにするまで出ません。'], '#'.$q->id];
            case 'read_dashboard':
                $rows = Question::where('status', 'verified')->where('on_dashboard', true)->orderBy('dashboard_sort')->get()
                    ->map(fn (Question $q) => ['question_id' => $q->id, 'title' => $q->title, 'chart' => $q->chart, 'result' => $q->freshResult()])->all();
                return [$rows, count($rows).'件'];
        }
        throw new RuntimeException('その道具はありません: '.$name);
    }
}
