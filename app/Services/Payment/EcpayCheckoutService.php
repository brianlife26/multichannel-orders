<?php

namespace App\Services\Payment;

use App\Models\Order;
use App\Models\PaymentTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * 綠界全方位金流（AIO）送單：產生要 POST 到綠界付款頁的表單欄位。
 *
 * 只用綠界測試環境與公開測試帳號；特店編號、HashKey、HashIV 從 config/services.php 讀，
 * 值放在 .env，不寫進程式碼。
 */
class EcpayCheckoutService
{
    /** 綠界建議商品名稱不超過 200 字，超過會被截斷而讓檢查碼對不上 */
    private const ITEM_NAME_LIMIT = 200;

    /** 特店交易編號＝訂單編號＋2 碼次數，共 20 碼 */
    private const MAX_ATTEMPTS = 99;

    /**
     * 開一筆等待付款的金流紀錄，回傳送去綠界的網址與表單欄位（含檢查碼）。
     *
     * @param  string  $returnUrl  綠界伺服器端付款通知要送到的網址
     * @param  string  $clientBackUrl  消費者在綠界頁按「返回商店」導回的網址
     * @return array{action: string, fields: array<string, string|int>}
     *
     * @throws PaymentNotAllowedException 訂單不是官網通路、已付款，或重新付款次數用完
     */
    public function start(Order $order, string $returnUrl, string $clientBackUrl): array
    {
        $config = $this->config();

        $transaction = DB::transaction(function () use ($order) {
            // 鎖住訂單，兩個分頁同時按付款時不會算出同一個次數。
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($order->channel !== 'website') {
                throw new PaymentNotAllowedException('只有官網訂單可以在這裡付款。');
            }

            if ($order->payment_status === 'paid') {
                throw new PaymentNotAllowedException('這張訂單已經付款完成。');
            }

            $attempt = PaymentTransaction::where('order_id', $order->id)->count() + 1;

            if ($attempt > self::MAX_ATTEMPTS) {
                throw new PaymentNotAllowedException('重新付款次數已達上限，請重新下單。');
            }

            return PaymentTransaction::create([
                'order_id' => $order->id,
                'merchant_trade_no' => $order->order_no.Str::padLeft((string) $attempt, 2, '0'),
                'amount' => $order->total,
                'status' => 'pending',
            ]);
        });

        $fields = [
            'MerchantID' => $config['merchant_id'],
            'MerchantTradeNo' => $transaction->merchant_trade_no,
            // 綠界要台灣時間；專案時區是 UTC，要指定。
            'MerchantTradeDate' => now('Asia/Taipei')->format('Y/m/d H:i:s'),
            'PaymentType' => 'aio',
            'TotalAmount' => $transaction->amount,
            'TradeDesc' => '官網訂單 '.$order->order_no,
            'ItemName' => $this->itemName($order),
            'ReturnURL' => $returnUrl,
            'ClientBackURL' => $clientBackUrl,
            // 固定信用卡，不用 ALL：付款方式變動時不會影響付款通知的處理。
            'ChoosePayment' => 'Credit',
            'EncryptType' => 1,
        ];

        $fields['CheckMacValue'] = (new CheckMacValue($config['hash_key'], $config['hash_iv']))->generate($fields);

        return ['action' => $config['checkout_url'], 'fields' => $fields];
    }

    /**
     * 商品名稱 x 數量，多項用 # 分隔。名稱裡的 # 會被綠界當成分隔，先換掉。
     */
    private function itemName(Order $order): string
    {
        $names = $order->items()->with('product')->get()
            ->map(fn ($item) => str_replace('#', '＃', $item->product->name).' x '.$item->quantity)
            ->implode('#');

        return mb_substr($names, 0, self::ITEM_NAME_LIMIT);
    }

    /**
     * @return array{merchant_id: string, hash_key: string, hash_iv: string, checkout_url: string}
     */
    private function config(): array
    {
        $config = config('services.ecpay');

        foreach (['merchant_id', 'hash_key', 'hash_iv', 'checkout_url'] as $key) {
            if (blank($config[$key] ?? null)) {
                throw new RuntimeException("綠界設定缺少 services.ecpay.{$key}，請在 .env 填入綠界測試環境的值。");
            }
        }

        return $config;
    }
}
