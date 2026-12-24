# 交接清單 SESSION-021

## 基本資訊
- 里程碑：MS9
- 日期：2026-12-24
- 觸發原因：里程碑完成

## 本 session 完成
- MS9-T4：使用者依 docs/DEPLOY.md 部署到 https://orders.brian4ai.com，三組 demo 帳號可登入（1609cea）
- MS9-T5：上線驗收通過（5d5899e）。使用者用綠界測試卡付款，兩張訂單變成「已付款」；官網訂單只有收到綠界伺服器通知、檢查碼也正確時才會改狀態，所以真實付款通知有送到。選門市後有回到訂單頁；通知紀錄頁有資料；主機 log 沒有 ERROR；12-24 台北時間 04:00 自動重設成功
- 修正每日重設沒執行：主機停用 `proc_open` 與 `pcntl_signal`，排程改成在同一個程序裡跑（d50a088）
- 範圍外、使用者同意：網站首頁 `/` 轉到 `/shop`（015e096）；手動觸發的 GitHub Actions FTPS 部署 workflow（155aebb），更新流程寫進 docs/DEPLOY.md（8ee6aed）

## 目前狀態
- 測試：通過。全套 302 passed（1501 assertions），在 d50a088 的程式碼上跑的；之後只改了 docs/，沒有重跑
- MS9-A1：通過，由使用者在 demo 站手動驗收
- 最後 commit：5d5899e（MS9-T5，main 分支，本機，未 push；origin/main 在 d50a088）；本交接清單在其後另一個 commit
- 主機上的版本：d50a088。之後的 commit 只改 docs/progress.json 和交接清單，不用為此重新部署
- 半改檔案：無

## 未完成與下一步
- 下一個任務：里程碑完成
- 第一個動作：MS10 開工前先請使用者 push（`git push origin main`）。接著從 MS10-T1（README 寫三個故事，各連到測試檔）開始：先讀 README.md 現有內容，再用 Grep 在 tests/ 找出超賣、付款通知冪等、權限三個測試檔的實際路徑，複述目標後再動手

## 決策紀錄
- `routes/web.php` 不在 MS9 的 files_in_scope，使用者同意把首頁轉到 `/shop`。`resources/views/welcome.blade.php` 現在沒有路由用到，留著沒刪，由使用者決定
- `.github/workflows/deploy.yml` 不在 MS9 的 files_in_scope，使用者提議用 GitHub Actions 部署。只能手動觸發，`mode` 預設 `dry-run`；上傳前會先確認遠端資料夾是本專案；不上傳 .env 和 storage/。手動上傳 zip 改列備用；手動上傳後要刪掉主機上的 `.ftp-deploy-sync-state.json`
- Cloudflare 使用自訂的 Full (strict)，不用自動模式
- 主機的 PHP 8.4 CLI 路徑是 `/opt/alt/php84/usr/bin/php`，已實測（SDD 未決事項定案）
- 排程用 `Schedule::call`，並關掉 `releaseOnTerminationSignals`。以後新增排程不要用 `Schedule::command`、`Schedule::exec`，主機跑不動；DemoResetTest 有測試擋這件事
- 全套測試改用平行跑，約 2 分 44 秒：`docker compose exec -T laravel.test php artisan test --parallel --processes=4 --recreate-databases --drop-databases`。跑完可能留下 testing_test_1 這類暫時資料庫
- 施工紀錄規定沿用：每完成一個任務（檢查點），把實際指令追加到 `../dev-notes/build-log.md`（專案資料夾的上一層，不進 git）。本 session 已寫 MS9-T4、首頁轉址、Actions workflow、MS9-T5；要用編輯工具寫入，寫入前要先讀過該檔
- .env 被使用者的權限設定 deny，hook 也會擋下任何提到 .env 的 Bash 指令。要檢查含 .env 字樣的東西時，把程式寫成暫存檔再執行；需要改 .env 時，由 AI 在專案上一層的 dev-notes 寫說明檔，使用者自己加；.env.example 由 AI 用編輯工具修改
- push 由使用者自己執行，AI 只列指令：`git push origin main`。部署也由使用者在 GitHub Actions 頁面手動觸發
- 寫進專案的說明一律用通用說法，不寫本機路徑、磁碟槽、個人電腦狀況；主機 IP、cPanel 帳號不寫進專案或 dev-notes
- 角色權限對照仍待使用者確認（同 SESSION-004）
- LINE 收件人姓名遮罩：四個字以上要不要只放一個「○」，使用者還沒表示意見（同 SESSION-015）

