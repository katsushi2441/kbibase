<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** 定期のメール（2026-11-28）。保存した集計を、決まった時刻にメールで送る。 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->string('schedule')->default('none');        // none / daily / weekly / monthly
            $table->unsignedTinyInteger('schedule_hour')->default(8);     // 送る時（日本時間・0〜23）
            $table->unsignedTinyInteger('schedule_weekday')->default(1);  // 毎週のとき：0=日〜6=土
            $table->unsignedTinyInteger('schedule_day')->default(1);      // 毎月のとき：1〜28日
            $table->text('recipients')->nullable();             // 送り先（カンマか改行で区切る）
            $table->timestamp('last_sent_at')->nullable();
        });
        Schema::create('report_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->text('recipients');
            $table->string('trigger');                          // schedule / manual
            $table->boolean('ok');
            $table->integer('row_count')->nullable();
            $table->text('message')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_logs');
        Schema::table('questions', function (Blueprint $table) {
            $table->dropColumn(['schedule', 'schedule_hour', 'schedule_weekday', 'schedule_day', 'recipients', 'last_sent_at']);
        });
    }
};
