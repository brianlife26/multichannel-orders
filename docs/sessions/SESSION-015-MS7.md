# 交接清單 SESSION-015

## 基本資訊
- 里程碑：MS7
- 日期：2026-12-15
- 觸發原因：用量門檻

## 本 session 完成
- （觸發說明：代理指標「本 session 讀過或改過的檔案超過 25 個」成立，停在 MS7-T4 檢查點）
- MS7-T4：付款完成、出貨（推進到配送中）時，在交易提交後呼叫 Notifier；後台 /admin/notifications 由占位頁換成通知紀錄列表（可依事件、管道、狀態、訂單編號篩選）；LINE 訊息收件人姓名遮罩；phpunit.xml 清空 LINE 環境變數，讓測試不會推真的 LINE（8c3dc62）

## 目前狀態
- 測試：通過（MS7-A1 `docker compose exec -T laravel.test php artisan test --filter=Notification`：38 passed；全套 `docker compose exec -T laravel.test php artisan test`：232 passed，1125 assertions，約 134 秒）
- 最後 commit：8c3dc62（MS7-T4，main 分支，本機，未 push）；本交接清單在其後另一個 commit
- 半改檔案：無

## 未完成與下一步
- 下一個任務：MS7-T5
- 第一個動作：先用 `docker compose ps` 確認三個服務都在跑，再讀 app/Services/Inventory/ 與 SDD 的 F14 低庫存提醒，找出庫存在哪裡被扣減、門檻放在哪裡。Notifier::send 目前只接受 Order，低庫存提醒不屬於任何訂單，要先決定怎麼送（例如讓 Notifier 多一個不帶訂單的方法，notification_logs.order_id 已經可以是 null），這個決定動手前先問使用者

## 決策紀錄
- 使用者決定：MS7-T4 觸發點採「直接呼叫」，範圍外只動 app/Services/Payment/EcpayNotificationService.php 和 app/Services/Logistics/ShipmentStatusService.php，兩支都用 DB::afterCommit 呼叫 Notifier，交易提交後才送
- 付款只在「訂單原本不是 paid、這次改成 paid」的分支通知；重複的綠界通知、已付款又收到另一筆成功通知、付款失敗都不通知。出貨只在物流狀態推進到 in_transit 時通知，之後的已到店、已取貨不通知
- 使用者確認：LINE 只推給店家自己（services.line.notify_to），客人只寄 Email
- LINE 收件人姓名遮罩：LineChannel::maskName() 保留第一個字和最後一個字，中間每個字換成「○」（歐陽小明 → 歐○○明）。四個字以上要不要改成只放一個「○」，使用者還沒表示意見
- 使用者決定：phpunit.xml（範圍外）加 LINE_CHANNEL_ACCESS_TOKEN、LINE_NOTIFY_TO 兩行空值。原因是本機 .env 已經填了真的 LINE 設定，EcpayNotifyTest、PaymentIdempotencyTest 沒擋對外請求，會真的推 LINE。NotificationTestEnvironmentTest 用來確認這兩行還在
- 通知紀錄頁的管道名稱放在 NotificationController::CHANNELS（mail、line）
- 施工紀錄規定沿用：每完成一個任務（檢查點），把實際指令追加到 `../dev-notes/build-log.md`（專案資料夾的上一層，不進 git）。本 session 已寫 MS7-T4。Bash 指令內容含有 .env 字樣會被 hook 擋下，追加 build-log 時改用編輯工具
- .env 被使用者的權限設定 deny；需要改時由 AI 在專案上一層的 dev-notes 寫說明檔，使用者自己加；.env.example 由 AI 用編輯工具修改
- push 由使用者自己執行，AI 只列指令：`git push origin main`
- 寫進專案的說明一律用通用說法，不寫本機路徑、磁碟槽、個人電腦狀況
- 角色權限對照仍待使用者確認（同 SESSION-004）

## 已知問題與風險
- 修 phpunit.xml 之前跑過一次全套測試，那次很可能已經真的推了幾則 LINE 到使用者的 LINE（訂單號是測試用的 MO26121…），也用掉了一些推播額度
- MS7-A2 手動驗收還沒做：使用者要在本機完成一筆付款，到 Mailpit 和自己的 LINE 確認，通知紀錄頁會有兩筆
- 登入後台要約 7 秒（curl 量到 7.2 秒），原因還沒查；用內建瀏覽器驗證時要等久一點再換頁
- 通知在請求裡同步送出，LINE 逾時是 10 秒，會拖慢綠界付款通知的回應時間和後台推進物流按鈕；SDD 規定同步送出，所以照做
- 測試裡的全域名稱：NotificationTriggerTest 定義了 TRIGGER_HASH_KEY、TRIGGER_HASH_IV、triggerNotification()、triggerLogs()；NotificationLogPageTest 定義了 listedNotificationLogIds()；NotifierTest 定義了 FakeNotificationChannel。新測試不要用同樣的名字
- Http::fake 先登記的規則先生效：beforeEach 若已經 fake 某個網址，測試裡再 fake 同一個網址不會蓋掉
- 沿用 SESSION-014 尚未處理：信件主旨用 APP_NAME（目前是 Laravel）；蝦皮、momo 訂單多半沒有 Email；未付款訂單也能建物流單；本機 Vite 開發伺服器沒開，後台沒有樣式；選店門市代號長度；.env.example 的 APP_URL 是 8000 埠；MS6-A2、MS4-A2 待使用者手動驗收；demo 前開發資料庫要重灌假資料；物流 MD5 與金流 SHA256 檢查碼沒有共用；後台時間是 UTC；CSV 只吃 UTF-8；付款失敗不回補庫存；後台庫存頁仍是占位；403 頁是英文；storage 擁有者是 root 時要 chown；README 的本機啟動步驟沒從乾淨 clone 跑過；Vite 缺 fontaine 警告；config.platform.php 修補版號待 MS9
- 在 Git Bash 執行 docker 指令時，別用 `| tail` 判斷成敗，要看 `${PIPESTATUS[0]}`；全套測試約 2 分鐘，工具逾時要拉長；對 docker exec 傳 `/tmp/...` 要先 `export MSYS_NO_PATHCONV=1`；用 python 改寫檔案時要加 `newline='\n'`

## 新視窗開場提示
```text
請依專案規則檔的施工協議開工。先讀 docs/progress.json，再讀交接清單 docs/sessions/SESSION-015-MS7.md，接著讀 docs/PLAN.md 的 MS7，複述本 session 目標後再動手。本 session 從 MS7-T5（低庫存提醒）開始，MS7-T1 到 T4 已完成；Notifier 目前只吃 Order，低庫存通知不屬於任何訂單，怎麼送要先問我。.env 被權限設定擋住，需要改 .env 時寫說明檔到 ../dev-notes/ 請使用者自己加；.env.example 由 AI 用編輯工具修改。每完成一個任務都要照交接清單「決策紀錄」的規定，把實際指令追加到 ../dev-notes/build-log.md（專案資料夾的上一層）。寫進專案的說明一律用通用說法，push 由使用者自己執行，AI 只列指令。
```
