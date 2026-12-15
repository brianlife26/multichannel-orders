<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_logs', function (Blueprint $table) {
            $table->id();
            // 低庫存提醒（MS7-T5）不屬於任何訂單，所以可以是 null。
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('channel', 20);              // 送出管道，例如 mail、line
            $table->string('recipient')->nullable();    // 收件人；找不到收件人時為 null，並記成失敗
            $table->string('event', 30);                // 事件代號，見 Notifier::EVENTS
            $table->string('status', 20);               // sent 或 failed
            $table->text('error')->nullable();          // 失敗原因
            $table->timestamp('sent_at')->nullable();   // 送出成功的時間；失敗為 null
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_logs');
    }
};
