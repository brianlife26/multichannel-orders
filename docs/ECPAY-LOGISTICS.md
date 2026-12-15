# 綠界物流：本機能收到哪些回應（MS6-T1 調查結論）

調查日期：2026-12-15。範圍：國內物流 B2C 超商取貨（門市電子地圖、門市訂單建立、物流狀態通知）。

## 結論

| 環節 | 回應怎麼來 | 本機收得到嗎 | 依據 |
|---|---|---|---|
| 門市電子地圖選店結果 | 消費者瀏覽器自動送出表單，POST 到 `ServerReplyURL` | 收得到 | 實測（見下方「實測紀錄」） |
| 物流訂單建立結果 | 我方主機呼叫 `/Express/Create`，結果在同一個 HTTP 回應裡同步回來 | 收得到（只需要對外連 HTTPS 443） | 官方文件「門市訂單建立」；MS6-T3 實測（見第六節） |
| 物流狀態通知 | 綠界主機對我方主機 POST 到建單時的 `ServerReplyURL` | 收不到；而且測試環境本來就不發 | 官方文件「物流狀態通知」「介接注意事項」 |

因此 MS6 的做法：

- MS6-T2 選店：在本機直接走綠界測試地圖。回傳網址可以是本機網址。
- MS6-T3 建單：在本機呼叫測試環境，用同步回應存物流單號。`ServerReplyURL` 仍是必填，帶本機網址即可，只是不會收到通知。
- MS6-T4 狀態：照 SDD 的規定，用標明「測試用」的按鈕推進。測試環境不提供模擬物流狀態通知，所以這不只是本機的限制，部署到公開網址也一樣收不到。

## 一、門市電子地圖

- 測試端點：`https://logistics-stage.ecpay.com.tw/Express/map`（正式：`https://logistics.ecpay.com.tw/Express/map`）。
- 請求：Form POST，由消費者瀏覽器送出。必填欄位：`MerchantID`、`LogisticsType=CVS`、`LogisticsSubType`、`IsCollection`、`ServerReplyURL`。選填：`MerchantTradeNo`、`ExtraData`、`Device`。
- 請求不帶 CheckMacValue，回傳也沒有 CheckMacValue。
- 回傳欄位：`MerchantID`、`MerchantTradeNo`、`LogisticsSubType`、`CVSStoreID`、`CVSStoreName`、`CVSAddress`、`CVSTelephone`、`CVSOutSide`、`ExtraData`。
- 測試環境不會跳出真的地圖，只有固定門市的「確定門市」按鈕。例如全家本島按鈕的門市是 002816（板橋板農店）。
- 官方注意事項：不可放在 iframe 裡；iOS 不要另開新視窗；行動裝置要允許 Cookie。

### 實測紀錄

用 B2C 測試帳號（MerchantID 2000132，`LogisticsSubType=FAMI`）照瀏覽器的順序逐頁請求測試環境：

1. POST `/Express/map`，`ServerReplyURL=http://localhost/storefront/cvs-map-result`。回應是 HTML，參數存進 Cookie `MapInfo` 和 sessionStorage，再由頁面 JavaScript 自動送出表單到 `/Home/Family`。
2. `/Home/Family` 是測試用的全家地圖頁，只有「確定門市」按鈕。按下後，瀏覽器帶著固定門市資料 GET `/cvs/family/cnt/map`。
3. `/cvs/family/cnt/map` 回傳 `<form id="PostForm" action="http://localhost/storefront/cvs-map-result" method="POST">`，裡面放著門市欄位，頁面 JavaScript 自動送出。

第 3 步的表單是瀏覽器送的，不是綠界主機送的，所以回傳網址填本機網址也能收到。把 `ServerReplyURL` 換成 `http://localhost:8000/...` 再試一次，表單 action 一樣保留了 8000 埠。

## 二、門市訂單建立

- 測試端點：`https://logistics-stage.ecpay.com.tw/Express/Create`，由我方主機 Form POST，帶 CheckMacValue（國內物流用 MD5，和金流的 SHA256 不同）。
- 必填欄位：`MerchantID`、`MerchantTradeDate`（`yyyy/MM/dd HH:mm:ss`）、`LogisticsType=CVS`、`LogisticsSubType`、`GoodsAmount`（1～20000）、`SenderName`、`ReceiverName`、`ReceiverCellPhone`、`ReceiverStoreID`、`ServerReplyURL`、`CheckMacValue`。
- 同步回應：成功時是 `1|` 開頭接 `&` 串接的欄位（含 `AllPayLogisticsID`、`CVSPaymentNo`、`RtnCode`、`RtnMsg`、`CheckMacValue`）；失敗時是 `0|` 開頭接錯誤訊息。
- 幕後建單不要填 `ClientReplyURL`。
- 測試門市代碼（官方文件）：全家 006598、7-ELEVEN 131386。
- 姓名不可有數字、表情符號或特殊符號；手機要 10 碼、09 開頭；`GoodsName` 有禁用字元。
- T1 沒有實際呼叫建單 API，因為建單會在綠界測試環境留下一筆物流單。MS6-T3 已實測，結果見第六節。

## 三、物流狀態通知

- 綠界主機 POST 到建單時的 `ServerReplyURL`，帶 CheckMacValue，我方要回純文字 `1|OK`。沒回或回錯會重送：先連續三次，之後隔天再發，從貨態更新日起最多三天。
- 回傳網址必須是合法網域，埠只能是 80 或 443，防火牆要放行綠界連入。本機收不到。
- 官方文件寫明測試環境不提供模擬物流狀態通知。

