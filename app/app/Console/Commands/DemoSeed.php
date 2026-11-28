<?php

namespace App\Console\Commands;

use App\Mcp\Server;
use App\Models\DataSource;
use App\Models\McpLog;
use App\Models\Metric;
use App\Models\Question;
use App\Models\ReportLog;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use PDO;

/**
 * 見本のデータを作る（2026-11-28）。架空の会社「くらげ商事」（工具・消耗品の卸）の受注データを
 * database/demo_business.sqlite に作り、つなぎ先・数字の定義・保存した集計・ダッシュボードを入れる。
 * 買った方が試すときにも、公開デモ（毎時 --fresh で元に戻す）にも使う。
 * 受注は「今日」までの約2年分。日付は動かした日から数えるので、いつ作り直しても今月・先月に数字が入る。
 *   php artisan kbibase:demo-seed          … 見本のデータとつなぎ先などを足す
 *   php artisan kbibase:demo-seed --fresh  … 保存した集計・定義・つなぎ先・記録を消してから入れ直す（デモの初期化）
 */
class DemoSeed extends Command
{
    protected $signature = 'kbibase:demo-seed {--fresh : 集計・定義・つなぎ先・記録を消してから入れ直す}';

    protected $description = '架空の会社「くらげ商事」の見本データと、集計・ダッシュボードの見本を入れる';

    public function handle(): int
    {
        $path = database_path('demo_business.sqlite');
        $n = $this->makeBusiness($path);
        if ($this->option('fresh')) {
            McpLog::query()->delete();
            ReportLog::query()->delete();
            Question::query()->delete();
            Metric::query()->delete();
            DataSource::query()->delete();
        }
        $src = DataSource::create([
            'name' => 'くらげ商事（受注・見本のデータ）', 'driver' => 'sqlite', 'database' => $path,
            'allowed_tables' => ['orders', 'order_items', 'products', 'customers'],
            'denied_columns' => ['customers.tel', 'customers.email'],
            'note' => '架空の会社の受注データです。取引先の電話番号とメールは見せない設定にしています。', 'enabled' => true,
        ]);
        $m = $this->metrics($src);
        $this->questions($src, $m);
        $this->sampleAi($src);
        $this->demoUser();
        $this->line(json_encode(['orders' => $n, 'source_id' => $src->id, 'metrics' => count($m), 'questions' => Question::count()], JSON_UNESCAPED_UNICODE));
        return self::SUCCESS;
    }

