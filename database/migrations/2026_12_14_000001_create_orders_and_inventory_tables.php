<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 三個通路共用的一份庫存。金額一律用新台幣整數元，不存小數。
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('sku')->unique();
            $table->string('name');
            $table->unsignedInteger('price');
            // unsigned：就算程式寫錯，資料庫也不允許庫存變成負數。
            $table->unsignedInteger('stock')->default(0);
            $table->unsignedInteger('low_stock_threshold')->default(5);
            $table->timestamps();
        });

        // 各通路的訂單一律轉成同一種 Order，後續流程不分通路。
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_no')->unique();           // 本系統的訂單編號
            $table->string('channel', 20);                   // website、shopee、momo
            $table->string('channel_order_no')->nullable();  // 通路自己的訂單號，官網訂單沒有
            $table->string('status', 20);
            $table->string('payment_status', 20);
            $table->string('shipping_status', 20);
            $table->string('recipient_name');
            $table->string('recipient_phone', 30);
            $table->string('recipient_email')->nullable();
            $table->unsignedInteger('total');
            $table->timestamps();

            // 同一通路的同一張單只能有一筆，重複匯入不會產生重複訂單。
            // 官網訂單的 channel_order_no 是 NULL，MySQL 的唯一索引允許多個 NULL。
            $table->unique(['channel', 'channel_order_no']);
            // 訂單列表依通路、狀態篩選並依時間排序。
            $table->index(['status', 'created_at']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            // 有訂單用過的商品不能直接刪，避免訂單明細對不到商品。
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('unit_price');            // 下單當下的單價，之後改商品價格不影響舊訂單
            $table->timestamps();
        });

        // 每一次庫存增減都留一筆，庫存數字可以從這裡對帳。
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->integer('change');                        // 扣庫存是負數，補庫存是正數
            $table->string('reason', 30);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('products');
    }
};
