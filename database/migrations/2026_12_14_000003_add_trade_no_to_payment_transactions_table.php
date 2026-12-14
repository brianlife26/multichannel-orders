<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 綠界交易編號（付款通知的 TradeNo）。送單時還沒有，收到通知才填；
        // 唯一索引讓同一筆綠界交易不會記到兩筆金流紀錄上。
        Schema::table('payment_transactions', function (Blueprint $table) {
            $table->string('trade_no', 20)->nullable()->unique()->after('merchant_trade_no');
        });
    }

    public function down(): void
    {
        Schema::table('payment_transactions', function (Blueprint $table) {
            $table->dropUnique(['trade_no']);
            $table->dropColumn('trade_no');
        });
    }
};
