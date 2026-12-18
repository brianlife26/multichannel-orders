# 交接清單 SESSION-019

## 基本資訊
- 里程碑：MS9
- 日期：2026-12-19
- 觸發原因：用量門檻

## 本 session 完成
- MS9-T1：新增 `php artisan demo:reset`，只有 APP_ENV=demo 時才執行 `migrate:fresh --seed --force`，其他環境拒絕執行並回非 0 退出碼；routes/console.php 登記每天台北時間 04:00 執行，用 environments(['demo']) 限定只在 demo 環境；DemoOrderSeeder 改成不用 factory 和 Faker，改用固定種子的 Randomizer，每天重設出來的內容都一樣；.env.example 在 APP_ENV 那行加說明；新增 tests/Feature/Demo/DemoResetTest.php，共 6 項（f6c9d19）。三組 demo 帳號沿用 MS2 的 DemoUserSeeder，沒有改。

## 目前狀態
- 測試：通過（`docker compose exec -T laravel.test php artisan test tests/Feature/Demo`：6 passed，54 assertions；全套 301 passed，1495 assertions，約 255 秒）
- 交接時機：讀過或改過的檔案超過 25 個（代理指標），而且剛好停在 MS9-T1 檢查點
- 最後 commit：f6c9d19（MS9-T1，main 分支，本機，未 push；origin/main 在 00b97c5）；本交接清單在其後另一個 commit
- 半改檔案：無

## 未完成與下一步
- 下一個任務：MS9-T2
- 第一個動作：先請使用者 push（`git push origin main`），然後用 `docker compose ps` 確認 mysql 的 PORTS 是 `0.0.0.0:33067->3306/tcp`，再用 `docker compose exec -T laravel.test getent hosts mysql` 確認有印出 IP。接著讀 scripts/（可能還不存在）、package.json、composer.json 的 scripts 段，複述 MS9-T2 打包腳本的做法後再動手：先 composer install --no-dev、npm run build，產生的 zip 要含 vendor/ 和 public/build/，不含 .env、node_modules/、.git/、tests/

