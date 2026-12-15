<?php

namespace App\Services\Logistics;

use App\Models\Shipment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * 綠界國內物流：建立 B2C 超商取貨物流單（幕後建單，/Express/Create）。
 *
 * 建單結果在同一個 HTTP 回應裡同步回來（成功 1|欄位，失敗 0|訊息），存下綠界物流單號。
 * 物流狀態通知要綠界主機連得到的公開網址，測試環境也不發，所以狀態改用後台「測試用」按鈕推進
 * （見 docs/ECPAY-LOGISTICS.md）。
 */
class EcpayShipmentService
{
    /** 超商取貨的商品金額上限（綠界規定，超過回錯誤碼 10500040） */
    public const MAX_GOODS_AMOUNT = 20000;

    /**
     * @param  string  $serverReplyUrl  綠界物流狀態通知要送到的網址（必填，但本機與測試環境都收不到）
     *
     * @throws ShipmentCreationException 已建過、金額超過上限、綠界回傳失敗或連不上
     */
    public function create(Shipment $shipment, string $serverReplyUrl): Shipment
    {
        $config = $this->config();

        return DB::transaction(function () use ($shipment, $serverReplyUrl, $config) {
            // 鎖住這筆物流資料，兩個人同時按建單時不會送出兩次。
            $shipment = Shipment::whereKey($shipment->id)->lockForUpdate()->with('order')->firstOrFail();
            $order = $shipment->order;

            if ($shipment->logistics_no !== null) {
                throw new ShipmentCreationException('這張訂單已經建立過物流單。');
            }

            if ($order->total < 1 || $order->total > self::MAX_GOODS_AMOUNT) {
                throw new ShipmentCreationException('超商取貨的商品金額要在 1～'.number_format(self::MAX_GOODS_AMOUNT).' 元之間。');
            }

            $params = [
                'MerchantID' => (string) $config['merchant_id'],
                // 一張訂單只建一次物流單，直接用訂單編號（英數 18 碼，綠界上限 20 碼）。
                'MerchantTradeNo' => $order->order_no,
                // 綠界用台灣時間；app 時區是 UTC，要明確指定。
                'MerchantTradeDate' => now('Asia/Taipei')->format('Y/m/d H:i:s'),
                'LogisticsType' => 'CVS',
                'LogisticsSubType' => $shipment->logistics_type,
                'GoodsAmount' => (string) $order->total,
                'GoodsName' => '官網訂單商品',
                'SenderName' => (string) $config['sender_name'],
                'ReceiverName' => $order->recipient_name,
                'ReceiverCellPhone' => $order->recipient_phone,
                'ReceiverStoreID' => $shipment->store_id,
                'ServerReplyURL' => $serverReplyUrl,
            ];

            $mac = new LogisticsCheckMacValue($config['hash_key'], $config['hash_iv']);
            $params['CheckMacValue'] = $mac->generate($params);

            try {
                $body = Http::asForm()->timeout(20)->post($config['create_url'], $params)->throw()->body();
            } catch (ConnectionException|RequestException $e) {
                Log::warning('綠界物流建單連線失敗', ['order_no' => $order->order_no, 'error' => $e->getMessage()]);

                throw new ShipmentCreationException('連不上綠界物流，請稍後再試。');
            }

            $result = $this->parse($body, $mac, $order->order_no);

            $shipment->update([
                'logistics_no' => $result['AllPayLogisticsID'],
                'status' => 'created',
            ]);

            return $shipment;
        });
    }

    /**
     * 解析綠界同步回應：成功 1|欄位=值&…，失敗 0|訊息。
     *
     * @return array<string, string>
     *
     * @throws ShipmentCreationException
     */
    private function parse(string $body, LogisticsCheckMacValue $mac, string $orderNo): array
    {
        [$flag, $payload] = array_pad(explode('|', trim($body), 2), 2, '');

        if ($flag !== '1') {
            Log::warning('綠界物流建單失敗', ['order_no' => $orderNo, 'response' => mb_substr($body, 0, 500)]);

            throw new ShipmentCreationException('綠界建立物流單失敗：'.($payload !== '' ? $payload : '沒有回傳原因'));
        }

        parse_str($payload, $fields);
        $fields = array_map('strval', array_filter($fields, 'is_string'));

        if (! $mac->verify($fields)) {
            Log::warning('綠界物流建單回應檢查碼不符', ['order_no' => $orderNo]);

            throw new ShipmentCreationException('綠界回傳的物流單資料檢查碼不符，沒有存檔，請到綠界廠商後台確認這張單。');
        }

        if (($fields['MerchantTradeNo'] ?? null) !== $orderNo || blank($fields['AllPayLogisticsID'] ?? null)) {
            Log::warning('綠界物流建單回應欄位不符', ['order_no' => $orderNo, 'fields' => array_keys($fields)]);

            throw new ShipmentCreationException('綠界回傳的物流單資料不完整，沒有存檔，請到綠界廠商後台確認這張單。');
        }

        return $fields;
    }

    /** @return array{merchant_id: string, hash_key: string, hash_iv: string, create_url: string, sender_name: string} */
    private function config(): array
    {
        $config = config('services.ecpay_logistics');

        foreach (['merchant_id', 'hash_key', 'hash_iv', 'create_url', 'sender_name'] as $key) {
            if (blank($config[$key] ?? null)) {
                throw new RuntimeException("綠界物流設定缺少 services.ecpay_logistics.{$key}，請在環境設定檔填入綠界測試環境的值。");
            }
        }

        return $config;
    }
}
