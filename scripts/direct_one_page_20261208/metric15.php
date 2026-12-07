<?php
// 「来た人」の定義に、exdirect.net の「直接で1ページだけ」を除く決まり（2026-12-08）を書き足す。何度流しても1回だけ足す。
require __DIR__.'/kbibase_app/vendor/autoload.php';
$app = require __DIR__.'/kbibase_app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$m = App\Models\Metric::where('name', '来た人')->whereHas('dataSource', fn($q) => $q->where('name', 'like', '来た人と経路%'))->first() ?? App\Models\Metric::find(15);
$a = '後ろの2つはカート・注文の画面まで進んだ人には当てない（除いた数は excluded_daily）。';
$add = 'exdirect.net は、経路が直接（参照元なし）で1ページだけの人も除く（2026-12-08 から。見分けられない巡回が混じるため。ブックマークでトップだけ見て帰った人も一緒に除く）。';
if ($m->name !== '来た人') { exit("違う定義: {$m->name}\n"); }
if (mb_strpos($m->definition, $add) === false && mb_strpos($m->definition, $a) !== false) { $m->definition = str_replace($a, $a.$add, $m->definition); $m->save(); echo "足した\n"; }
echo $m->id, ' ', mb_substr($m->definition, -230), "\n";
