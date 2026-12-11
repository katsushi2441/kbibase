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
        $this->ads();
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

    /**
     * 架空の広告のデータ（2026-12-11）。くらげ商事の通販の Google 広告・ショッピングの数字を、直近90日ぶん
     * database/demo_ads.sqlite に作り、つなぎ先・数字の定義・保存した集計を足す。数字はすべて作りもの。
     */
    private function ads(): void
    {
        $path = database_path('demo_ads.sqlite');
        @unlink($path.'.new');
        $db = new PDO('sqlite:'.$path.'.new');
        $db->exec('PRAGMA journal_mode=OFF; PRAGMA synchronous=OFF');
        $db->exec('CREATE TABLE ads_campaign_daily (date TEXT, campaign TEXT, channel TEXT, impressions INTEGER, clicks INTEGER, cost_yen INTEGER, conversions REAL, conv_value_yen INTEGER)');
        $db->exec('CREATE TABLE ads_search_terms_daily (date TEXT, campaign TEXT, search_term TEXT, impressions INTEGER, clicks INTEGER, cost_yen INTEGER, conversions REAL)');
        $db->exec('CREATE TABLE shopping_products_daily (date TEXT, kind TEXT, product TEXT, impressions INTEGER, clicks INTEGER, cost_yen INTEGER, conversions REAL, conv_value_yen INTEGER)');
        mt_srand(20261211);
        $today = now('Asia/Tokyo')->startOfDay();
        // [キャンペーン, 種類, 1日の表示, クリック率%, 1クリックの単価, 注文率%, 1件の売上（税込）]
        $camps = [
            ['ショッピング（全商品）', 'ショッピング', 2400, 1.1, 28, 2.2, 14000],
            ['検索（工具・測定器）', '検索', 900, 4.0, 55, 2.8, 19000],
            ['検索（安全用品）', '検索', 600, 3.5, 48, 3.2, 16000],
            ['検索（梱包資材）', '検索', 350, 2.6, 40, 0.6, 9000],
        ];
        // [検索語句, キャンペーン, 重み, 注文の出やすさ]
        $terms = [
            ['インパクトドライバー 18v 法人', '検索（工具・測定器）', 9, 1.2], ['デジタルノギス 150mm', '検索（工具・測定器）', 7, 1.0],
            ['レーザー距離計 50m おすすめ', '検索（工具・測定器）', 6, 0.5], ['トルクレンチ 1/2 プリセット', '検索（工具・測定器）', 4, 1.4],
            ['工具 通販 法人 請求書払い', '検索（工具・測定器）', 5, 0.0], ['フルハーネス 安全帯 新規格', '検索（安全用品）', 8, 1.5],
            ['ヘルメット 通気孔 まとめ買い', '検索（安全用品）', 5, 1.0], ['安全靴 26cm 樹脂先芯', '検索（安全用品）', 5, 0.7],
            ['防じんマスク ds2 箱', '検索（安全用品）', 4, 1.1], ['ストレッチフィルム 500mm 安い', '検索（梱包資材）', 6, 0.2],
            ['段ボール 100サイズ 無地', '検索（梱包資材）', 5, 0.0], ['エアキャップ ロール 業務用', '検索（梱包資材）', 3, 0.3],
        ];
        $prods = ['インパクトドライバー 18V' => [8, 1.0], '安全帯 フルハーネス' => [7, 1.3], 'デジタルノギス 150mm' => [6, 1.0], 'レーザー距離計 50m' => [6, 0.4],
            'ヘルメット 通気孔付き' => [5, 0.9], '安全靴 26cm' => [5, 0.8], 'トルクレンチ 1/2' => [4, 1.2], 'ストレッチフィルム 500mm' => [5, 0.1],
            '電動ドリル 14.4V' => [4, 0.9], '非接触温度計' => [3, 0.0]];
        $ic = $db->prepare('INSERT INTO ads_campaign_daily VALUES (?,?,?,?,?,?,?,?)');
        $it = $db->prepare('INSERT INTO ads_search_terms_daily VALUES (?,?,?,?,?,?,?)');
        $ip = $db->prepare('INSERT INTO shopping_products_daily VALUES (?,?,?,?,?,?,?,?)');
        $db->beginTransaction();
        for ($d = $today->copy()->subDays(89); $d->lte($today); $d->addDay()) {
            $day = $d->format('Y-m-d');
            $wk = $d->isWeekend() ? 0.45 : 1.0;
            $part = $d->eq($today) ? 0.5 : 1.0;   // 今日は途中までの数字
            foreach ($camps as [$name, $ch, $imp, $ctr, $cpc, $cvr, $val]) {
                $im = (int) round($imp * $wk * $part * mt_rand(75, 125) / 100);
                $cl = (int) round($im * $ctr / 100 * mt_rand(80, 120) / 100);
                $cost = (int) round($cl * $cpc * mt_rand(85, 115) / 100);
                $cv = 0; for ($k = 0; $k < $cl; $k++) { $cv += mt_rand(1, 1000) <= $cvr * 10 ? 1 : 0; }
                $ic->execute([$day, $name, $ch, $im, $cl, $cost, $cv, (int) round($cv * $val * mt_rand(70, 130) / 100)]);
                if ($ch === '検索') {
                    $mine = array_values(array_filter($terms, fn ($t) => $t[1] === $name));
                    $sum = array_sum(array_column($mine, 2));
                    foreach ($mine as [$term, , $w, $ease]) {
                        $tc = (int) round($cl * $w / $sum * mt_rand(70, 130) / 100);
                        $tcv = 0; for ($k = 0; $k < $tc; $k++) { $tcv += mt_rand(1, 1000) <= $cvr * 10 * $ease ? 1 : 0; }
                        $it->execute([$day, $name, $term, (int) round($tc * 100 / $ctr), $tc, (int) round($tc * $cpc * mt_rand(85, 115) / 100), $tcv]);
                    }
                }
            }
            $sum = array_sum(array_column($prods, 0));
            foreach ($prods as $pn => [$w, $ease]) {
                foreach (['広告' => [2400, 1.1, 28], '無料リスティング' => [3000, 0.5, 0]] as $kind => [$imp, $ctr, $cpc]) {
                    $im = (int) round($imp * $w / $sum * $wk * $part * mt_rand(70, 130) / 100);
                    $cl = (int) round($im * $ctr / 100 * mt_rand(70, 130) / 100);
                    $cv = 0; for ($k = 0; $k < $cl; $k++) { $cv += mt_rand(1, 1000) <= 22 * $ease ? 1 : 0; }
                    $ip->execute([$day, $kind, $pn, $im, $cl, (int) round($cl * $cpc * mt_rand(85, 115) / 100), $cv, $cv * 14000]);
                }
            }
        }
        $db->commit();
        $db = null;
        rename($path.'.new', $path);

        $src = DataSource::create([
            'name' => 'くらげ商事（広告・見本のデータ）', 'driver' => 'sqlite', 'database' => $path,
            'allowed_tables' => ['ads_campaign_daily', 'ads_search_terms_daily', 'shopping_products_daily'],
            'denied_columns' => [],
            'note' => "架空の会社の通販の広告の数字です（すべて作りもの）。日付（date）は日本時間の YYYY-MM-DD。期間は date >= date({{from}}) AND date < date({{to}}) で区切る。cost_yen（広告費）は税抜、conv_value_yen（広告から来た注文の売上）は税込。比べるときは広告費を税込（cost_yen * 1.1）にそろえる。shopping_products_daily の kind は「広告」（ショッピング広告）と「無料リスティング」（広告費のかからない掲載）。今日の分は途中までの数字。",
            'enabled' => true,
        ]);
        $mets = [
            '広告費（税込）' => ['円', 'Google 広告の費用（cost_yen・税抜）に消費税を足したもの（cost_yen * 1.1）。受注金額（税込）と比べるときはこちら。日付（date）で数える。', 'SELECT ROUND(SUM(cost_yen) * 1.1) AS 広告費_税込 FROM ads_campaign_daily'],
            '広告からの売上（税込）' => ['円', '広告をクリックした人の注文の金額（conv_value_yen・税込）。成果はクリックした日に計上され、後から増える。', 'SELECT SUM(conv_value_yen) AS 広告からの売上 FROM ads_campaign_daily'],
            '広告の費用対効果' => ['%', '広告からの売上（税込）÷ 広告費（税込）× 100。税込どうしで割る。', 'SELECT ROUND(100.0 * SUM(conv_value_yen) / (SUM(cost_yen) * 1.1), 0) AS 費用対効果 FROM ads_campaign_daily'],
        ];
        $mid = [];
        foreach ($mets as $name => [$unit, $def, $sql]) {
            $mid[$name] = Metric::create(['data_source_id' => $src->id, 'name' => $name, 'unit' => $unit, 'definition' => $def, 'date_column' => 'date', 'sql' => $sql, 'updated_by' => '見本'])->id;
        }
        $w = 'date >= date({{from}}) AND date < date({{to}})';
        $list = [
            ['広告費（税込）', 'number', "SELECT ROUND(SUM(cost_yen) * 1.1) AS 広告費_税込 FROM ads_campaign_daily WHERE $w", ['広告費（税込）'], '選んだ期間の Google 広告の費用（税込）。'],
            ['広告からの売上（税込）', 'number', "SELECT SUM(conv_value_yen) AS 広告からの売上_税込 FROM ads_campaign_daily WHERE $w", ['広告からの売上（税込）'], '広告をクリックした人の注文の金額。'],
            ['日別の広告費（税込）と広告からの売上（税込）', 'line', "SELECT date AS 日, ROUND(SUM(cost_yen) * 1.1) AS 広告費_税込, SUM(conv_value_yen) AS 広告からの売上_税込 FROM ads_campaign_daily WHERE $w GROUP BY date ORDER BY date", ['広告費（税込）', '広告からの売上（税込）'], '広告費と、そこから生まれた売上を、税込にそろえて日ごとに並べる。'],
            ['キャンペーン別の広告の成果', 'table', "SELECT campaign AS キャンペーン, SUM(clicks) AS クリック, ROUND(SUM(cost_yen) * 1.1) AS 広告費_税込, SUM(conversions) AS 注文, SUM(conv_value_yen) AS 売上_税込, ROUND(100.0 * SUM(conv_value_yen) / (SUM(cost_yen) * 1.1), 0) AS 費用対効果_pct FROM ads_campaign_daily WHERE $w GROUP BY campaign ORDER BY 広告費_税込 DESC", ['広告費（税込）', '広告からの売上（税込）', '広告の費用対効果'], 'どのキャンペーンにお金を使い、どれだけ売れたか。'],
            ['広告費を使っているのに注文の無い検索語句', 'table', "SELECT search_term AS 検索語句, campaign AS キャンペーン, SUM(clicks) AS クリック, ROUND(SUM(cost_yen) * 1.1) AS 広告費_税込, SUM(conversions) AS 注文 FROM ads_search_terms_daily WHERE $w GROUP BY search_term HAVING SUM(conversions) = 0 AND SUM(clicks) >= 5 ORDER BY 広告費_税込 DESC LIMIT 10", ['広告費（税込）'], '除外するキーワードの候補。'],
            ['クリックの多い商品（ショッピング広告・無料リスティング）', 'table', "SELECT product AS 商品, SUM(CASE WHEN kind = '広告' THEN clicks ELSE 0 END) AS 広告のクリック, SUM(CASE WHEN kind = '無料リスティング' THEN clicks ELSE 0 END) AS 無料リスティングのクリック, ROUND(SUM(cost_yen) * 1.1) AS 広告費_税込, SUM(conversions) AS 注文 FROM shopping_products_daily WHERE $w GROUP BY product ORDER BY 広告のクリック + 無料リスティングのクリック DESC", ['広告費（税込）'], 'クリックは多いのに注文が無い商品を見つける。'],
        ];
        foreach ($list as $i => [$title, $chart, $sql, $ms, $desc]) {
            $q = Question::create(['data_source_id' => $src->id, 'title' => $title, 'description' => $desc, 'sql' => $sql, 'chart' => $chart,
                'metric_ids' => array_values(array_map(fn ($n) => $mid[$n], $ms)), 'status' => 'pending', 'created_by' => '見本（AIが下書き）',
                'default_period' => 'last_30', 'on_dashboard' => true, 'dashboard_sort' => 200 + ($i + 1) * 10,
                'schedule' => 'none', 'schedule_day' => 1, 'schedule_hour' => 8, 'recipients' => null]);
            $q->runAndStore();
            $q->forceFill(['status' => 'verified', 'verified_by' => '見本（人が確認）', 'verified_at' => now()])->saveQuietly();
        }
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
