<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipments', function (Blueprint $table) {
            $table->id();
            // 一張訂單一筆物流資料；重選門市是更新同一筆。
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('logistics_type', 20);          // 綠界物流子類型，例如 FAMI
            $table->string('store_id', 10);                // 綠界回傳的門市代號
            $table->string('store_name', 50);              // 門市名稱，只供顯示，選店結果沒有檢查碼
            $table->string('logistics_no', 30)->nullable(); // 綠界物流單號，建立物流單後才有
            $table->string('status', 20);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipments');
    }
};
