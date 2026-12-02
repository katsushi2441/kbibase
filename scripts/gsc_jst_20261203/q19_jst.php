<?php
// Q19「Search Console の日別のクリック」を日本時間の日付にする（2026-12-03 ユーザー「時刻直して」。12/2 に提案して Q15 だけ直し、Q19 は太平洋時間のままだった）。
// gsc_daily_jst（1時間ごとの数字を日本時間で足したもの・2026-11-22 から・0〜23時がそろった日だけ）を使う。前の SQL は q19_before.json に控える。
require getenv('HOME').'/kbibase_app/vendor/autoload.php'; $app = require getenv('HOME').'/kbibase_app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$q = App\Models\Question::findOrFail(19);
if (strpos($q->sql, "gsc_daily_jst") === false) file_put_contents(getenv('HOME').'/kbibase_data/q19_before_20261203.json', json_encode($q->only(['title','description','sql']), JSON_UNESCAPED_UNICODE));
if (strpos($q->sql, "gsc_daily_jst") === false) $q->fill([
  'title' => 'Search Console の日別のクリック（日本時間の日付）',
  'description' => 'Google のふつうの検索と画像検索からのクリックを、日本時間の0時〜24時で区切った日ごとに（1時間ごとの数字を日本時間で足したもの）。'
    .'来た人・受注・広告と同じ日付で比べられる。Google が1時間ごとの数字を出すのは直近10日ほどなので 2026-11-22 から。0〜23時がそろっていない日（今日・昨日）は出さない。'
    .'ショッピングタブの無料の掲載と広告は入らない。直近2〜3日は確定前の速報値で、あとから増える。',
  'sql' => "SELECT date AS 日付,\n  SUM(CASE WHEN site = 'exdirect.net' AND search_type = '検索' THEN clicks ELSE 0 END) AS exdirect検索,\n"
    ."  SUM(CASE WHEN site = 'exdirect.net' AND search_type = '画像検索' THEN clicks ELSE 0 END) AS exdirect画像検索,\n"
    ."  SUM(CASE WHEN site = 'kappstore' THEN clicks ELSE 0 END) AS kappstore検索と画像\n"
    ."FROM gsc_daily_jst WHERE complete = 1 AND date >= date({{from}}) AND date < date({{to}})\nGROUP BY date ORDER BY date",
])->save();
$r = $q->fresh()->runAndStore();
echo $q->fresh()->title, ' rows=', count($r['rows'] ?? []), ' err=', $r['error'] ?? '-', "\n";
foreach (array_slice($r['rows'] ?? [], 0, 12) as $row) echo json_encode($row, JSON_UNESCAPED_UNICODE), "\n";
