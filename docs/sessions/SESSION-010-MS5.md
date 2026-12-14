# 交接清單 SESSION-010

## 基本資訊
- 里程碑：MS5
- 日期：2026-12-15
- 觸發原因：用量門檻

## 本 session 完成
- MS5-T1：database/mock-data/ 新增蝦皮、momo 模擬訂單檔（mock-shopee-orders.csv、mock-momo-orders.csv）、含錯誤列的 mock-shopee-orders-with-errors.csv 與 README.md；檢查測試 tests/Feature/Import/MockDataFilesTest.php 2 支（65d5fd4）
- MS5-T2：app/Services/Channels/ 新增 ChannelImporter 介面、CsvChannelImporter 共用流程、ShopeeImporter、MomoImporter，轉成統一 Order 並以 InventoryService::reserve 扣共用庫存；測試 tests/Feature/Import/ChannelImporterTest.php 8 支（47f5a56）
- MS5-T3：import_batches migration、ImportBatch model、Admin\ImportController 與 resources/views/admin/imports/index.blade.php，取代 imports 占位頁；測試 tests/Feature/Import/ImportPageTest.php；瀏覽器以老闆帳號上傳蝦皮模擬檔兩次，第二次全部略過、庫存只扣一次（b55822d）

## 目前狀態
- 測試：通過（`docker compose exec -T laravel.test php artisan test`：152 passed）
- 最後 commit：b55822d（MS5-T3，main 分支，本機，未 push）；本交接清單在其後另一個 commit
- 半改檔案：無

## 未完成與下一步
- 下一個任務：MS5-T4
- 第一個動作：確認 `docker compose ps` 三個服務都在跑，跑 `docker compose exec -T laravel.test php artisan test` 確認 152 passed；接著在 tests/Feature/Import/ 新增「同一份檔案匯入兩次不產生重複訂單」的測試（訂單數、庫存、庫存異動筆數第二次前後不變，第二筆 ImportBatch 全數失敗），再到 README.md 標明蝦皮、momo 為模擬，最後跑 MS5-A1 `docker compose exec laravel.test php artisan test --filter=Import`

## 決策紀錄
- 觸發交接的依據是代理指標：本 session 讀過或改過的檔案超過 25 個；交接時停在 MS5-T3 檢查點
- 模擬訂單檔用 CSV，蝦皮與 momo 的欄位名稱、日期格式刻意不同；檔名以 `mock-` 開頭，每列「資料來源」欄寫「模擬資料」，訂單號以 MOCK-SP-、MOCK-MM- 開頭（避開示範資料的 SHOPEE、MOMO 加 8 碼數字），電話 0900- 開頭，信箱用 example.com
- 匯入以「訂單」計筆數，不是檔案列數；個別訂單失敗不影響其他訂單，失敗原因寫明列號與通路訂單號
- 重複匯入的訂單算「失敗」並寫「這張訂單已經匯入過，略過不重複建立」，因為 import_batches 只有 succeeded、failed 兩個計數欄位
- 不重複匯入有兩道防線：先查「通路＋通路訂單號」；同時匯入時靠 orders 既有的唯一索引，接住 UniqueConstraintViolationException 後交易回滾，不會再扣庫存。InventoryService 沒有改動
- 匯入訂單的單價用檔案裡的通路成交價（平台活動價可能不同於本系統商品價），payment_status 為 paid（平台收款，和 DemoOrderSeeder 一致），created_at 是匯入時間，檔案裡的平台下單日期沒有存
- 匯入訂單的 order_no 和官網同格式（MO＋年月日時分秒＋4 位亂數），在 CsvChannelImporter 自己產生並確認不重複；WebsiteOrderService 不在 MS5 範圍，沒有抽共用
- `ChannelImporter::import(path, filename)` 回傳 ImportBatch（對齊 SDD）；T2 曾用的 ImportResult 已在 T3 刪除。整份檔案被拒（空檔、欄位不符）也留一筆紀錄
- 範圍外變更（使用者同意）：tests/Feature/Permission/ 的 helpers.php、AdminRouteGuardTest、AdminMenuTest。adminRouteAbilities 加 `getOnly` 參數，實打 200/403 與選單比對只看 GET 路由，「每條路由都掛 can」仍涵蓋 POST。之後 MS6 等的 POST 路由可沿用
- 上傳限 CSV、2 MB，POST 另加 throttle:10,1
- 施工紀錄規定沿用：每完成一個任務（檢查點），把實際指令追加到 `../dev-notes/build-log.md`（專案資料夾的上一層，不進 git）。本 session 已寫 MS5-T1、T2、T3
- .env 被使用者的權限設定 deny，需要改時由 AI 在專案上一層的 dev-notes 寫說明檔，使用者自己加；.env.example 由 AI 用編輯工具修改（沿用，本 session 沒動到）
- push 由使用者自己執行，AI 只列指令：`git push origin main`
- 寫進專案的說明一律用通用說法，不寫本機路徑、磁碟槽、個人電腦狀況
- 角色權限對照仍待使用者確認（同 SESSION-004）

