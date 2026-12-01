{{-- 左上のロゴ（2026-12-01 ユーザー指示「エクスブリッジのロゴとか、kurageキャラの画像とか入れて、プロダクトとして、もっとデザインよくして」）。
     キャラは縦横比を保つ（height を決めて width は auto）。 --}}
<div style="display:flex;align-items:center;gap:10px">
    <img src="{{ asset('img/brand/kurage-mascot.png') }}" alt="Kurage" style="height:34px;width:auto;display:block">
    <div style="line-height:1.15">
        <div style="font-weight:800;font-size:17px;color:#0b3b38;letter-spacing:.01em">Kurage <span style="color:#0a9a8f">BI Base</span></div>
        <div style="font-size:10.5px;color:#5b7472;font-weight:600">業務データを読むだけで集計する BI</div>
    </div>
</div>
