<?php
// つなぎ先 2「X-Direct（広告・Googleショッピング）」で Bing ショッピング（Microsoft Merchant Center）の表を読めるようにする
// （2026-12-02 ユーザー「落ちた194点なおして、kbibaseに分析データ反映して」）。collectors/bing_merchant.py が同じ xdirect_ads.sqlite に入れる。ホームに置いて php で動かす。
require getenv('HOME').'/kbibase_app/vendor/autoload.php';
$app = require getenv('HOME').'/kbibase_app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$s = App\Models\DataSource::findOrFail(2);
$t = $s->allowed_tables;
foreach (['bing_status_daily', 'bing_issues_daily', 'bing_policy_daily', 'bing_performance'] as $x) { if (!in_array($x, $t, true)) $t[] = $x; }
$add = 'Bing ショッピング（Microsoft Merchant Center・店 X-Direct 50178956・2026-11-30 から無料掲載だけ。有料の広告は出していない）: '
     . 'bing_status_daily は日ごとの商品の状態（active＝掲載中・pending＝審査待ち・expiring・rejected＝不承認。その日の最後の値。date は日本時間）。'
     . 'bing_issues_daily・bing_policy_daily は取り込んだ日の写しで、商品の問題の種類ごと・不承認の理由（ポリシー）ごとの点数。最新の日を見る。'
     . 'bing_performance は無料掲載（listings）と広告（ads）のクリック・表示の、画面の既定の期間（直近30日）の合計を取り込んだ日ごとに写したもの（日別ではない）。'
     . 'Bing から来た人は つなぎ先 3 の visitors_daily の channel = \'Bing 検索\'（ショッピングと検索は分けられない）。';
$note = (string)$s->note; if (strpos($note, 'bing_status_daily') === false) $note .= $add;
$s->fill(['allowed_tables' => $t, 'note' => $note])->save();
echo json_encode(App\Models\DataSource::find(2)->allowed_tables), "\n";
