<?php

namespace App\Providers\Filament;

use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use App\Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\HtmlString;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            // 製品の見た目（2026-12-01 ユーザー指示「エクスブリッジのロゴとか、kurageキャラの画像とか入れて、プロダクトとして、もっとデザインよくして」）
            ->brandName('Kurage BI Base')
            ->brandLogo(fn () => view('filament.brand.logo'))
            ->brandLogoHeight('2.6rem')
            ->favicon(asset('img/brand/favicon.png'))
            ->font('Noto Sans JP')
            ->darkMode(false)
            ->colors([
                'primary' => Color::hex('#0a9a8f'),
                'gray' => Color::Slate,
            ])
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.brand.styles'))
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_BEFORE, fn () => view('filament.brand.login-hero'))
            ->renderHook(PanelsRenderHook::SIMPLE_LAYOUT_END, fn () => view('filament.brand.footer'))
            ->renderHook(PanelsRenderHook::SIDEBAR_FOOTER, fn () => view('filament.brand.footer'))
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->widgets([
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ])
            ->renderHook(PanelsRenderHook::BODY_START, fn () => config('kbibase.demo') ? new HtmlString(
                '<div style="background:#fef3c7;color:#78350f;font-size:13px;padding:7px 16px;text-align:center;border-bottom:1px solid #fde68a">'
                .'これは Kurage BI Base のデモです。データは架空の会社「くらげ商事」のもので、1時間ごとに元に戻ります。メールは送りません。'
                .' <a href="'.e(url('/')).'" style="text-decoration:underline">説明に戻る</a></div>') : '')
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_BEFORE, fn () => config('kbibase.demo') ? new HtmlString(
                '<div style="background:#f0fdfa;border:1px solid #99f6e4;border-radius:8px;padding:10px 12px;font-size:13.5px;color:#134e4a">'
                .'デモ用のログイン<br>メール：<b>'.e(config('kbibase.demo_email')).'</b><br>パスワード：<b>'.e(config('kbibase.demo_password')).'</b></div>') : '');
    }
}
