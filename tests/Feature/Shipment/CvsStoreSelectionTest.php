<?php

use App\Http\Controllers\Storefront\ShipmentController;
use App\Models\Order;
use App\Models\Shipment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    config([
        'services.ecpay_logistics.merchant_id' => '2000132',
        'services.ecpay_logistics.map_url' => 'https://logistics-stage.ecpay.com.tw/Express/map',
    ]);

    $this->order = Order::factory()->create([
        'order_no' => 'MO2612150000000001', 'channel' => 'website', 'channel_order_no' => null,
    ]);
});

function cvsStoreUrl(Order $order): string
{
    return URL::signedRoute('storefront.orders.cvs-store', ['order' => $order->order_no]);
}

/** 按「選擇門市」，回傳送去綠界地圖的表單欄位。 */
function cvsMapFields($test, Order $order): array
{
    $html = $test->post(cvsStoreUrl($order))->assertOk()->getContent();
    preg_match_all('/<input type="hidden" name="([^"]+)" value="([^"]*)">/', $html, $matches);

    return array_combine($matches[1], array_map('html_entity_decode', $matches[2]));
}

/** 綠界測試地圖選完門市後，瀏覽器送回的欄位（全家本島測試門市）。 */
function cvsMapResult(string $merchantTradeNo, array $override = []): array
{
    return array_merge([
        'MerchantID' => '2000132',
        'MerchantTradeNo' => $merchantTradeNo,
        'LogisticsSubType' => 'FAMI',
        'CVSStoreID' => '002816',
        'CVSStoreName' => '板橋板農店',
        'CVSAddress' => '新北市板橋區府中路２９—１號１樓',
        'CVSTelephone' => '0222723346',
        'CVSOutSide' => '0',
        'ExtraData' => '',
    ], $override);
}

test('訂單頁有選擇門市的按鈕', function () {
    $this->get(URL::signedRoute('storefront.orders.show', ['order' => $this->order->order_no]))
        ->assertOk()
        ->assertSee('還沒選擇取貨門市')
        ->assertSee('選擇全家取貨門市');
});

test('選擇門市送去綠界測試地圖，帶物流特店編號與本站回傳網址', function () {
    $html = $this->post(cvsStoreUrl($this->order))->assertOk()->getContent();
    $fields = cvsMapFields($this, $this->order);

    expect($html)->toContain('action="https://logistics-stage.ecpay.com.tw/Express/map"')
        ->and($fields['MerchantID'])->toBe('2000132')
        ->and($fields['LogisticsType'])->toBe('CVS')
        ->and($fields['LogisticsSubType'])->toBe('FAMI')
        ->and($fields['IsCollection'])->toBe('N')
        ->and($fields['ServerReplyURL'])->toBe(url(ShipmentController::MAP_RESULT_PATH))
        ->and($fields['MerchantTradeNo'])->toMatch('/^[0-9A-Za-z]{20}$/')
        // 特店交易編號是隨機的，不是訂單編號，別人猜不到。
        ->and($fields['MerchantTradeNo'])->not->toContain($this->order->order_no);
});

test('選好門市後存回訂單，導回訂單頁並顯示門市', function () {
    $fields = cvsMapFields($this, $this->order);

    $response = $this->post(ShipmentController::MAP_RESULT_PATH, cvsMapResult($fields['MerchantTradeNo']));

    $response->assertRedirect(URL::signedRoute('storefront.orders.show', ['order' => $this->order->order_no]));

    $shipment = Shipment::where('order_id', $this->order->id)->sole();
    expect($shipment->only(['logistics_type', 'store_id', 'store_name', 'logistics_no', 'status']))->toBe([
        'logistics_type' => 'FAMI',
        'store_id' => '002816',
        'store_name' => '板橋板農店',
        'logistics_no' => null,
        'status' => 'store_selected',
    ]);

    $this->get($response->headers->get('Location'))
        ->assertOk()
        ->assertSee('板橋板農店')
        ->assertSee('002816')
        ->assertSee('重新選擇門市');
});

test('選店結果的回應不發 session Cookie，不會蓋掉消費者原本的 session', function () {
    $fields = cvsMapFields($this, $this->order);

    $this->post(ShipmentController::MAP_RESULT_PATH, cvsMapResult($fields['MerchantTradeNo']))
        ->assertRedirect()
        ->assertCookieMissing(config('session.cookie'))
        ->assertCookieMissing('XSRF-TOKEN');
});