## 已知問題與風險
- MS4-A2（綠界測試卡付款到付款完成頁）仍待使用者手動驗收
- 開發資料庫現在多了 5 張模擬蝦皮訂單（MOCK-SP-0001～0005）與 2 筆匯入紀錄，庫存已依訂單扣除；demo 前要重灌假資料，動手前先問使用者
- 後台畫面上的時間看起來是 UTC（匯入紀錄顯示的日期比本地日期早），金流紀錄頁等既有頁面同樣如此；要不要改 app timezone 先問使用者
- 匯入 CSV 只處理 UTF-8（含 BOM）；Excel 另存成 Big5 的檔案會讀成亂碼，目前沒有偵測編碼
- 測試裡的全域 helper 新增：MockDataFilesTest（mockDataCsvFiles、mockDataRows）、ChannelImporterTest（importerProducts、importerMockFile、importerTempCsv、importerStocks）、ImportPageTest（importPageUpload）；舊的見 SESSION-009，新測試檔不要用同名函式
- 瀏覽器內建面板無法操作檔案選擇對話框；實測上傳時用 JS 以 DataTransfer 把檔案放進 file input，再按畫面上的按鈕
- 付款失敗或逾時未付的訂單不會回補庫存，PLAN 沒有這個任務；要不要做、放哪個里程碑先問使用者
- 後台庫存頁（admin.inventory）仍是占位 closure
- 沿用尚未處理：403 頁是 Laravel 預設英文；以 root 跑 artisan 時 storage 擁有者是 root（`docker compose exec -T laravel.test chown -R sail:sail storage`）；README 的本機啟動沒從乾淨 clone 跑過；Vite 警告缺少選用套件 fontaine；config.platform.php 修補版號待 MS9 確認
- 在 Git Bash 執行 docker 指令時，別用 `| tail` 判斷成敗，要看 `${PIPESTATUS[0]}`；對 docker exec 傳 `/tmp/...` 要先 `export MSYS_NO_PATHCONV=1`；用 python 改寫檔案時要加 `newline='\n'`

## 新視窗開場提示
```text
請依專案規則檔的施工協議開工。先讀 docs/progress.json，再讀交接清單 docs/sessions/SESSION-010-MS5.md，接著讀 docs/PLAN.md 的 MS5，複述本 session 目標後再動手。本 session 從 MS5-T4 開始，MS5-T1 到 T3 已完成。.env 被權限設定擋住，需要改 .env 時寫說明檔到 ../dev-notes/ 請使用者自己加；.env.example 由 AI 用編輯工具修改。每完成一個任務都要照交接清單「決策紀錄」的規定，把實際指令追加到 ../dev-notes/build-log.md（專案資料夾的上一層）。寫進專案的說明一律用通用說法，push 由使用者自己執行，AI 只列指令。
```
