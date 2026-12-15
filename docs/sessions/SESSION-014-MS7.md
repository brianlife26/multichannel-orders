# 交接清單 SESSION-014

## 基本資訊
- 里程碑：MS7
- 日期：2026-12-15
- 觸發原因：用量門檻

## 本 session 完成
- （觸發說明：代理指標「本 session 讀過或改過的檔案超過 25 個」成立，停在 MS7-T3 檢查點）
- MS7-T1：notification_logs 資料表、NotificationLog model、NotificationChannel 介面與 Notifier。Notifier 會對每個管道同步送出、每個管道寫一筆紀錄；失敗或沒有收件人都記成 failed，不往外丟例外（34feb03）
- MS7-T2：Email 管道（MailChannel、OrderNotificationMail、resources/views/mail 的 HTML 與純文字版）寄給訂單的 recipient_email，本機寄到 Mailpit；.env.example 的寄信設定改成 Mailpit（dccdccc）
- MS7-T3：LINE 管道（LineChannel）用 Messaging API push message 推給店家自己的 LINE；config/services.php 加 line 區塊；.env.example 加兩個空白的 LINE 設定（767b1ea）

## 目前狀態
- 測試：通過（MS7-A1 `docker compose exec -T laravel.test php artisan test --filter=Notification`：15 passed，53 assertions；全套 `docker compose exec -T laravel.test php artisan test`：208 passed，1050 assertions，約 126 秒）
- 最後 commit：767b1ea（MS7-T3，main 分支，本機，未 push）；本交接清單在其後另一個 commit
- 半改檔案：無

## 未完成與下一步
- 下一個任務：MS7-T4
- 第一個動作：先問使用者 MS7-T4 兩個觸發點怎麼接（見「已知問題與風險」第一條），得到答案前不要改 app/Services/Payment/ 或 app/Services/Logistics/。同時可以先做 T4 的另一半，也就是後台通知紀錄頁（app/Http/Controllers/Admin/、resources/views/admin/、routes/web.php 都在範圍內）。開工前先用 `docker compose ps` 確認三個服務都在跑

## 決策紀錄
- notification_logs.order_id 設成可以是 null，因為 MS7-T5 的低庫存提醒不屬於任何訂單。T5 的 Notifier 介面目前只吃 Order，T5 要再決定怎麼送不屬於訂單的通知
- Notifier 不往外丟管道的例外（只 report 並記 failed），避免 LINE 或寄信出錯讓付款通知回錯誤、綠界重送。未知的事件代號才丟 InvalidArgumentException
- 事件代號：payment_completed（付款完成）、shipped（已出貨），定義在 Notifier::EVENTS
- 預設管道是 [MailChannel, LineChannel]，寫在 Notifier 建構子；沒有改 AppServiceProvider（不在範圍內）
- AI 依 PLAN 的 MS7-A2 解讀：LINE 推給店家自己（services.line.notify_to 一個固定的 user ID），不推給客人；客人那邊只寄 Email。使用者還沒明確確認，T4 開工時順便問
- 使用者決定（交接後補記）：LINE 訊息第 4 行的收件人姓名改成遮罩，保留姓氏和最後一個字、中間用「○」（王小明 → 王○明；兩個字的名字 → 王○）。在 MS7-T4 時一起改 LineChannel::message()，並補測試確認推播內容不含完整姓名。Email 是寄給客人本人，維持完整姓名
- .env.example 寄信設定從 Laravel 預設（log、127.0.0.1、2525）改成 Sail 的 Mailpit（smtp、mailpit、1025）。本機 .env 原本就指向 Mailpit，不用改
- LINE 的 .env 兩行（LINE_CHANNEL_ACCESS_TOKEN、LINE_NOTIFY_TO）由使用者自己加，說明檔在專案上一層的 dev-notes/line-messaging-env.md
- 開發資料庫已跑 migrate，notification_logs 表已建立。T2 驗證時直接寄一封 Mailable 到 Mailpit（收件人 notify-check@example.com），沒有經過 Notifier，開發資料庫沒有通知紀錄
- 施工紀錄規定沿用：每完成一個任務（檢查點），把實際指令追加到 `../dev-notes/build-log.md`（專案資料夾的上一層，不進 git）。本 session 已寫 MS7-T1 到 T3
- .env 被使用者的權限設定 deny；需要改時由 AI 在專案上一層的 dev-notes 寫說明檔，使用者自己加；.env.example 由 AI 用編輯工具修改
- 交接清單 SESSION-013 說 Bash 指令文字含有 .env 字樣會被 hook 擋下；本 session 的 `git add .env.example` 沒有被擋。寫含這個字樣的檔案內容仍用編輯工具比較保險
- push 由使用者自己執行，AI 只列指令：`git push origin main`
- 寫進專案的說明一律用通用說法，不寫本機路徑、磁碟槽、個人電腦狀況
- 角色權限對照仍待使用者確認（同 SESSION-004）

