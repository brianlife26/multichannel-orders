<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 每送一次綠界就留一筆。綠界的特店交易編號永久不能重複，
        // 消費者關掉付款頁再付一次時，會用新的 merchant_trade_no 再開一筆。
        Schema::create('payment_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->string('merchant_trade_no', 20)->unique();
            $table->unsignedInteger('amount');
            $table->string('status', 20);                    // pending、paid、failed
            $table->json('raw_payload')->nullable();         // 綠界付款通知的原始內容
            $table->timestamp('received_at')->nullable();    // 收到付款通知的時間
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_transactions');
    }
};
