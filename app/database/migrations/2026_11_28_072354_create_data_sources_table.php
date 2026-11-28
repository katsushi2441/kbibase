<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('data_sources', function (Blueprint $table) {
            $table->id();
            $table->string('name');                          // 画面に出す名前（例: X-Direct の受注）
            $table->string('driver')->default('sqlite');     // いまは sqlite だけ
            $table->string('database');                      // sqlite のファイルの場所
            $table->json('allowed_tables')->nullable();      // 見てよい表（空なら何も見せない）
            $table->json('denied_columns')->nullable();      // 見せない列（個人情報など）。"表.列" か "列"
            $table->text('note')->nullable();
            $table->boolean('enabled')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('data_sources');
    }
};