## 四、測試帳號（物流和金流不同）

- B2C 超商取貨：MerchantID `2000132`，HashKey `5294y06JbISpM5x9`，HashIV `v77hoKGq4kWxNNIS`（綠界公開的測試帳號）。
- 金流用的 3002607 不能拿來打物流 API。B2C 帳號和 C2C 帳號（2000933）也不能混用。

## 五、留給 MS6-T2 實作時確認的風險

MS6-T2 的處理結果：

- 回傳路由沒有改 `bootstrap/app.php` 的 CSRF 例外，而是在 `routes/web.php` 對這條路由拿掉 `StartSession`、`ShareErrorsFromSession`、`PreventRequestForgery`（這版 Laravel 的 web 群組用的 CSRF 中介層是 `PreventRequestForgery`，`ValidateCsrfToken` 是它的子類別，排除子類別無效）。不啟動 session 就不會發新的 session Cookie，消費者原本的 session 不會被蓋掉；測試會檢查回應沒有 session Cookie。
- 對回訂單用每次開地圖時發的 20 碼隨機特店交易編號，暫存在 cache 30 分鐘，用過即丟。
- 用瀏覽器走過完整流程：下單、按選門市、綠界測試地圖按「全家超商-本島確定門市」、回到訂單頁，顯示「全家 板橋板農店（門市代號 002816）」，資料庫存的中文正確。T1 用 curl 看到的亂碼沒有再追，瀏覽器走的流程是正常的。

以下是 T1 當時的推論：

- 選店結果是跨站 POST 進來的，沒有 CSRF token，回傳路由要加進 `bootstrap/app.php` 的 CSRF 例外。
- Session Cookie 是 `SameSite=Lax`，跨站 POST 不會帶 Cookie。所以回傳路由不能靠 session 找訂單，要用 `MerchantTradeNo` 對回訂單。另外要確認這個請求不會讓 Laravel 發一個新的 session Cookie，把消費者原本的登入或購物車蓋掉。
- `ExtraData` 在最後一頁是由 JavaScript 從 sessionStorage 補上的，不能保證每個瀏覽器都會回傳。對回訂單用 `MerchantTradeNo`，不要用 `ExtraData`。
- 選店結果沒有檢查碼，消費者可以自己改門市欄位。建單時綠界會拒絕不存在的門市代碼，但門市名稱是顯示用的，不能當作已驗證的資料。
- 用 curl 模擬時，最後一頁的門市名稱與地址是亂碼。可能是測試頁編碼的問題，也可能是 curl 送出的編碼和瀏覽器不同。T2 要用真瀏覽器確認收到的中文是否正常。
- 選店回傳的 `CVSStoreID` 欄位長度是 9 碼，建單參數 `ReceiverStoreID` 上限是 6 碼，存的時候要注意長度。

## 六、MS6-T3 建單實測

- 後台「物流」頁對已選門市的訂單按「建立物流單（綠界測試環境）」，由我方主機呼叫測試環境 `/Express/Create`。
- 實測：T2 選的全家板橋板農店（002816）可以直接建單，不一定要用官方文件列的測試門市 006598。綠界回 `1|...`，回應的 CheckMacValue 用 MD5 驗證通過，存下 `AllPayLogisticsID` 當物流單號，狀態改成「已建立物流單」。
- 已有物流單號的訂單不會再送建單請求，後台按鈕也會隱藏；消費者端的重新選門市按鈕同樣隱藏。
- 失敗處理：`0|訊息`、回應檢查碼不符、回應的特店交易編號不符、連線失敗，都不存單號，只在後台顯示錯誤並寫 log。這幾種情況用假回應的測試涵蓋，沒有對測試環境逐一觸發。
- 建單時的 `ServerReplyURL` 帶本機網址，綠界測試環境不會發狀態通知，所以沒有接收通知的路由。物流狀態在 MS6-T4 用「測試用」按鈕推進。

## 七、MS6-T4 物流狀態（測試用按鈕）

- 狀態只能單向往下一步：已選門市 → 已建立物流單（真的呼叫綠界）→ 配送中 → 已到店 → 已取貨。建單之後的三步由後台物流頁每一列的「【測試用】改為「…」」按鈕推進，只改本機資料庫，不呼叫綠界。
- 這三個狀態是本專案自己定義的模擬狀態，不是綠界貨態代碼（RtnCode）。
- 訂單出貨狀態跟著同步：改為配送中時，訂單出貨狀態改成「已出貨」；改為已取貨時，改成「已送達」。訂單主狀態不動。
- 表單帶著畫面上看到的目前狀態送出，和資料庫不同就不推進，避免連按兩次跳兩關。
- 用瀏覽器在開發環境把一筆已建單的訂單從「已建立物流單」一路推到「已取貨」，訂單列表的出貨欄顯示「已送達」。

## 資料來源

- 綠界物流整合 API 技術文件：門市電子地圖（developers.ecpay.com.tw/8795.md）、門市訂單建立（/8809.md）、物流狀態通知（/7420.md）、介接注意事項（/7400.md）。
- 實測：2026-12-15 對 `logistics-stage.ecpay.com.tw` 的門市電子地圖流程逐頁請求，結果如第一節。
