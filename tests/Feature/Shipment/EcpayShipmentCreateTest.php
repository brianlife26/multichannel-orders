<?php

use App\Models\Order;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Logistics\LogisticsCheckMacValue;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

const SHIPMENT_TEST_HASH_KEY = '5294y06JbISpM5x9';
const SHIPMENT_TEST_HASH_IV = 'v77hoKGq4kWxNNIS';
const SHIPMENT_TEST_CREATE_URL = 'https://logistics-stage.ecpay.com.tw/Express/Create';

beforeEach(function () {
    $this->withoutVite();
    $this->seed(RolePermissionSeeder::class);
    Http::preventStrayRequests();

    config([
        'services.ecpay_logistics.merchant_id' => '2000132',
        'services.ecpay_logistics.hash_key' => SHIPMENT_TEST_HASH_KEY,
        'services.ecpay_logistics.hash_iv' => SHIPMENT_TEST_HASH_IV,
        'services.ecpay_logistics.create_url' => SHIPMENT_TEST_CREATE_URL,
        'services.ecpay_logistics.sender_name' => '展示商店',
    ]);

    $this->warehouse = User::factory()->withRole(Role::WAREHOUSE)->create();

    $this->order = Order::factory()->create([
        'order_no' => 'MO2612150000000001', 'channel' => 'website', 'channel_order_no' => null,
        'recipient_name' => '王小明', 'recipient_phone' => '0912345678', 'total' => 280,
    ]);
    $this->shipment = Shipment::create([
        'order_id' => $this->order->id, 'logistics_type' => 'FAMI', 'store_id' => '006598',
        'store_name' => '測試門市', 'status' => 'store_selected',
    ]);
});

/** 綠界建單成功的同步回應，檢查碼用測試金鑰算好。 */
function shipmentCreateSuccessBody(string $orderNo, array $override = []): string
{
    $fields = array_merge([
        'MerchantID' => '2000132',
        'MerchantTradeNo' => $orderNo,
        'RtnCode' => '300',
        'RtnMsg' => '訂單處理中(已收到訂單資料)',
        'AllPayLogisticsID' => '2948123',
        'LogisticsType' => 'CVS',
        'LogisticsSubType' => 'FAMI',
        'GoodsAmount' => '280',
        'UpdateStatusDate' => '2026/12/15 09:00:00',
        'ReceiverName' => '王小明',
        'ReceiverPhone' => '',
        'ReceiverCellPhone' => '0912345678',
        'ReceiverEmail' => '',
        'ReceiverAddress' => '',
        'CVSPaymentNo' => '17600001',
        'CVSValidationNo' => '',
        'BookingNote' => '',
    ], $override);

    $fields['CheckMacValue'] = (new LogisticsCheckMacValue(SHIPMENT_TEST_HASH_KEY, SHIPMENT_TEST_HASH_IV))->generate($fields);

    return '1|'.http_build_query($fields, '', '&', PHP_QUERY_RFC3986);
}

function createShipmentAs(User $user, Shipment $shipment)
{
    return test()->actingAs($user)->post(route('admin.shipments.ecpay-order', $shipment));
}

test('物流檢查碼符合綠界 MD5 測試向量', function () {
    $mac = new LogisticsCheckMacValue(SHIPMENT_TEST_HASH_KEY, SHIPMENT_TEST_HASH_IV);

    expect($mac->generate([
        'MerchantID' => '2000132',
        'LogisticsType' => 'CVS',
        'LogisticsSubType' => 'UNIMART',
        'MerchantTradeDate' => '2025/01/01 12:00:00',
    ]))->toBe('545E6146FD45BDA683C88454DB34CE8D');
});

