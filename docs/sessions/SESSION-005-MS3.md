# 交接清單 SESSION-005

## 基本資訊
- 里程碑：MS3
- 日期：2026-12-14
- 觸發原因：里程碑完成

## 本 session 完成
- MS3-T1：一支 migration 建 products、orders、order_items、stock_movements；四個 Model、三個 factory；DemoOrderSeeder 建 8 個商品與 30 張訂單（三通路輪流各 10 張），加進 DatabaseSeeder；tests/Feature/Orders/OrderSchemaTest.php 6 支（e871c56）
- MS3-T2：app/Services/Inventory/InventoryService::reserve(Order) 與 InsufficientStockException；tests/Feature/Inventory/InventoryServiceTest.php 5 支（1a6ac4d）
- MS3-T3：OrderPolicy::viewAny、Admin\OrderController::index、resources/views/admin/orders/index.blade.php，orders 路由從占位清單換成 Controller（can:orders.view 保留、路由名稱不變）；tests/Feature/Orders/OrderListTest.php 13 支；瀏覽器實測老闆帳號切換通路篩選（4651071）
- MS3-T4：tests/Feature/Inventory/OversellTest.php 加子程序 fixtures/reserve-order.php，兩個真的 PHP 程序同時搶最後一件，只有一張成功（e966813）
- MS3 驗收：MS3-A1 `docker compose exec -T laravel.test php artisan test --filter=Oversell` 1 passed；MS3-A2 已用老闆 demo 帳號在瀏覽器打開 /admin/orders，通路選蝦皮後只剩蝦皮的 10 筆

## 目前狀態
- 測試：通過（`docker compose exec -T laravel.test php artisan test`：68 passed，368 assertions）
- 最後 commit：e966813（MS3-T4，main 分支，本機，未 push）；本交接清單與 progress.json 的里程碑狀態在其後另一個 commit
- 半改檔案：無

## 未完成與下一步
- 下一個任務：里程碑完成
- 第一個動作：確認 `docker compose ps` 三個服務都在跑（沒跑就 `docker compose up -d`，等 mysql 變 healthy），跑 `docker compose exec -T laravel.test php artisan test` 確認 68 passed；接著讀 docs/PLAN.md 的 MS4 與 docs/SDD.md 的介面契約、資料模型（payment_transactions），開始 MS4-T1：官網下單頁，建單並呼叫 InventoryService::reserve 扣庫存

