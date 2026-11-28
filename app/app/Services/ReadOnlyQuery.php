<?php

namespace App\Services;

use App\Models\DataSource;
use PDO;
use RuntimeException;

/**
 * データのつなぎ先を「読むだけ」で集計する（2026-11-28）。
 *
 * 守り方:
 *  1. 元の SQLite は読むだけで開く（PDO::SQLITE_OPEN_READONLY）。書き込みはデータベースの側で拒まれる
 *  2. 見てよい表は、見せない列（個人情報など）を外した一時ビュー（TEMP VIEW）を同じ名前で作り、元の表を隠す
 *     見てはいけない表は、中身の無い一時ビューで隠す。SQL は名前だけで書けば、必ずこのビューを通る
 *  3. 実行できる SQL は SELECT か WITH で始まる1文だけ。書き換え・設定・別のデータベースの付け足し・
 *     main. や temp. を付けて元の表を直接読む書き方は拒む
 *  4. 件数（既定 1,000 行・最大 10,000 行）と時間（既定 30 秒）に上限を付ける
 */
class ReadOnlyQuery
{
    private const DENY = '/\b(insert|update|delete|replace|drop|alter|create|attach|detach|pragma|vacuum|reindex|analyze|load_extension|sqlite_\w+)\b|\b(main|temp)\s*\./i';

    public function __construct(private DataSource $source) {}

    /** 読むだけの接続。見てよい表・列だけの一時ビューを作ってから返す。 */
    private function connect(): PDO
    {
        if ($this->source->driver !== 'sqlite') {
            throw new RuntimeException('いまは SQLite だけに対応しています');
        }
        if (! is_file($this->source->database)) {
            throw new RuntimeException('データベースのファイルが見つかりません');
        }
        // PHP 8.5 から定数の場所が Pdo\Sqlite に移った。heteml（8.3）と手元（8.5）の両方で動くように選ぶ
        $flagKey = class_exists(\Pdo\Sqlite::class) ? \Pdo\Sqlite::ATTR_OPEN_FLAGS : PDO::SQLITE_ATTR_OPEN_FLAGS;
        $readonly = class_exists(\Pdo\Sqlite::class) ? \Pdo\Sqlite::OPEN_READONLY : PDO::SQLITE_OPEN_READONLY;
        $pdo = new PDO('sqlite:'.$this->source->database, null, null, [
            $flagKey => $readonly,
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT => 5,
        ]);
        $allowed = array_map('strtolower', (array) $this->source->allowed_tables);
        $denied = array_map('strtolower', (array) $this->source->denied_columns);
        $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type IN ('table','view') AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($tables as $t) {
            $q = '"'.str_replace('"', '""', $t).'"';
            if (in_array(strtolower($t), $allowed, true)) {
                $cols = [];
                foreach ($pdo->query("PRAGMA main.table_info($q)") as $c) {
                    $name = $c['name'];
                    if (in_array(strtolower($name), $denied, true) || in_array(strtolower("$t.$name"), $denied, true)) {
                        continue;
                    }
                    $cols[] = '"'.str_replace('"', '""', $name).'"';
                }
                $pdo->exec("CREATE TEMP VIEW $q AS SELECT ".($cols ? implode(', ', $cols) : 'NULL AS hidden')." FROM main.$q");
            } else {
                $pdo->exec("CREATE TEMP VIEW $q AS SELECT NULL AS hidden WHERE 0");
            }
        }
        return $pdo;
    }

    /** 見てよい表と、見える列の一覧。AI と画面に出す。 */
    public function schema(): array
    {
        $pdo = $this->connect();
        $out = [];
        foreach ((array) $this->source->allowed_tables as $t) {
            $q = '"'.str_replace('"', '""', $t).'"';
            $cols = [];
            foreach ($pdo->query("PRAGMA temp.table_info($q)") as $c) {
                $cols[] = ['name' => $c['name'], 'type' => $c['type']];
            }
            $out[] = ['table' => $t, 'columns' => $cols];
        }
        return $out;
    }

    /** SQL が「読むだけの1文」かを確かめる。だめなら理由を投げる。 */
    public static function validate(string $sql): string
    {
        $s = trim(preg_replace(['~/\*.*?\*/~s', '~--[^\n]*~'], ' ', $sql));
        $s = rtrim($s, "; \t\n\r");
        if ($s === '') {
            throw new RuntimeException('SQL が空です');
        }
        if (str_contains($s, ';')) {
            throw new RuntimeException('実行できるのは1文だけです');
        }
        if (! preg_match('/^(select|with)\b/i', $s)) {
            throw new RuntimeException('実行できるのは SELECT か WITH で始まる、データを読む SQL だけです');
        }
        if (preg_match(self::DENY, $s, $m)) {
            throw new RuntimeException('この SQL には使えない書き方が入っています: '.$m[0]);
        }
        return $s;
    }

    /** 読むだけで実行する。列・行・件数・かかった時間・実際に実行した SQL を返す。 */
    public function run(string $sql, int $limit = 1000, int $seconds = 30): array
    {
        $s = self::validate($sql);
        $limit = max(1, min($limit, 10000));
        @set_time_limit($seconds + 5);
        $pdo = $this->connect();
        $exec = "SELECT * FROM ($s) LIMIT ".($limit + 1);
        $t0 = microtime(true);
        $rows = $pdo->query($exec)->fetchAll();
        $ms = (int) round((microtime(true) - $t0) * 1000);
        $truncated = count($rows) > $limit;
        if ($truncated) {
            array_pop($rows);
        }
        return [
            'columns' => $rows ? array_keys($rows[0]) : [],
            'rows' => $rows,
            'row_count' => count($rows),
            'truncated' => $truncated,
            'elapsed_ms' => $ms,
            'sql' => $s,
        ];
    }
}