test('建立物流單：送出正確欄位，存回綠界物流單號', function () {
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-15 01:02:03', 'UTC'));
    Http::fake([SHIPMENT_TEST_CREATE_URL => Http::response(shipmentCreateSuccessBody('MO2612150000000001'))]);

    createShipmentAs($this->warehouse, $this->shipment)
        ->assertRedirect(route('admin.shipments'))
        ->assertSessionHas('shipment_status', 'MO2612150000000001 已建立綠界物流單，物流單號 2948123。');

    Http::assertSentCount(1);
    Http::assertSent(function (Request $request) {
        $data = $request->data();
        $mac = new LogisticsCheckMacValue(SHIPMENT_TEST_HASH_KEY, SHIPMENT_TEST_HASH_IV);

        return $request->url() === SHIPMENT_TEST_CREATE_URL
            && $request->isForm()
            && $data['MerchantID'] === '2000132'
            && $data['MerchantTradeNo'] === 'MO2612150000000001'
            // app 時區是 UTC，綠界要台灣時間。
            && $data['MerchantTradeDate'] === '2026/12/15 09:02:03'
            && $data['LogisticsType'] === 'CVS'
            && $data['LogisticsSubType'] === 'FAMI'
            && $data['GoodsAmount'] === '280'
            && $data['SenderName'] === '展示商店'
            && $data['ReceiverName'] === '王小明'
            && $data['ReceiverCellPhone'] === '0912345678'
            && $data['ReceiverStoreID'] === '006598'
            && str_ends_with($data['ServerReplyURL'], '/logistics/ecpay/status-notify')
            && ! array_key_exists('ClientReplyURL', $data)
            && $mac->verify($data);
    });

    expect($this->shipment->fresh()->only(['logistics_no', 'status']))
        ->toBe(['logistics_no' => '2948123', 'status' => 'created']);
});

test('綠界回傳失敗時顯示原因，不存物流單號', function () {
    Http::fake([SHIPMENT_TEST_CREATE_URL => Http::response('0|收件人姓名格式錯誤')]);

    createShipmentAs($this->warehouse, $this->shipment)
        ->assertRedirect(route('admin.shipments'))
        ->assertSessionHas('shipment_error', 'MO2612150000000001：綠界建立物流單失敗：收件人姓名格式錯誤');

    expect($this->shipment->fresh()->only(['logistics_no', 'status']))
        ->toBe(['logistics_no' => null, 'status' => 'store_selected']);
});

test('回應檢查碼不符時不存檔', function () {
    $body = shipmentCreateSuccessBody('MO2612150000000001');
    // 竄改物流單號，檢查碼就對不上。
    Http::fake([SHIPMENT_TEST_CREATE_URL => Http::response(str_replace('AllPayLogisticsID=2948123', 'AllPayLogisticsID=9999999', $body))]);

    createShipmentAs($this->warehouse, $this->shipment)->assertSessionHas('shipment_error');

    expect($this->shipment->fresh()->logistics_no)->toBeNull();
});

test('回應的特店交易編號不是這張訂單時不存檔', function () {
    Http::fake([SHIPMENT_TEST_CREATE_URL => Http::response(shipmentCreateSuccessBody('MO2612150000000999'))]);

    createShipmentAs($this->warehouse, $this->shipment)->assertSessionHas('shipment_error');

    expect($this->shipment->fresh()->logistics_no)->toBeNull();
});

test('連不上綠界時顯示錯誤，不存檔', function () {
    Http::fake([SHIPMENT_TEST_CREATE_URL => Http::failedConnection()]);

    createShipmentAs($this->warehouse, $this->shipment)
        ->assertSessionHas('shipment_error', 'MO2612150000000001：連不上綠界物流，請稍後再試。');

    expect($this->shipment->fresh()->logistics_no)->toBeNull();
});

test('已建過物流單的不再呼叫綠界', function () {
    Http::fake();
    $this->shipment->update(['logistics_no' => '2948123', 'status' => 'created']);

    createShipmentAs($this->warehouse, $this->shipment)
        ->assertSessionHas('shipment_error', 'MO2612150000000001：這張訂單已經建立過物流單。');

    Http::assertNothingSent();
});

test('金額超過超商取貨上限不呼叫綠界', function () {
    Http::fake();
    $this->order->update(['total' => 20001]);

    createShipmentAs($this->warehouse, $this->shipment)->assertSessionHas('shipment_error');

    Http::assertNothingSent();
    expect($this->shipment->fresh()->logistics_no)->toBeNull();
});

test('物流頁列出已選門市的訂單，建單後按鈕消失、顯示物流單號', function () {
    $this->actingAs($this->warehouse)->get(route('admin.shipments'))
        ->assertOk()
        ->assertSee('MO2612150000000001')
        ->assertSee('測試門市')
        ->assertSee('已選門市')
        ->assertSee('建立物流單（綠界測試環境）');

    $this->shipment->update(['logistics_no' => '2948123', 'status' => 'created']);

    $this->actingAs($this->warehouse)->get(route('admin.shipments'))
        ->assertOk()
        ->assertSee('2948123')
        ->assertSee('已建立物流單')
        ->assertDontSee('建立物流單（綠界測試環境）');
});

test('沒有物流權限的客服不能建單', function () {
    Http::fake();
    $support = User::factory()->withRole(Role::SUPPORT)->create();

    createShipmentAs($support, $this->shipment)->assertForbidden();

    Http::assertNothingSent();
});