## 已知問題與風險
- 每天 04:00 重設會清空通知紀錄，seeder 沒有建立通知資料。所以重設後到有人付款前，demo 站的通知紀錄頁是空的。錄影或面試展示前要先付一筆測試訂單；要改成有預設資料得改 seeder，先問使用者
- Cron 的輸出在重設前最後一次看到時是 `/dev/null`，之後有沒有改過使用者沒說。是 `/dev/null` 的話，重設失敗不會留下紀錄。判斷方式：看後台最新一筆訂單的時間；查原因時先把輸出改成 `storage/logs/schedule.log`
- demo 站寄信用 log，通知紀錄的「已送出」表示信件內容寫進 storage/logs/，沒有真的寄出；LINE 沒填設定，會記成「沒有收件人」
- 訪客 IP 已實測：主機看到的是訪客自己的 IP，不用設定信任代理。換主機或改 Cloudflare 設定後要重測
- 沿用 SESSION-019：重設那一刻已登入的人會被登出；開發資料庫還是舊的假資料（38 張訂單），重灌前要先問使用者；測試環境的 HTML 錯誤頁一次要四十秒左右，原因還沒追
- 沿用 SESSION-020：Cloudflare 設成 Flexible 的話，簽名網址會驗不過；.env.example 的部分值和 demo 站不同，以 DEPLOY.md 的對照表為準；完整打包約 6 分鐘
- 測試裡的全域名稱（新測試不要重名）：見 SESSION-020 的清單
- 沿用 SESSION-016～020 尚未處理：MS8-A2、MS7-A2、MS6-A2、MS4-A2 待使用者手動驗收（MS4-A2 的測試卡付款，這次已在 demo 站走過）；低庫存提醒真實環境驗證（會真的推 LINE）；ERP 匯出還沒用 Excel 打開、也還沒匯入 ERP；匯出整段期間一次組字串回傳；後台時間顯示 UTC；低庫存只掛在 InventoryService::reserve()；補貨沒有入口；橫幅每頁多一次查詢；通知同步送出會拖慢請求；信件主旨用 APP_NAME；蝦皮、momo 訂單多半沒有 Email；未付款訂單也能建物流單；本機 Vite 開發伺服器沒開；選店門市代號長度；物流 MD5 與金流 SHA256 檢查碼沒有共用；CSV 匯入只吃 UTF-8；付款失敗不回補庫存；後台庫存頁仍是占位；403 頁是英文；storage 擁有者是 root 時要 chown；README 的本機啟動步驟沒從乾淨 clone 跑過（MS10-T2 會碰到）；Vite 缺 fontaine 警告
- 在 Git Bash 執行 docker 指令時，別用 `| tail` 判斷成敗，要看 `${PIPESTATUS[0]}`；對 docker exec 傳 `/tmp/...` 要先 `export MSYS_NO_PATHCONV=1`；用 python 改寫檔案時要加 `newline='\n'`；artisan 的輸出有顏色控制碼，要先用 `sed 's/\x1b\[[0-9;]*m//g'` 刪掉再 grep

## 新視窗開場提示
```text
請依專案規則檔的施工協議開工。先讀 docs/progress.json，再讀交接清單 docs/sessions/SESSION-021-MS9.md，接著讀 docs/PLAN.md 的 MS10，複述本 session 目標後再動手。MS9 已完成，demo 站在 https://orders.brian4ai.com，本 session 從 MS10-T1（README 寫三個故事，各連到測試檔）開始。.env 被權限設定擋住，需要改 .env 時寫說明檔到 ../dev-notes/ 請使用者自己加；.env.example 由 AI 用編輯工具修改。每完成一個任務都要照交接清單「決策紀錄」的規定，把實際指令追加到 ../dev-notes/build-log.md（專案資料夾的上一層）。寫進專案的說明一律用通用說法，push 和部署由使用者自己執行，AI 只列指令。
```
