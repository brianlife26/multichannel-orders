<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notification_logs', function (Blueprint $table) {
            // 低庫存提醒（MS7-T5）記是哪個商品；訂單通知為 null。
            // 低庫存提醒的 order_id 記「讓庫存跌破門檻的那張訂單」。
            $table->foreignId('product_id')->nullable()->after('order_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('notification_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('product_id');
        });
    }
};