    /** 受注データを作る。乱数の種は固定（作り直しても同じ形になる）。 */
    private function makeBusiness(string $path): int
    {
        @unlink($path.'.new');
        $db = new PDO('sqlite:'.$path.'.new');
        $db->exec('PRAGMA journal_mode=OFF; PRAGMA synchronous=OFF');
        $db->exec('CREATE TABLE customers (id INTEGER PRIMARY KEY, name TEXT, industry TEXT, area TEXT, tel TEXT, email TEXT, created_at TEXT)');
        $db->exec('CREATE TABLE products (id INTEGER PRIMARY KEY, code TEXT, name TEXT, category TEXT, price INTEGER, cost INTEGER)');
        $db->exec('CREATE TABLE orders (id INTEGER PRIMARY KEY, customer_id INTEGER, staff TEXT, channel TEXT, status TEXT, cancelled INTEGER, subtotal INTEGER, tax INTEGER, total INTEGER, created_at TEXT, shipped_at TEXT)');
        $db->exec('CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INTEGER, product_id INTEGER, qty INTEGER, price INTEGER, cost INTEGER)');
        mt_srand(20261128);
        $pre = ['青葉', '白浜', '若草', '朝凪', '桜木', '緑丘', '北斗', '南風', '星野', '月見', '春日', '大空', '松風', '虹ヶ丘', '湊'];
        $suf = [['製作所', '製造業'], ['工業', '製造業'], ['建設', '建設業'], ['設備', '設備工事'], ['電機', '製造業'], ['精工', '製造業'], ['工務店', '建設業'], ['運輸', '運輸業'], ['商会', '卸売業']];
        $areas = ['愛知', '愛知', '愛知', '岐阜', '三重', '静岡', '大阪', '東京'];
        $today = now('Asia/Tokyo')->startOfDay();
        $start = $today->copy()->subMonths(23)->startOfMonth();
        $cust = []; $used = [];
        $ins = $db->prepare('INSERT INTO customers VALUES (?,?,?,?,?,?,?)');
        for ($i = 1; $i <= 60; $i++) {
            do {   // 同じ名前の取引先は作らない
                [$s, $ind] = $suf[mt_rand(0, count($suf) - 1)];
                $name = '（架空）'.$pre[mt_rand(0, count($pre) - 1)].$s;
            } while (isset($used[$name]));
            $used[$name] = true;
            $since = $start->copy()->addDays(mt_rand(0, 600));
            $ins->execute([$i, $name, $ind, $areas[mt_rand(0, count($areas) - 1)], '000-0000-'.sprintf('%04d', $i), "c{$i}@example.com", $since->format('Y-m-d H:i:s')]);
            $cust[$i] = ['since' => $since, 'w' => mt_rand(1, 10) ** 2];
        }
        $items = [
            ['工具', ['インパクトドライバー 18V' => 32000, '電動ドリル 14.4V' => 18000, 'ディスクグラインダー 100mm' => 9800, 'モンキーレンチ 250mm' => 2400, 'ドライバーセット 8本組' => 3200, 'トルクレンチ 1/2' => 14500, 'ペンチ 200mm' => 1800, '六角レンチセット' => 2100]],
            ['測定器', ['デジタルノギス 150mm' => 6800, 'レーザー距離計 50m' => 12800, 'マイクロメーター 0-25mm' => 9800, 'コンベックス 5.5m' => 1500, '水平器 450mm' => 3600, '非接触温度計' => 5400]],
            ['安全用品', ['安全帯 フルハーネス' => 24800, 'ヘルメット 通気孔付き' => 3400, '安全靴 26cm' => 6800, '保護メガネ' => 980, '防じんマスク 10枚' => 2600, '耐切創手袋' => 1200]],
            ['消耗品', ['切断砥石 100mm 10枚' => 1900, 'ドリル刃セット 13本' => 3800, 'ビット 2本組' => 680, '養生テープ 50mm' => 320, 'ウエス 5kg' => 2200, 'パーツクリーナー 840ml' => 580, '結束バンド 100本' => 450]],
            ['梱包資材', ['段ボール 100サイズ 20枚' => 2800, 'ストレッチフィルム 500mm' => 1650, 'エアキャップ ロール' => 2900, 'クラフトテープ 50巻' => 6500, 'PPバンド 1巻' => 1800]],
        ];
        $prod = [];
        $ip = $db->prepare('INSERT INTO products VALUES (?,?,?,?,?,?)');
        $id = 0;
        foreach ($items as [$cat, $list]) {
            foreach ($list as $nm => $price) {
                $id++;
                $cost = (int) round($price * (mt_rand(58, 78) / 100));
                $ip->execute([$id, sprintf('KS-%03d', $id), $nm, $cat, $price, $cost]);
                $prod[$id] = [$price, $cost, $price < 3000 ? 3 : 1];
            }
        }
        $staff = ['佐藤', '鈴木', '高橋', '田中'];
        $channels = ['Web', 'Web', 'Web', '電話', 'FAX', 'メール'];
        $io = $db->prepare('INSERT INTO orders VALUES (?,?,?,?,?,?,?,?,?,?,?)');
        $ii = $db->prepare('INSERT INTO order_items VALUES (?,?,?,?,?,?)');
        $oid = 0; $iid = 0;
        $db->beginTransaction();
        for ($d = $start->copy(); $d->lte($today); $d->addDay()) {
            $months = $start->diffInMonths($d);
            $base = 5 + $months * 0.18;                              // ゆるやかに伸びている
            $base *= in_array($d->month, [3, 12], true) ? 1.35 : ($d->month === 8 ? 0.7 : 1.0);  // 年度末・年末に多く、お盆に少ない
            $base *= $d->isWeekend() ? 0.25 : 1.0;
            $base *= mt_rand(60, 140) / 100;                       // 日ごとのばらつき
            $cnt = max(0, (int) round($base + mt_rand(-20, 20) / 10));
            for ($k = 0; $k < $cnt; $k++) {
                $c = $this->pick($cust, $d);
                if (! $c) {
                    continue;
                }
                $at = $d->copy()->setTime(mt_rand(8, 18), mt_rand(0, 59), mt_rand(0, 59));
                if ($at->gt(now('Asia/Tokyo'))) {
                    continue;   // 今日のこれからの時刻の注文は作らない
                }
                $oid++;
                $sub = 0; $lines = mt_rand(1, 4);
                $rows = [];
                for ($l = 0; $l < $lines; $l++) {
                    $p = mt_rand(1, count($prod));
                    [$price, $cost, $mul] = $prod[$p];
                    $qty = mt_rand(1, 3) * $mul * (mt_rand(1, 10) === 1 ? 5 : 1);
                    $sub += $price * $qty;
                    $rows[] = [$p, $qty, $price, $cost];
                }
                $cancel = mt_rand(1, 40) === 1 ? 1 : 0;
                $old = $at->lt($today->copy()->subDays(3));
                $status = $cancel ? 'キャンセル' : ($old ? '出荷済み' : (mt_rand(0, 1) ? '出荷済み' : '注文'));
                $tax = (int) floor($sub * 0.1);
                $ship = $status === '出荷済み' ? $at->copy()->addDays(mt_rand(1, 3))->format('Y-m-d H:i:s') : null;
                $io->execute([$oid, $c, $staff[($c + mt_rand(0, 3)) % 4 === 0 ? mt_rand(0, 3) : $c % 4], $channels[mt_rand(0, count($channels) - 1)], $status, $cancel, $sub, $tax, $sub + $tax, $at->format('Y-m-d H:i:s'), $ship]);
                foreach ($rows as [$p, $qty, $price, $cost]) {
                    $ii->execute([++$iid, $oid, $p, $qty, $price, $cost]);
                }
            }
        }
        $db->commit();
        $db = null;
        rename($path.'.new', $path);
        return $oid;
    }

