<?php

use App\Http\Controllers\McpController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

// 公開デモでは説明のページ、それ以外は管理画面へ
Route::get('/', fn () => config('kbibase.demo') ? view('demo-landing') : redirect('/admin'));

// MCP の入口（合言葉で守る。フォームではないので CSRF の確かめは外す）
Route::post('/mcp', McpController::class)->withoutMiddleware([PreventRequestForgery::class, ValidateCsrfToken::class]);