## 決策紀錄
- 狀態代號用字串欄位加 Order 常數（CHANNELS、STATUSES、PAYMENT_STATUSES、SHIPPING_STATUSES），不用 MySQL ENUM，也沒有另開 app/Enums（不在範圍內）。通路 website、shopee、momo；訂單狀態 pending、processing、shipped、completed、cancelled；付款 unpaid、paid、failed；出貨 pending、shipped、delivered。之後的里程碑要加狀態，改 Order 常數即可
- 金額一律用新台幣整數元（unsigned integer），不存小數
- products.stock 用 unsigned，在資料庫層擋負庫存；stock 不放 Product 的 Fillable，只能經 InventoryService 或 factory 狀態設定
- orders 的 (channel, channel_order_no) 唯一索引：官網訂單 channel_order_no 是 NULL，MySQL 唯一索引允許多個 NULL，MS5 匯入靠這個擋重複
- order_items、stock_movements 的 product_id 用 restrictOnDelete；stock_movements.order_id 用 nullOnDelete
- InventoryService 先把同一商品的品項數量加總，用一條 `whereIn ... orderBy('id') ... lockForUpdate()` 依 id 由小到大上鎖，全部檢查完才扣，任一不夠就丟例外、交易回滾
- DemoOrderSeeder 沒有經過 InventoryService，而是直接寫期初庫存異動、再依訂單扣（已取消不扣），維持「stock 等於庫存異動總和」，有測試檢查。已有商品就整支跳過；限量商品 LTD-001 庫存 1 件且不出現在假訂單，留給 demo 搶最後一件
- 訂單列表的篩選值只接受常數裡的代號，空字串、陣列、不認得的值都當作沒篩選，不回錯誤；Controller 除了路由的 can，也呼叫 `Gate::authorize('viewAny', Order::class)` 經過 OrderPolicy
- 超賣測試寫法（SDD 待確認問題的決定）：開兩個真的 PHP 子程序，測試先用自己的連線鎖住商品列，兩個子程序都報 ready 後再握 800 毫秒才放鎖。資料庫帳號沒有 PROCESS 權限，查不了 information_schema.innodb_trx，改由子程序回報在 reserve() 裡的等待時間（斷言至少 400 毫秒）來證明兩邊確實同時排隊
- OversellTest 用 DatabaseTruncation（子程序要看得到已 commit 的資料），結束時清掉四張表；其他測試照舊用 RefreshDatabase
- 做過「故意改壞」驗證：拿掉唯一索引、拿掉同商品加總、拿掉通路篩選、拿掉 lockForUpdate，對應測試都會失敗，還原後全部通過。拿掉鎖時，第二筆是被 unsigned 欄位擋下（SQLSTATE 22003），結果是 error 不是 insufficient
- 施工紀錄規定沿用：每完成一個任務（檢查點），把實際指令追加到 `../dev-notes/build-log.md`（專案資料夾的上一層，不進 git）。本 session 已寫 MS3-T1 到 T4
- push 由使用者自己執行，AI 只列指令：`git push origin main`
- 寫進專案的說明一律用通用說法，不寫本機路徑、磁碟槽、個人電腦狀況
- 角色權限對照仍待使用者確認（同 SESSION-004）

## 已知問題與風險
- InventoryService::reserve 沒有防重複呼叫：同一張訂單呼叫兩次會扣兩次。MS4 建單時要在同一個交易裡只呼叫一次；付款通知流程不要再呼叫 reserve
- 後台庫存頁（admin.inventory）仍是占位 closure，PLAN 的 MS3 任務沒有包含庫存頁，本 session 沒做；要放在哪個里程碑先問使用者
- 訂單列表沒有訂單明細頁，也還沒有修改訂單狀態的功能；OrderPolicy 目前只有 viewAny
- 開發資料庫已用 `php artisan migrate` 加 `db:seed --class=DemoOrderSeeder` 灌入假資料，沒有跑 migrate:fresh
- 開工時容器可能停在 Exited；先 `docker compose up -d`
- AI 工具的防護設定會擋下內容提到 .env 的終端機指令（.env.example 也算）；MS4 要改 .env.example 時，先問使用者要怎麼處理
- 用 python 改寫檔案時，Windows 預設會寫成 CRLF；要加 `newline='\n'` 或 `newline=''`
- 瀏覽器實測前要先 `docker compose exec -T laravel.test npm run dev`；自動化登入時，送出後要等待再換頁，不然 POST /login 會被中斷
- 沿用 SESSION-004 尚未處理：403 頁是 Laravel 預設英文；以 root 跑 artisan 時 storage 擁有者是 root（`docker compose exec -T laravel.test chown -R sail:sail storage`）；APP_URL 與實際服務的 port 不一致；README 的本機啟動沒從乾淨 clone 跑過；Vite 警告缺少選用套件 fontaine；config.platform.php 修補版號待 MS9 確認
- 在 Git Bash 執行 docker 指令時，別用 `| tail` 判斷成敗，要看 `${PIPESTATUS[0]}`

## 新視窗開場提示
```text
請依專案規則檔的施工協議開工。先讀 docs/progress.json，再讀交接清單 docs/sessions/SESSION-005-MS3.md，接著讀 docs/PLAN.md 的 MS4，複述本 session 目標後再動手。本 session 從 MS4-T1 開始，MS3 已全部完成。每完成一個任務都要照交接清單「決策紀錄」的規定，把實際指令追加到 ../dev-notes/build-log.md（專案資料夾的上一層）。寫進專案的說明一律用通用說法，push 由使用者自己執行，AI 只列指令。
```
