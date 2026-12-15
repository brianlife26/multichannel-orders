<?php

namespace App\Services\Payment;

use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Services\Notifications\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * 綠界全方位金流（AIO）付款結果通知（ReturnURL）。
 *
 * 規格來源：綠界開發者文件「付款結果通知」（developers.ecpay.com.tw/2878.md，2026-12-14 查閱）。
 * - Form POST；RtnCode 是字串，'1' 才是付款成功。
 * - SimulatePaid=1 是後台模擬付款，消費者沒有付錢，不能入帳。
 * - 沒收到 1|OK 時，綠界會在當天重送最多 4 次，所以同一筆通知可能來好幾次。
 *
 * 冪等：以 merchant_trade_no 鎖住金流紀錄，已收過通知（received_at 有值）就不再改任何資料。
 */
class EcpayNotificationService
{
    /**
     * 處理一筆付款通知。正常回傳代表可以回 1|OK（包含重複通知）。
     *
     * @param  array<string, mixed>  $payload  綠界 POST 過來的全部欄位
     *
     * @throws InvalidNotificationException 不能接受的通知，不回 1|OK
     */
    public function handle(array $payload): void
    {
        $config = $this->config();

        if (! (new CheckMacValue($config['hash_key'], $config['hash_iv']))->verify($payload)) {
            throw new InvalidNotificationException('CheckMacValue error');
        }

        if ((string) ($payload['MerchantID'] ?? '') !== (string) $config['merchant_id']) {
            throw new InvalidNotificationException('MerchantID mismatch');
        }

        if ((string) ($payload['SimulatePaid'] ?? '0') === '1') {
            // 模擬付款只用來測試 ReturnURL 收不收得到，不寫資料，否則之後真的通知會被當成重複。
            Log::info('綠界模擬付款通知，不入帳', ['merchant_trade_no' => $payload['MerchantTradeNo'] ?? null]);

            return;
        }

        DB::transaction(function () use ($payload) {
            $transaction = PaymentTransaction::where('merchant_trade_no', (string) ($payload['MerchantTradeNo'] ?? ''))
                ->lockForUpdate()
                ->first();

            if ($transaction === null) {
                throw new InvalidNotificationException('MerchantTradeNo not found');
            }

            if ($transaction->received_at !== null) {
                // 重複通知：已經處理過，回 1|OK 讓綠界停止重送，但不再動資料。
                return;
            }

            $tradeNo = (string) ($payload['TradeNo'] ?? '');

            if ($tradeNo === '') {
                throw new InvalidNotificationException('TradeNo missing');
            }

            $usedByOther = PaymentTransaction::where('trade_no', $tradeNo)
                ->whereKeyNot($transaction->id)
                ->exists();

            if ($usedByOther) {
                Log::error('綠界交易編號已記在別筆金流紀錄', ['trade_no' => $tradeNo, 'merchant_trade_no' => $transaction->merchant_trade_no]);
                throw new InvalidNotificationException('TradeNo already used');
            }

            $order = Order::whereKey($transaction->order_id)->lockForUpdate()->firstOrFail();
            $paid = $this->isPaid($payload, $transaction);

            $transaction->update([
                'trade_no' => $tradeNo,
                'status' => $paid ? 'paid' : 'failed',
                'raw_payload' => $payload,
                'received_at' => now(),
            ]);

            if ($paid) {
                if ($order->payment_status === 'paid') {
                    // 消費者用不同次數各付了一次，要人工退款。訂單不重複入帳。
                    Log::warning('訂單已付款，又收到另一筆付款成功通知', ['order_no' => $order->order_no, 'merchant_trade_no' => $transaction->merchant_trade_no]);
                } else {
                    $order->update(['payment_status' => 'paid']);
                    // 只有這次真的從未付款變成已付款才通知；重複通知在上面就 return 了。
                    // 交易提交後才送：回滾時不會先把通知發出去。Notifier 不丟例外，不影響回 1|OK。
                    DB::afterCommit(fn () => app(Notifier::class)->send($order, 'payment_completed'));
                }
            } elseif ($order->payment_status !== 'paid') {
                $order->update(['payment_status' => 'failed']);
            }
        });
    }

    /**
     * RtnCode 為 '1' 且金額和送單時相同，才算付款成功。
     *
     * @param  array<string, mixed>  $payload
     */
    private function isPaid(array $payload, PaymentTransaction $transaction): bool
    {
        if ((string) ($payload['RtnCode'] ?? '') !== '1') {
            return false;
        }

        if ((string) ($payload['TradeAmt'] ?? '') !== (string) $transaction->amount) {
            Log::error('綠界付款金額與金流紀錄不符，不入帳', [
                'merchant_trade_no' => $transaction->merchant_trade_no,
                'expected' => $transaction->amount,
                'received' => $payload['TradeAmt'] ?? null,
            ]);

            return false;
        }

        return true;
    }

    /**
     * @return array{merchant_id: string, hash_key: string, hash_iv: string}
     */
    private function config(): array
    {
        $config = config('services.ecpay');

        foreach (['merchant_id', 'hash_key', 'hash_iv'] as $key) {
            if (blank($config[$key] ?? null)) {
                throw new RuntimeException("綠界設定缺少 services.ecpay.{$key}，請在 .env 填入綠界測試環境的值。");
            }
        }

        return $config;
    }
}