    /** その日に取引のある取引先から、取引の多さで重みを付けて1社選ぶ。 */
    private function pick(array $cust, $d): ?int
    {
        $sum = 0; $cand = [];
        foreach ($cust as $id => $c) {
            if ($c['since']->lte($d)) {
                $cand[$id] = $c['w']; $sum += $c['w'];
            }
        }
        if (! $sum) {
            return null;
        }
        $r = mt_rand(1, $sum);
        foreach ($cand as $id => $w) {
            if (($r -= $w) <= 0) {
                return $id;
            }
        }
        return array_key_last($cand);
    }

    private function metrics(DataSource $src): array
    {
        $list = [
            '受注件数' => ['件', 'キャンセル（orders.cancelled = 1）を除いた注文の数。注文が入った日（orders.created_at）で数える。', "SELECT COUNT(*) AS 受注件数 FROM orders WHERE cancelled = 0"],
            '受注金額（税込）' => ['円', '受注件数と同じ注文の合計金額（orders.total）。消費税を含む。注文が入った日で数える。', "SELECT SUM(total) AS 受注金額 FROM orders WHERE cancelled = 0"],
            '売上（税別）' => ['円', '出荷済み（orders.status = \'出荷済み\'）の注文の税別の金額（orders.subtotal）。出荷した日（orders.shipped_at）で数える。', "SELECT SUM(subtotal) AS 売上 FROM orders WHERE status = '出荷済み'"],
            '粗利' => ['円', '受注した明細の（売価 − 原価）× 数量の合計（order_items）。キャンセルを除く。注文が入った日で数える。', "SELECT SUM((i.price - i.cost) * i.qty) AS 粗利 FROM order_items i JOIN orders o ON o.id = i.order_id WHERE o.cancelled = 0"],
            '客単価' => ['円', '受注金額（税込）÷ 受注件数。', "SELECT ROUND(AVG(total)) AS 客単価 FROM orders WHERE cancelled = 0"],
            '取引のある取引先の数' => ['社', 'その期間に1件以上の受注（キャンセルを除く）があった取引先の数。', "SELECT COUNT(DISTINCT customer_id) AS 取引先数 FROM orders WHERE cancelled = 0"],
        ];
        $out = [];
        foreach ($list as $name => [$unit, $def, $sql]) {
            $out[$name] = Metric::create(['data_source_id' => $src->id, 'name' => $name, 'unit' => $unit, 'definition' => $def,
                'date_column' => str_contains($def, 'shipped_at') ? 'orders.shipped_at' : 'orders.created_at', 'sql' => $sql, 'updated_by' => '見本'])->id;
        }
        return $out;
    }