test('選店結果路由不啟動 session、不驗 CSRF', function () {
    $route = app('router')->getRoutes()->getByName('logistics.ecpay.map-result');

    expect($route->excludedMiddleware())->toContain(
        \Illuminate\Session\Middleware\StartSession::class,
        \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class,
    );
});

test('同一個選店編號只能用一次', function () {
    $fields = cvsMapFields($this, $this->order);
    $this->post(ShipmentController::MAP_RESULT_PATH, cvsMapResult($fields['MerchantTradeNo']))->assertRedirect();

    $this->post(ShipmentController::MAP_RESULT_PATH, cvsMapResult($fields['MerchantTradeNo'], [
        'CVSStoreID' => '017623', 'CVSStoreName' => '澎湖百利店',
    ]))->assertStatus(400)->assertSee('選店連結已失效');

    expect(Shipment::where('order_id', $this->order->id)->sole()->store_id)->toBe('002816');
});

test('不認得的選店編號被拒，不建物流資料', function () {
    $this->post(ShipmentController::MAP_RESULT_PATH, cvsMapResult('NOTISSUEDBYUS0000001'))
        ->assertStatus(400)
        ->assertSee('選店連結已失效');

    expect(Shipment::count())->toBe(0);
});

test('欄位不對的選店結果被拒', function (array $override) {
    $fields = cvsMapFields($this, $this->order);

    $this->post(ShipmentController::MAP_RESULT_PATH, cvsMapResult($fields['MerchantTradeNo'], $override))
        ->assertStatus(400)
        ->assertSee('門市資料不完整');

    expect(Shipment::count())->toBe(0);
})->with([
    '特店編號不同' => [['MerchantID' => '2000933']],
    '物流子類型不同' => [['LogisticsSubType' => 'UNIMART']],
    '沒有門市代號' => [['CVSStoreID' => '']],
    '門市代號有怪字元' => [['CVSStoreID' => '0028<1']],
    '沒有門市名稱' => [['CVSStoreName' => '']],
    '門市名稱不是 UTF-8' => [['CVSStoreName' => "\xAA\x4F\xBE\xF4"]],
]);

test('重新選門市是更新同一筆物流資料', function () {
    $first = cvsMapFields($this, $this->order);
    $this->post(ShipmentController::MAP_RESULT_PATH, cvsMapResult($first['MerchantTradeNo']))->assertRedirect();

    $second = cvsMapFields($this, $this->order);
    $this->post(ShipmentController::MAP_RESULT_PATH, cvsMapResult($second['MerchantTradeNo'], [
        'CVSStoreID' => '017623', 'CVSStoreName' => '澎湖百利店',
    ]))->assertRedirect();

    $shipment = Shipment::where('order_id', $this->order->id)->sole();
    expect([$shipment->store_id, $shipment->store_name])->toBe(['017623', '澎湖百利店']);
});

test('物流單建立後不能再改門市', function () {
    $fields = cvsMapFields($this, $this->order);
    Shipment::create([
        'order_id' => $this->order->id, 'logistics_type' => 'FAMI', 'store_id' => '002816',
        'store_name' => '板橋板農店', 'logistics_no' => '1234567', 'status' => 'store_selected',
    ]);

    $this->get(URL::signedRoute('storefront.orders.show', ['order' => $this->order->order_no]))
        ->assertOk()
        ->assertDontSee('重新選擇門市');

    $this->post(cvsStoreUrl($this->order))
        ->assertRedirect()
        ->assertSessionHas('shipment_error', '物流單已建立，不能再改門市。');

    // 建單前就拿到的選店編號，建單後送回來也不能改。
    $this->post(ShipmentController::MAP_RESULT_PATH, cvsMapResult($fields['MerchantTradeNo'], [
        'CVSStoreID' => '017623', 'CVSStoreName' => '澎湖百利店',
    ]))->assertStatus(400);

    expect(Shipment::where('order_id', $this->order->id)->sole()->store_id)->toBe('002816');
});

test('沒有簽章的選店網址被拒', function () {
    $this->post(route('storefront.orders.cvs-store', ['order' => $this->order->order_no]))->assertForbidden();
});

test('非官網訂單不能選門市', function () {
    $shopee = Order::factory()->create(['order_no' => 'MO2612150000000002', 'channel' => 'shopee', 'channel_order_no' => 'SP-1']);

    $this->post(cvsStoreUrl($shopee))->assertNotFound();
});
