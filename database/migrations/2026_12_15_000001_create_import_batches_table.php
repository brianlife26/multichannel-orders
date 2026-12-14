<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 每匯入一個蝦皮、momo（模擬）訂單檔留一筆。筆數以訂單計，不是檔案列數。
        Schema::create('import_batches', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 20);                   // shopee、momo
            $table->string('filename');                      // 上傳時的原始檔名
            $table->unsignedInteger('total');
            $table->unsignedInteger('succeeded');
            $table->unsignedInteger('failed');
            $table->json('errors');                          // 失敗明細，每筆一行
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_batches');
    }
};
