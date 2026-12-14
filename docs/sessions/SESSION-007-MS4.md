# 交接清單 SESSION-007

## 基本資訊
- 里程碑：MS4
- 日期：2026-12-14
- 觸發原因：用量門檻

## 本 session 完成
- MS4-T2：綠界測試環境送單與 CheckMacValue。`app/Services/Payment/CheckMacValue`（產生與驗證，SHA256）、`EcpayCheckoutService::start()`（開一筆 pending 金流紀錄並產生送綠界的表單欄位）、`PaymentNotAllowedException`；`payment_transactions` migration 與 `PaymentTransaction` model；`Storefront\PaymentController`、`storefront/pay.blade.php`、訂單頁付款按鈕；POST /shop/orders/{order_no}/payments；config/services.php 的 ecpay 區塊；.env.example 四個 ECPAY_ 欄位。測試 tests/Feature/Payment/CheckMacValueTest.php 9 支、EcpayCheckoutTest.php 7 支；瀏覽器實測走到綠界測試環境付款頁，檢查碼被接受（302c50d）

## 目前狀態
- 測試：通過（`docker compose exec -T laravel.test php artisan test`：98 passed）
- 最後 commit：302c50d（MS4-T2，main 分支，本機，未 push）；本交接清單在其後另一個 commit
- 半改檔案：無
- 交接依據：代理指標「讀過或改過的檔案超過 25 個」成立，且剛好停在 MS4-T2 檢查點

## 未完成與下一步
- 下一個任務：MS4-T3
- 第一個動作：確認 `docker compose ps` 三個服務都在跑，跑 `docker compose exec -T laravel.test php artisan test` 確認 98 passed；接著讀 `app/Services/Payment/EcpayCheckoutService.php` 與 `CheckMacValue.php`，查綠界付款結果通知（ReturnURL）的欄位規格（可用 ecpay skill，寫程式前照 skill 規定讀官網最新規格），在 `PaymentController::NOTIFY_PATH`（/payments/ecpay/notify）做付款通知端點，並在 bootstrap/app.php 排除 CSRF

## 決策紀錄
- 不裝綠界 PHP SDK，自己實作檢查碼（`CheckMacValue`），理由是 composer.json 不在 MS4 範圍、裝套件等於改技術棧；用綠界公開測試向量驗證
- 公開測試向量沒有 `! * ( )`，拿掉 .NET 字元還原時向量照樣全過；已補一支手寫編碼字串的測試，改壞會失敗
- 送單時就建一筆 payment_transactions（status pending、received_at 空），付款通知（T3）以 merchant_trade_no 找回這筆，比對金額後更新
- merchant_trade_no＝訂單編號 18 碼＋2 碼次數（01～99），共 20 碼；綠界交易編號永久不能重複，消費者關掉付款頁再按付款會開新的一筆。次數用鎖住訂單列後計數
- SDD 的 payment_transactions 沒有綠界交易編號（TradeNo）欄位；T3 要求「綠界交易編號唯一」，T3 需要另加 migration 新增欄位與唯一索引
- MerchantTradeDate 用台灣時間（`now('Asia/Taipei')`），專案時區是 UTC
- ChoosePayment 固定 Credit；ItemName 為「名稱 x 數量」以 # 連接，名稱裡的 # 換成全形，截到 200 字
- 付款後導回用 ClientBackURL（簽章訂單頁），不用 OrderResultURL，避免多一個瀏覽器 POST 回本站、要排除 CSRF 的端點
- ReturnURL 用 `url(PaymentController::NOTIFY_PATH)`，跟著當下請求的網址，不依賴 APP_URL
- 付款按鈕路由掛 signed 與 throttle:10,1；非官網訂單回 404，已付款訂單導回訂單頁顯示原因
- config/services.php 的金鑰不給預設值；缺值時送單直接丟例外，不送出沒有檢查碼的表單
- .env 被使用者的權限設定 deny，AI 讀不到也改不了；改由 AI 在專案上一層的 dev-notes 寫說明檔，使用者自己把四行加進 .env 並清設定快取（使用者同意）
- 開發資料庫已跑 migrate 建 payment_transactions（只加表）
- .env.example 由 AI 用編輯工具修改（使用者同意）
- 施工紀錄規定沿用：每完成一個任務（檢查點），把實際指令追加到 `../dev-notes/build-log.md`（專案資料夾的上一層，不進 git）。本 session 已寫 MS4-T2
- push 由使用者自己執行，AI 只列指令：`git push origin main`
- 寫進專案的說明一律用通用說法，不寫本機路徑、磁碟槽、個人電腦狀況
- 角色權限對照仍待使用者確認（同 SESSION-004）

## 已知問題與風險
- 綠界只送 80、443 port 的付款通知，本機收不到；T3 只能靠自動化測試模擬通知，真的通知要等 MS9 上線
- 送 ChoosePayment=Credit，綠界測試付款頁仍列出 Apple Pay、iPASS MONEY、街口支付、綠界Pay；官方文件只說信用卡會同步顯示 Apple Pay，其餘原因未查證。T3 處理通知時以回傳的 PaymentType 為準，不要假設一定是信用卡
- APP_URL 的 port 和實際服務不一致：在 tinker 產生簽章網址時要先 `URL::forceRootUrl('http://localhost')`，否則簽章對不上
- 開發資料庫有一張實測訂單 MO2612141353395463（未付款），payment_transactions 有兩筆 pending（尾碼 01、02）
- 瀏覽器面板曾在跳轉到綠界時被關掉，重開後要重新取得簽章網址
- InventoryService::reserve 沒有防重複呼叫；付款通知流程不要再呼叫 reserve
- 付款失敗或逾時未付的訂單不會回補庫存，PLAN 沒有這個任務；要不要做、放哪個里程碑先問使用者
- 後台庫存頁（admin.inventory）、金流紀錄頁（admin.payments，T4 要換掉）仍是占位 closure
- 開發資料庫的限量商品 LTD-001 庫存 0；demo 前要重灌假資料，動手前先問使用者
- 沿用尚未處理：403 頁是 Laravel 預設英文；以 root 跑 artisan 時 storage 擁有者是 root（`docker compose exec -T laravel.test chown -R sail:sail storage`）；README 的本機啟動沒從乾淨 clone 跑過；Vite 警告缺少選用套件 fontaine；config.platform.php 修補版號待 MS9 確認
- 在 Git Bash 執行 docker 指令時，別用 `| tail` 判斷成敗，要看 `${PIPESTATUS[0]}`；用 python 改寫檔案時要加 `newline='\n'`

## 新視窗開場提示
```text
請依專案規則檔的施工協議開工。先讀 docs/progress.json，再讀交接清單 docs/sessions/SESSION-007-MS4.md，接著讀 docs/PLAN.md 的 MS4，複述本 session 目標後再動手。本 session 從 MS4-T3 開始，MS4-T1、T2 已完成。.env 被權限設定擋住，需要改 .env 時寫說明檔到 ../dev-notes/ 請使用者自己加；.env.example 由 AI 用編輯工具修改。每完成一個任務都要照交接清單「決策紀錄」的規定，把實際指令追加到 ../dev-notes/build-log.md（專案資料夾的上一層）。寫進專案的說明一律用通用說法，push 由使用者自己執行，AI 只列指令。
```
