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
        Schema::table('questions', function (Blueprint $table) {
            $table->boolean('on_dashboard')->default(false);   // ダッシュボードに出す（確認済みのものだけ出る）
            $table->integer('dashboard_sort')->default(100);  // 並び順（小さいほど上）
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->dropColumn(['on_dashboard', 'dashboard_sort']);
        });
    }
};