    private function questions(DataSource $src, array $m): void
    {
        $w = 'created_at >= {{from}} AND created_at < {{to}}';
        $list = [
            ['受注金額（税込）', 'number', "SELECT SUM(total) AS 受注金額 FROM orders WHERE cancelled = 0 AND $w", ['受注金額（税込）'], '選んだ期間の受注金額の合計。'],
            ['受注件数', 'number', "SELECT COUNT(*) AS 受注件数 FROM orders WHERE cancelled = 0 AND $w", ['受注件数'], '選んだ期間の受注の数。'],
            ['粗利', 'number', "SELECT SUM((i.price - i.cost) * i.qty) AS 粗利 FROM order_items i JOIN orders o ON o.id = i.order_id WHERE o.cancelled = 0 AND o.created_at >= {{from}} AND o.created_at < {{to}}", ['粗利'], '選んだ期間の粗利の合計。'],
            ['取引のある取引先の数', 'number', "SELECT COUNT(DISTINCT customer_id) AS 取引先数 FROM orders WHERE cancelled = 0 AND $w", ['取引のある取引先の数'], '選んだ期間に注文をくれた取引先の数。'],
            ['日別の受注件数と受注金額', 'line', "SELECT substr(created_at, 1, 10) AS 日, COUNT(*) AS 受注件数, SUM(total) AS 受注金額 FROM orders WHERE cancelled = 0 AND $w GROUP BY 日 ORDER BY 日", ['受注件数', '受注金額（税込）'], '選んだ期間の受注の動きを日ごとに見る。'],
            ['担当者別の受注金額', 'bar', "SELECT staff AS 担当者, SUM(total) AS 受注金額, COUNT(*) AS 受注件数 FROM orders WHERE cancelled = 0 AND $w GROUP BY staff ORDER BY 受注金額 DESC", ['受注金額（税込）', '受注件数'], '担当者ごとの受注。'],
            ['月別の受注金額（直近12か月）', 'bar', "SELECT substr(created_at, 1, 7) AS 月, SUM(total) AS 受注金額 FROM orders WHERE cancelled = 0 AND created_at >= date('now', '+9 hours', 'start of month', '-11 months') GROUP BY 月 ORDER BY 月", ['受注金額（税込）'], '期間の絞り込みに関係なく、直近12か月を月ごとに見る。'],
            ['商品分類別の受注と粗利', 'table', "SELECT p.category AS 分類, SUM(i.price * i.qty) AS 受注金額_税別, SUM((i.price - i.cost) * i.qty) AS 粗利, ROUND(100.0 * SUM((i.price - i.cost) * i.qty) / SUM(i.price * i.qty), 1) AS 粗利率 FROM order_items i JOIN orders o ON o.id = i.order_id JOIN products p ON p.id = i.product_id WHERE o.cancelled = 0 AND o.created_at >= {{from}} AND o.created_at < {{to}} GROUP BY p.category ORDER BY 粗利 DESC", ['粗利'], '商品の分類ごとに、どれだけ売れて、どれだけ利益が出たか。'],
            ['取引先別の受注（上位10社）', 'table', "SELECT c.name AS 取引先, c.area AS 地域, COUNT(*) AS 受注件数, SUM(o.total) AS 受注金額 FROM orders o JOIN customers c ON c.id = o.customer_id WHERE o.cancelled = 0 AND o.created_at >= {{from}} AND o.created_at < {{to}} GROUP BY c.id ORDER BY 受注金額 DESC LIMIT 10", ['受注金額（税込）'], '選んだ期間に多く注文をくれた取引先。'],
        ];
        foreach ($list as $i => [$title, $chart, $sql, $mets, $desc]) {
            $q = Question::create(['data_source_id' => $src->id, 'title' => $title, 'description' => $desc, 'sql' => $sql, 'chart' => $chart,
                'metric_ids' => array_values(array_map(fn ($n) => $m[$n], $mets)), 'status' => 'pending', 'created_by' => '見本（AIが下書き）',
                'default_period' => 'this_month', 'on_dashboard' => true, 'dashboard_sort' => ($i + 1) * 10,
                'schedule' => $i === 0 ? 'monthly' : 'none', 'schedule_day' => 1, 'schedule_hour' => 8, 'recipients' => $i === 0 ? 'keiri@example.com' : null]);
            $q->runAndStore();
            $q->forceFill(['status' => 'verified', 'verified_by' => '見本（人が確認）', 'verified_at' => now()])->saveQuietly();
        }
    }

    /** AI が MCP でつないだときの流れを、本物の処理（App\Mcp\Server）で1回たどる。記録も本物。 */
    private function sampleAi(DataSource $src): void
    {
        $client = 'Claude（見本）';
        $call = fn (int $id, string $tool, array $args) => Server::handle(['jsonrpc' => '2.0', 'id' => $id, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $args]], $client);
        $call(1, 'list_metrics', ['source_id' => $src->id]);
        $call(2, 'describe_source', ['source_id' => $src->id]);
        $sql = "SELECT channel AS 受付, COUNT(*) AS 受注件数, SUM(total) AS 受注金額 FROM orders WHERE cancelled = 0 AND created_at >= {{from}} AND created_at < {{to}} GROUP BY channel ORDER BY 受注金額 DESC";
        $call(3, 'run_query', ['source_id' => $src->id, 'sql' => $sql, 'period' => 'last_month']);
        $mid = Metric::where('name', '受注金額（税込）')->value('id');
        $call(4, 'save_question', ['source_id' => $src->id, 'title' => '受付の方法別の受注（Web・電話・FAX・メール）', 'sql' => $sql, 'chart' => 'bar',
            'description' => 'FAX や電話の注文がどれだけ残っているかを見る。', 'metric_ids' => [$mid], 'default_period' => 'last_month']);
    }

    private function demoUser(): void
    {
        $pw = (string) config('kbibase.demo_password');
        if (! config('kbibase.demo') || $pw === '') {
            return;
        }
        User::updateOrCreate(['email' => config('kbibase.demo_email')], ['name' => 'デモ', 'password' => Hash::make($pw)]);
    }
}