## 決策紀錄
- Faker 在 require-dev，打包時用 --no-dev 安裝，主機上沒有 Faker。使用者選 A：改寫 DemoOrderSeeder，不用 factory 和 Faker，composer.json 不動。tests/Feature/Demo/DemoResetTest.php 有一項靜態檢查：database/seeders/ 底下只要出現 `fake(`、`::factory(`、`Faker\` 就失敗
- 安全閥從原本設計的 DEMO_RESET_ENABLED 改成 APP_ENV=demo，使用者同意。原因：要乾淨地讀 DEMO_RESET_ENABLED 得改 config/，不在範圍內；在指令裡直接呼叫 env() 的話，一跑 config:cache 就會讀到 null。所以 demo 站的 .env 要設 APP_ENV=demo（T3 寫 DEPLOY.md 時要寫進去）。專案程式沒有任何地方判斷 production，改用 demo 環境不影響其他功能
- 使用者同意新增 tests/Feature/Demo/。這個目錄不在 MS9 的 files_in_scope 裡
- demo:reset 會真的跑 migrate:fresh，所以 DemoResetTest 不用 RefreshDatabase（MySQL 刪表會自動 commit，交易包不住），改成每個測試前後各跑一次 migrate:fresh。代價是每項 7～18 秒，全套多了約 80 秒
- 登入測試在重設完之後，要把 `$this->app['env']` 切回 testing。Laravel 只在 testing 環境跳過 CSRF 檢查，留在 demo 環境送登入表單會回 419
- 反向檢查共 7 處，改壞後對應的測試全部失敗。這次用 scratchpad 的備份還原，沒有用 git checkout，因為改動還沒 commit
- 本機的 mysql 容器連不上：另一個專案的容器占用了本機 3306 埠，本專案的 mysql 容器綁不到埠，連內部網路都沒接上。使用者在 .env 加了 `FORWARD_DB_PORT=33067`，AI 再跑 `docker compose up -d mysql` 重建容器（資料在 volume 裡沒有丟）。說明寫在專案上一層的 dev-notes/mysql-port-conflict.md
- 施工紀錄規定沿用：每完成一個任務（檢查點），把實際指令追加到 `../dev-notes/build-log.md`（專案資料夾的上一層，不進 git）。本 session 已寫 MS9-T1；要用編輯工具寫入，而且寫入前要先讀過該檔
- .env 被使用者的權限設定 deny，hook 也會擋下任何提到 .env 的 Bash 指令；需要改時由 AI 在專案上一層的 dev-notes 寫說明檔，使用者自己加；.env.example 由 AI 用編輯工具修改
- push 由使用者自己執行，AI 只列指令：`git push origin main`
- 寫進專案的說明一律用通用說法，不寫本機路徑、磁碟槽、個人電腦狀況
- 角色權限對照仍待使用者確認（同 SESSION-004）
- LINE 收件人姓名遮罩：四個字以上要不要只放一個「○」，使用者還沒表示意見（同 SESSION-015）

## 已知問題與風險
- demo:reset 會連 sessions、cache 等資料表一起清掉（要看 driver 設定），重設的那一刻線上的使用者會被登出。登入限流記錄放在 cache，要是 cache driver 是 file，重設不會清掉
- `schedule:list` 在 local 也會列出 demo:reset，顯示的是 UTC 時間 `0 20 * * *`。實際執行時會依 environments 篩選，只在 demo 環境跑
- 主機的 Cron 要掛「每分鐘跑 schedule:run」還是「每天直接跑 demo:reset」，還沒決定，留到 T3 寫 DEPLOY.md 時定。重設要等主機上真的跑過才算驗收（T5）
- 改寫後的 DemoOrderSeeder 每次產生的內容都一樣，只有下單時間跟著當天往前推。開發資料庫還是舊的假資料（38 張訂單），要重灌得跑 migrate:fresh --seed，跑之前要先問使用者
- 測試裡的全域名稱（新測試不要重名）：本 session 新增 demoResetSnapshot()。沿用：ReportPageTest 的 reportOrder()、reportCell()、reportListedOrderTotal()、reportCellLink()；ErpExportTest 的 exportOrder()、exportCsvRows()；LOW_STOCK_NOTIFY_TO、lowStockOrderWith()、orderWith()、TRIGGER_HASH_KEY、TRIGGER_HASH_IV、triggerNotification()、triggerLogs()、listedNotificationLogIds()、FakeNotificationChannel、OrderListTest 的 listedOrderNos()
- 測試環境開著除錯模式時，HTML 錯誤頁（405，可能也包括 404、500）一次要四十秒左右，原因還沒追
- 從 Windows 直接連開發資料庫要改用 127.0.0.1:33067；其他使用 3306 的專案容器不受影響
- 沿用 SESSION-016～018 尚未處理：MS8-A2、MS7-A2、MS6-A2、MS4-A2 待使用者手動驗收；低庫存提醒真實環境驗證（會真的推 LINE）；ERP 匯出還沒用 Excel 打開、也還沒匯入 ERP；匯出整段期間一次組字串回傳；後台時間顯示 UTC；低庫存只掛在 InventoryService::reserve()；補貨沒有入口；橫幅每頁多一次查詢；通知同步送出會拖慢請求；信件主旨用 APP_NAME；蝦皮、momo 訂單多半沒有 Email；未付款訂單也能建物流單；本機 Vite 開發伺服器沒開；選店門市代號長度；.env.example 的 APP_URL 是 8000 埠；物流 MD5 與金流 SHA256 檢查碼沒有共用；CSV 匯入只吃 UTF-8；付款失敗不回補庫存；後台庫存頁仍是占位；403 頁是英文；storage 擁有者是 root 時要 chown；README 的本機啟動步驟沒從乾淨 clone 跑過；Vite 缺 fontaine 警告；config.platform.php 修補版號待 MS9；demo 寄信用 SMTP 還是 sendmail 待 MS9 決定（SDD 未決事項）
- 在 Git Bash 執行 docker 指令時，別用 `| tail` 判斷成敗，要看 `${PIPESTATUS[0]}`；全套測試約 4 分 15 秒，工具逾時要拉長，或丟到背景跑；對 docker exec 傳 `/tmp/...` 要先 `export MSYS_NO_PATHCONV=1`；用 python 改寫檔案時要加 `newline='\n'`；artisan test 的輸出有顏色控制碼，要先用 `sed 's/\x1b\[[0-9;]*m//g'` 刪掉再 grep

## 新視窗開場提示
```text
請依專案規則檔的施工協議開工。先讀 docs/progress.json，再讀交接清單 docs/sessions/SESSION-019-MS9.md，接著讀 docs/PLAN.md 的 MS9，複述本 session 目標後再動手。MS9-T1 已完成，本 session 從 MS9-T2（本機打包腳本，產生上傳用的 zip）開始。.env 被權限設定擋住，需要改 .env 時寫說明檔到 ../dev-notes/ 請使用者自己加；.env.example 由 AI 用編輯工具修改。每完成一個任務都要照交接清單「決策紀錄」的規定，把實際指令追加到 ../dev-notes/build-log.md（專案資料夾的上一層）。寫進專案的說明一律用通用說法，push 由使用者自己執行，AI 只列指令。
```
