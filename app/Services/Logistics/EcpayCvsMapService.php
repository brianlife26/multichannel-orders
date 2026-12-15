<?php

namespace App\Services\Logistics;

use App\Models\Order;
use App\Models\Shipment;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * 綠界門市電子地圖選店。
 *
 * 選店結果是消費者瀏覽器從綠界頁面自動 POST 回來的（見 docs/ECPAY-LOGISTICS.md），
 * 沒有檢查碼，也不會帶本站的 session Cookie。所以每次開地圖都發一個隨機的特店交易編號，
 * 暫存它對應哪張訂單；結果回來時只認這個編號，用過即丟，別人猜不到也不能重送。
 */
class EcpayCvsMapService
{
    /** 從開地圖到選好門市的時限（分鐘） */
    public const TTL_MINUTES = 30;

    /** 測試帳號開通的 B2C 物流子類型；7-ELEVEN 的選店結果不回門市名稱，所以先只做全家。 */
    public const LOGISTICS_SUB_TYPE = 'FAMI';

    private const CACHE_PREFIX = 'ecpay-cvs-map:';

    /**
     * 產生要 POST 到綠界電子地圖的表單欄位。
     *
     * @param  string  $replyUrl  選好門市後，瀏覽器要送回的本站網址
     * @return array{action: string, fields: array<string, string>}
     *
     * @throws StoreSelectionException 訂單不是官網通路，或物流單已建立
     */
    public function start(Order $order, string $replyUrl): array
    {
        $this->ensureSelectable($order);
        $config = $this->config();

        // 綠界限英數字、最多 20 碼。
        $token = Str::random(20);
        Cache::put(self::CACHE_PREFIX.$token, $order->id, now()->addMinutes(self::TTL_MINUTES));

        return [
            'action' => $config['map_url'],
            'fields' => [
                'MerchantID' => (string) $config['merchant_id'],
                'MerchantTradeNo' => $token,
                'LogisticsType' => 'CVS',
                'LogisticsSubType' => self::LOGISTICS_SUB_TYPE,
                'IsCollection' => 'N',
                'ServerReplyURL' => $replyUrl,
            ],
        ];
    }

    /**
     * 處理綠界送回的選店結果，存成訂單的物流資料。重選門市是更新同一筆。
     *
     * @param  array<string, mixed>  $result  綠界 POST 回來的欄位
     *
     * @throws StoreSelectionException 編號不認得或過期、欄位不對、物流單已建立
     */
    public function handleResult(array $result): Shipment
    {
        $token = (string) ($result['MerchantTradeNo'] ?? '');
        $orderId = $token === '' ? null : Cache::pull(self::CACHE_PREFIX.$token);

        if ($orderId === null) {
            throw new StoreSelectionException('選店連結已失效，請回訂單頁重新選擇門市。');
        }

        $order = Order::findOrFail($orderId);
        $this->ensureSelectable($order);

        $storeId = (string) ($result['CVSStoreID'] ?? '');
        $storeName = (string) ($result['CVSStoreName'] ?? '');

        if ((string) ($result['MerchantID'] ?? '') !== (string) $this->config()['merchant_id']
            || ($result['LogisticsSubType'] ?? null) !== self::LOGISTICS_SUB_TYPE
            || ! preg_match('/^[0-9A-Za-z]{1,10}$/', $storeId)
            || $storeName === ''
            || ! mb_check_encoding($storeName, 'UTF-8')
            || mb_strlen($storeName) > 50) {
            throw new StoreSelectionException('綠界回傳的門市資料不完整，請回訂單頁重新選擇門市。');
        }

        return Shipment::updateOrCreate(
            ['order_id' => $order->id],
            [
                'logistics_type' => self::LOGISTICS_SUB_TYPE,
                'store_id' => $storeId,
                'store_name' => $storeName,
                'status' => 'store_selected',
            ],
        );
    }

    /** @throws StoreSelectionException */
    private function ensureSelectable(Order $order): void
    {
        if ($order->channel !== 'website') {
            throw new StoreSelectionException('只有官網訂單可以在這裡選門市。');
        }

        if (Shipment::where('order_id', $order->id)->whereNotNull('logistics_no')->exists()) {
            throw new StoreSelectionException('物流單已建立，不能再改門市。');
        }
    }

    /** @return array{merchant_id: string, map_url: string} */
    private function config(): array
    {
        $config = config('services.ecpay_logistics');

        foreach (['merchant_id', 'map_url'] as $key) {
            if (blank($config[$key] ?? null)) {
                throw new RuntimeException("綠界物流設定缺少 services.ecpay_logistics.{$key}，請在環境設定檔填入綠界測試環境的值。");
            }
        }

        return $config;
    }
}
