@php
    $url = 'https://proto.exbridge.jp/kbibase/';
    $title = 'BIツールをAIで｜Kurage BI Base デモ（MCP対応・PHPで動くダッシュボード）';
    $desc = 'AIが数字の定義集を読んで集計し、人が確かめた集計だけをダッシュボードと定期のメールで共有するBI。Claude・ChatGPT・CopilotなどのAIとMCPでつながり、PHPとSQLiteのレンタルサーバーで動きます。架空の会社のデータで実物を触れるデモです。';
    $share = "【Kurage BI Base】AIが集計して、人が確かめた数字だけをダッシュボードと定期のメールで共有するBIです。MCPでAIとつながり、PHPのレンタルサーバーで動きます。\n".$url;
    $store = config('kbibase.store_url', 'https://kappstore.exbridge.jp/');
@endphp
<!doctype html>
<html lang="ja">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }}</title>
<meta name="robots" content="index,follow,max-image-preview:large">
<meta name="description" content="{{ $desc }}">
<link rel="canonical" href="{{ $url }}">
<meta property="og:type" content="website">
<meta property="og:site_name" content="Kurage BI Base">
<meta property="og:title" content="{{ $title }}">
<meta property="og:description" content="{{ $desc }}">
<meta property="og:url" content="{{ $url }}">
<meta property="og:image" content="{{ $url }}demo-img/og.png">
<meta property="og:locale" content="ja_JP">
<meta name="twitter:card" content="summary_large_image">
<link rel="icon" href="https://exbridge.jp/images/logo-mark-128.png">
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'SoftwareApplication', 'name' => 'Kurage BI Base', 'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'PHP が動くサーバー', 'description' => $desc, 'url' => $url, 'image' => $url.'demo-img/og.png', 'inLanguage' => 'ja', 'publisher' => ['@type' => 'Organization', 'name' => '株式会社エクスブリッジ', 'url' => 'https://exbridge.jp/']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
<script>(function(){var s=document.createElement("script");s.src="https://kurage.exbridge.jp/simpletrack.php?url="+encodeURIComponent(location.href)+"&ref="+encodeURIComponent(document.referrer);s.async=true;document.head.appendChild(s)})();</script>
<style>
:root{--ink:#1f2937;--sub:#4b5563;--line:#e5e7eb;--acc:#d97706;--teal:#0f766e;--bg:#fafaf9}
*{box-sizing:border-box}
body{margin:0;background:var(--bg);color:var(--ink);font-family:-apple-system,"Segoe UI","Hiragino Sans","Noto Sans JP",Meiryo,sans-serif;line-height:1.8}
a{color:var(--teal)}
header.top{background:#fff;border-bottom:1px solid var(--line)}
.wrap{max-width:1040px;margin:0 auto;padding:0 16px}
header.top .wrap{display:flex;align-items:center;gap:10px;height:58px}
header.top img{width:32px;height:32px}
header.top a.brand{font-weight:700;color:var(--ink);text-decoration:none;font-size:17px}
header.top .by{margin-left:auto;font-size:12.5px;color:var(--sub)}
.hero{background:#fff;border-bottom:1px solid var(--line)}
.hero .wrap{display:grid;grid-template-columns:1fr 200px;gap:24px;align-items:center;padding:34px 16px 30px}
.hero h1{font-size:clamp(23px,4vw,34px);line-height:1.35;margin:0 0 12px}
.hero p{margin:0;color:var(--sub);font-size:15.5px}
.hero img.mascot{width:100%;max-width:200px;height:auto;object-fit:contain}
.share{display:flex;flex-wrap:wrap;gap:8px;padding:12px 0}
.share a,.share button{font:inherit;font-size:13px;border:1px solid var(--line);background:#fff;border-radius:999px;padding:5px 14px;color:var(--ink);text-decoration:none;cursor:pointer}
.login{background:#fff;border:2px solid var(--acc);border-radius:12px;padding:18px 20px;margin:8px 0 26px;display:grid;grid-template-columns:1fr auto;gap:16px;align-items:center}
.login h2{margin:0 0 4px;font-size:18px}
.login dl{display:grid;grid-template-columns:auto 1fr;gap:2px 12px;margin:6px 0 0;font-size:14.5px}
.login dt{color:var(--sub)} .login dd{margin:0;font-family:ui-monospace,Menlo,monospace;word-break:break-all}
.btn{display:inline-block;background:var(--acc);color:#fff;font-weight:700;border-radius:8px;padding:12px 22px;text-decoration:none;white-space:nowrap}
section.s{margin:0 0 34px}
section.s h2{font-size:21px;margin:0 0 12px;padding-left:10px;border-left:5px solid var(--acc);line-height:1.4}
.shot{background:#fff;border:1px solid var(--line);border-radius:10px;padding:8px;margin:12px 0}
.shot img{width:100%;height:auto;display:block;border-radius:6px}
.shot figcaption{font-size:13px;color:var(--sub);padding:6px 4px 0}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(300px,100%),1fr));gap:14px}
.card{background:#fff;border:1px solid var(--line);border-radius:10px;padding:14px 16px}
.card h3{margin:0 0 6px;font-size:16px}
.card p{margin:0;font-size:14.5px;color:var(--sub)}
ol.steps{padding-left:1.3em;margin:0} ol.steps li{margin:0 0 6px}
.note{font-size:13.5px;color:var(--sub)}
footer{border-top:1px solid var(--line);background:#fff;font-size:13px;color:var(--sub);padding:18px 0;margin-top:20px}
@media (max-width:720px){header.top .by{display:none}header.top a.brand{white-space:nowrap}.hero .wrap{grid-template-columns:1fr}.hero img.mascot{max-width:120px}.login{grid-template-columns:1fr}}
</style>
</head>
<body>
<header class="top"><div class="wrap">
  <img src="https://exbridge.jp/images/logo-mark-128.png" alt="エクスブリッジ" width="32" height="32">
  <a class="brand" href="{{ $url }}">Kurage BI Base</a>
  <span class="by">株式会社エクスブリッジ（名古屋）</span>
</div></header>

<div class="hero"><div class="wrap">
  <div>
    <h1>BIツールをAIで。AIが集計して、確かめた数字だけを共有する</h1>
    <p>Kurage BI Base は、AIが数字の定義集を読んで集計し、人が中身を確かめた集計だけをダッシュボードと定期のメールで共有するBIです。Claude・ChatGPT・Copilot などのAIと MCP でつながり、PHP と SQLite のレンタルサーバーで動きます。</p>
  </div>
  <img class="mascot" src="https://kurage.exbridge.jp/images/kurage_mascot_simple_v2.png" alt="Kurage のマスコット" width="200" height="200">
</div></div>

<main class="wrap">
  <div class="share">
    <a href="https://x.com/intent/post?text={{ rawurlencode($share) }}" target="_blank" rel="noopener">Xで共有</a>
    <button type="button" data-copy="{{ $share }}" onclick="navigator.clipboard.writeText(this.dataset.copy).then(()=>{this.textContent='コピーしました'})">紹介文とURLをコピー</button>
  </div>

  <div class="login">
    <div>
      <h2>デモを触る</h2>
      <div class="note">架空の会社「くらげ商事」（工具・消耗品の卸）の約2年分の受注データが入っています。中身は1時間ごとに元に戻ります。メールは送りません。</div>
      <dl><dt>メール</dt><dd>{{ config('kbibase.demo_email') }}</dd><dt>パスワード</dt><dd>{{ config('kbibase.demo_password') }}</dd></dl>
    </div>
    <a class="btn" href="{{ url('/admin') }}">デモを開く</a>
  </div>

  <section class="s">
    <h2>ダッシュボード：期間を選ぶと、確認済みの集計が切り替わる</h2>
    <figure class="shot"><img src="demo-img/dashboard.png" alt="Kurage BI Base のダッシュボード。受注金額・受注件数・粗利の数字、日別の受注の折れ線、担当者別の棒グラフ。上で期間を選ぶ" width="1366" height="900"><figcaption>人が「確認済み」にした集計だけが並びます。上の「期間」で今月・先月・直近30日・日付の指定などに切り替えます。</figcaption></figure>
  </section>

  <section class="s">
    <h2>集計は AI に頼む。どう数えたかを必ず見せる</h2>
    <div class="grid">
      <div class="card"><h3>数字の定義集</h3><p>「受注はキャンセルを除き、注文の日で数える」のように、数え方を1か所にまとめます。AI は集計の前に必ず読むので、聞くたびに数え方が変わりません。</p></div>
      <div class="card"><h3>読むだけで集計</h3><p>実行できるのは、データを読む SQL の1文だけ。データベースは読み取り専用で開き、見せない表と列（電話番号など）は AI からも見えません。件数と時間にも上限があります。</p></div>
      <div class="card"><h3>確認待ち → 確認済み</h3><p>AI が保存した集計は「確認待ち」で入ります。人が使った定義・SQL・結果を見て「確認済み」にしたものだけが、ダッシュボードとメールに出ます。</p></div>
      <div class="card"><h3>定期のメール</h3><p>確認済みの集計を、毎日・毎週・毎月の決まった時刻に、結果の表とどう数えたかを付けてメールで送ります。</p></div>
      <div class="card"><h3>AI の操作をすべて記録</h3><p>AI が MCP で呼んだ操作は、何を・いつ・どの AI がしたかを残します。画面の「AIの操作記録」で見られます。</p></div>
      <div class="card"><h3>レンタルサーバーで動く</h3><p>Laravel と Filament（どちらも MIT ライセンス）で作っています。PHP 8.3 と SQLite が使えれば動き、Java のサーバーを常に動かしておく必要はありません。</p></div>
    </div>
    <figure class="shot"><img src="demo-img/question.png" alt="保存した集計の画面。結果の表と、確認・作った人・使った数字の定義・SQL" width="1366" height="900"><figcaption>保存した集計の画面。結果の下に、確認した人・作った人・使った数字の定義・SQL を並べます。</figcaption></figure>
  </section>

  <section class="s">
    <h2>デモで試せること</h2>
    <ol class="steps">
      <li>「ダッシュボード」で期間を先月や直近30日に切り替える</li>
      <li>「保存した集計」で「受付の方法別の受注」を開く。AI（見本）が MCP で作った確認待ちの集計です。中身を見て「確認済みにする」を押し、編集で「ダッシュボードに出す」に印を付けると、ダッシュボードに出ます</li>
      <li>「数字の定義集」で、受注・売上・粗利の数え方を見る</li>
      <li>「AIの操作記録」で、AI が定義を読み、集計し、保存した流れを見る</li>
    </ol>
    <p class="note">デモでは、データのつなぎ先の変更とメールの送信はできません。AI からつなぐ MCP は、お使いのサーバーに置いたときに使えます。</p>
  </section>

  <section class="s">
    <h2>関連する記事</h2>
    <ul>
      <li><a href="https://exbridge.jp/vibeblog/2026-11-28-kurage-bi-base-bi-tool-ai.html#ref=kbibase-demo">BIツールをAIで作った｜Kurage BI Base の紹介（40秒の紹介動画つき）</a></li>
      <li><a href="https://exbridge.jp/vibeblog/2026-11-28-bi-tool-ai-laravel-filament.html#ref=kbibase-demo">BIツールは要る？｜Metabaseの代わりに、AIが集計する BI を考えた</a></li>
      <li><a href="https://exbridge.jp/vibeblog/2026-11-28-appsheet-laravel-filament-mcp.html#ref=kbibase-demo">AppSheetの料金が気になる会社へ｜Laravel Filament と MCP の業務アプリ</a></li>
      <li><a href="{{ $store }}">Kurage BI Base の販売ページ（Kurage App Store・ソースコード一式）</a></li>
    </ul>
  </section>
</main>
<footer><div class="wrap">Kurage BI Base ・ 株式会社エクスブリッジ（名古屋） ・ <a href="https://exbridge.jp/#ref=kbibase-demo">exbridge.jp</a></div></footer>
</body>
</html>
