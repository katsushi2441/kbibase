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
        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('data_source_id')->constrained()->cascadeOnDelete();
            $table->string('title');                          // 仕入先別の受注（月別） など
            $table->text('description')->nullable();          // 何を見るための集計か
            $table->text('sql');                              // 読むだけの SQL（ReadOnlyQuery で実行）
            $table->json('metric_ids')->nullable();           // 使った数字の定義（Metric の id）
            $table->string('chart')->default('table');        // table / number / bar / line
            $table->string('status')->default('pending');     // pending（確認待ち） / verified（確認済み）
            $table->string('created_by')->nullable();         // 作った人（人の名前か AI）
            $table->string('verified_by')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->json('last_result')->nullable();          // 最後に実行した結果（列・行・件数・時間・SQL）
            $table->timestamp('last_run_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('questions');
    }
};
