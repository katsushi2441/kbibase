<?php

use App\Http\Controllers\McpController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect('/admin'));

// MCP の入口（合言葉で守る。フォームではないので CSRF の確かめは外す）
Route::post('/mcp', McpController::class)->withoutMiddleware([PreventRequestForgery::class, ValidateCsrfToken::class]);
