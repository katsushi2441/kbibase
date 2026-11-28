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
        Schema::create('metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('data_source_id')->constrained()->cascadeOnDelete();
            $table->string('name');                       // 数字の名前（受注件数・受注金額 など）
            $table->string('unit')->nullable();           // 件・円 など
            $table->text('definition');                   // 数え方（人と AI が読む文章）
            $table->string('date_column')->nullable();    // どの日付で数えるか（orders.created_at など）
            $table->text('sql')->nullable();              // 見本の SQL（この数え方で全体を数えるもの）
            $table->string('updated_by')->nullable();     // 最後に直した人（人の名前か AI）
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('metrics');
    }
};