## 已知問題與風險
- MS7-T4 的兩個觸發點都不在 files_in_scope：付款完成在 app/Services/Payment/EcpayNotificationService.php，出貨（推進到配送中）在 app/Services/Logistics/ShipmentStatusService.php。可以 (a) 擴大範圍，在這兩支直接呼叫 Notifier；或 (b) 用 Laravel 事件，由 MS7 範圍內的程式監聽，但發事件那一行還是要寫進這兩支，而且註冊監聽可能也要動範圍外的檔案。兩種都要使用者同意
- 付款通知要注意冪等：重複的綠界通知不能重複發通知，觸發點要放在「這次真的從未付款變成已付款」的分支裡
- Notifier::send 在請求裡同步打 LINE（逾時 10 秒）和 SMTP，會拖慢綠界付款通知的回應時間；SDD 規定同步送出、不用佇列，所以照做。如果在交易（DB::transaction）裡呼叫，失敗回滾時通知已經送出，T4 要放在交易提交之後
- LINE 還沒有真的推過：要等使用者照 dev-notes/line-messaging-env.md 申請官方帳號、加好友、填 .env。這是 MS7-A2 手動驗收的一部分
- 信件主旨用 APP_NAME，目前是「Laravel」；要改成店名請使用者改 .env 的 APP_NAME
- 蝦皮、momo 匯入的訂單大多沒有 Email，Email 通知會記成「沒有收件人」，屬於預期行為
- 測試裡的新類別：NotifierTest 定義了全域類別 FakeNotificationChannel，新測試檔不要用同名類別；舊的全域 helper 見 SESSION-009 到 SESSION-013
- 沿用 SESSION-013 尚未處理：未付款訂單也能建物流單；本機 Vite 開發伺服器沒開，後台沒有樣式；選店門市代號長度；.env.example 的 APP_URL 是 8000 埠；MS6-A2、MS4-A2 待使用者手動驗收；開發資料庫 demo 前要重灌假資料；物流 MD5 與金流 SHA256 檢查碼沒有共用；後台時間 UTC；CSV 只吃 UTF-8；付款失敗不回補庫存；後台庫存頁仍是占位；403 頁英文；storage 擁有者是 root 時要 chown；README 本機啟動沒從乾淨 clone 跑過；Vite 缺 fontaine 警告；config.platform.php 修補版號待 MS9
- 在 Git Bash 執行 docker 指令時，別用 `| tail` 判斷成敗，要看 `${PIPESTATUS[0]}`；全套測試約 2 分鐘，工具逾時要拉長；對 docker exec 傳 `/tmp/...` 要先 `export MSYS_NO_PATHCONV=1`；用 python 改寫檔案時要加 `newline='\n'`

## 新視窗開場提示
```text
請依專案規則檔的施工協議開工。先讀 docs/progress.json，再讀交接清單 docs/sessions/SESSION-014-MS7.md，接著讀 docs/PLAN.md 的 MS7，複述本 session 目標後再動手。本 session 從 MS7-T4 開始，MS7-T1 到 T3 已完成；T4 的兩個觸發點不在範圍內，動手前先問我怎麼接。.env 被權限設定擋住，需要改 .env 時寫說明檔到 ../dev-notes/ 請使用者自己加；.env.example 由 AI 用編輯工具修改。每完成一個任務都要照交接清單「決策紀錄」的規定，把實際指令追加到 ../dev-notes/build-log.md（專案資料夾的上一層）。寫進專案的說明一律用通用說法，push 由使用者自己執行，AI 只列指令。
```
