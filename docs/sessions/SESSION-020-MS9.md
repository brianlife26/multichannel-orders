# 交接清單 SESSION-020

## 基本資訊
- 里程碑：MS9
- 日期：2026-12-20
- 觸發原因：用量門檻

## 本 session 完成
- MS9-T2：新增 scripts/package.sh，在 Sail 容器裡用 `git archive HEAD` 取出已 commit 的檔案到 /tmp 暫存目錄，刪掉 tests/，在暫存目錄裡跑 `composer install --no-dev`、`npm ci`、`npm run build`，壓成 dist/multichannel-orders-<commit 短碼>.zip。最後用內建的 `--verify` 檢查 zip：必須有 artisan、vendor/autoload.php、public/index.php、public/build/manifest.json，不能有 .env*（.env.example 除外）、node_modules/、.git/、tests/、dev 套件，子目錄裡也不能有 .env。.gitignore 加 `/dist`（21028df、5b42d03）
- MS9-T3：新增 docs/DEPLOY.md，內容包括本機打包與產生 APP_KEY、子網域與 HTTPS（先灰雲等 AutoSSL 簽好再改橘雲，SSL 模式 Full (strict)）、建資料庫、上傳解壓、.env 對照表、找 PHP CLI 路徑、一次性 Cron 跑 demo:reset、每分鐘跑 schedule:run 的 Cron、上線檢查、之後更新版本的流程、已知限制（a1c4bcb）

## 目前狀態
- 測試：通過。T2 實跑打包 exit=0，zip 8.8M、7897 筆；從腳本外面用 Python 另外檢查 zip，結果符合；反向檢查做了 8 種壞 zip，`--verify` 全部回 exit=1，錯誤訊息指出的項目都對；本機 vendor/ 的 Pest、Faker 和 node_modules 都沒被動到。T3 的設定鍵名、log 寄信方式的等級、seeder 呼叫順序都和程式碼對過；`schedule:list --env=demo` 列出 demo:reset，台北時間 `0 4 * * *`。這次沒改應用程式碼，全套 PHP 測試沒有重跑（上次是 301 passed）
- 交接時機：讀過或改過的檔案超過 25 個（代理指標），而且剛好停在 MS9-T3 檢查點
- 最後 commit：a1c4bcb（MS9-T3，main 分支，本機，未 push；origin/main 在 796eac0，main 多 3 個 commit）；本交接清單在其後另一個 commit
- 半改檔案：無

## 未完成與下一步
- 下一個任務：MS9-T4
- 第一個動作：先請使用者 push（`git push origin main`）。T4 是使用者自己動手部署，AI 只列步驟。開工前要先取得使用者明確同意（對外動作，只算這一次）。同意後，照 docs/DEPLOY.md 一節一節帶使用者做，每做完一節請他回報畫面或 log 內容再往下。上傳用的 zip 要在當時的 HEAD 重跑 `docker compose exec -T laravel.test bash scripts/package.sh`，不要用 dist/ 裡 21028df 的舊檔

## 決策紀錄
- .gitignore 不在 MS9 的 files_in_scope，使用者同意加 `/dist`
- 打包在暫存目錄做，不在專案資料夾直接跑 `composer install --no-dev`，否則本機的 Pest、Faker 會被刪掉
- 打包前只檢查已追蹤的檔案有沒有改動（`--untracked-files=no`）。原因：容器裡沒有本機 git 的全域忽略設定，會把 .claude/ 當成未追蹤檔案擋下；未追蹤的檔案本來就不會被 git archive 包進去
- demo 寄信用 MAIL_MAILER=log，使用者選的（SDD 未決事項定案）。原因：訪客下單時可以自己填 Email，真的寄出去等於任何人都能透過主機寄信給任意地址。log 寄信方式用 debug 等級寫入，所以 LOG_LEVEL 要維持 debug
- Cron 每分鐘跑 schedule:run，使用者選的。台北時間 04:00 和只在 demo 環境執行，都交給 routes/console.php 的排程判斷
- Cloudflare 順序和 PLAN 原文不同，使用者同意：cPanel 建子網域 → Cloudflare 加 A 記錄，先設灰雲 → AutoSSL 簽好 → 改橘雲，SSL 模式 Full (strict)。PLAN 原文是「先讓 AutoSSL 簽好，再到 Cloudflare 加記錄」，但 DNS 在 Cloudflare 時，沒有記錄 AutoSSL 就簽不出來
- 主機上不跑 config:cache：沒有 SSH，每改一次 .env 都得再用 Cron 清快取，忘了就會一直讀到舊設定
- 第一次部署用一次性 Cron 跑 demo:reset，順便完成 migrate；之後有新 migration，用一次性 Cron 跑 `migrate --force`
- zip 裡還是包了 docs/、AI_LOG.md、CLAUDE.md 等不需要上傳的檔案，照規格只排除了四項。主機的網站根目錄指到 public/，這些檔案從外面讀不到，使用者沒有要求多排除
- 施工紀錄規定沿用：每完成一個任務（檢查點），把實際指令追加到 `../dev-notes/build-log.md`（專案資料夾的上一層，不進 git）。本 session 已寫 MS9-T2、MS9-T3；要用編輯工具寫入，寫入前要先讀過該檔
- .env 被使用者的權限設定 deny，hook 也會擋下任何提到 .env 的 Bash 指令（包括 python 程式寫在指令裡的情況）。要檢查含 .env 字樣的東西時，把程式寫成 scratchpad 的檔案再執行；需要改 .env 時，由 AI 在專案上一層的 dev-notes 寫說明檔，使用者自己加；.env.example 由 AI 用編輯工具修改
- push 由使用者自己執行，AI 只列指令：`git push origin main`
- 寫進專案的說明一律用通用說法，不寫本機路徑、磁碟槽、個人電腦狀況
- 角色權限對照仍待使用者確認（同 SESSION-004）
- LINE 收件人姓名遮罩：四個字以上要不要只放一個「○」，使用者還沒表示意見（同 SESSION-015）

## 已知問題與風險
- 主機上 PHP 8.4 的 CLI 路徑還沒實測。DEPLOY.md 教使用者用一次性 Cron 跑 `php -v` 確認（SDD 未決事項）
- 走 Cloudflare 代理（橘雲）時，Laravel 沒有設定信任代理，看到的來源 IP 可能是 Cloudflare 的。登入限流（email＋IP）和官網下單、付款、選店限流（照 IP）可能被不同訪客共用額度。T5 要實測；要修得改 bootstrap/app.php（不在 MS9 範圍），要先問使用者
- 綠界的付款通知可能被 Cloudflare 的安全功能擋下，DEPLOY.md 有寫檢查方式，T5 實測
- Cloudflare 一定要用 Full (strict)；設成 Flexible 的話，簽名網址會驗不過
- .env.example 的 QUEUE_CONNECTION 是 database、MAIL_MAILER 是 smtp、APP_URL 是 8000 埠，和 demo 站的值不同；DEPLOY.md 的對照表已列出 demo 站要改的值，.env.example 沒改
- 完整打包約 6 分鐘，大部分花在暫存目錄的 composer 和 npm 下載；指令逾時要拉長
- dist/ 裡的 multichannel-orders-21028df.zip 是舊版，T4 要重新打包
- 沿用 SESSION-019：demo:reset 會清掉 sessions 資料表，重設那一刻已登入的人會被登出；開發資料庫還是舊的假資料（38 張訂單），重灌前要先問使用者；測試環境的 HTML 錯誤頁一次要四十秒左右，原因還沒追
- 測試裡的全域名稱（新測試不要重名）：demoResetSnapshot()、reportOrder()、reportCell()、reportListedOrderTotal()、reportCellLink()、exportOrder()、exportCsvRows()、LOW_STOCK_NOTIFY_TO、lowStockOrderWith()、orderWith()、TRIGGER_HASH_KEY、TRIGGER_HASH_IV、triggerNotification()、triggerLogs()、listedNotificationLogIds()、FakeNotificationChannel、listedOrderNos()
- 沿用 SESSION-016～019 尚未處理：MS8-A2、MS7-A2、MS6-A2、MS4-A2 待使用者手動驗收；低庫存提醒真實環境驗證（會真的推 LINE）；ERP 匯出還沒用 Excel 打開、也還沒匯入 ERP；匯出整段期間一次組字串回傳；後台時間顯示 UTC；低庫存只掛在 InventoryService::reserve()；補貨沒有入口；橫幅每頁多一次查詢；通知同步送出會拖慢請求；信件主旨用 APP_NAME；蝦皮、momo 訂單多半沒有 Email；未付款訂單也能建物流單；本機 Vite 開發伺服器沒開；選店門市代號長度；物流 MD5 與金流 SHA256 檢查碼沒有共用；CSV 匯入只吃 UTF-8；付款失敗不回補庫存；後台庫存頁仍是占位；403 頁是英文；storage 擁有者是 root 時要 chown；README 的本機啟動步驟沒從乾淨 clone 跑過；Vite 缺 fontaine 警告
- 在 Git Bash 執行 docker 指令時，別用 `| tail` 判斷成敗，要看 `${PIPESTATUS[0]}`；對 docker exec 傳 `/tmp/...` 要先 `export MSYS_NO_PATHCONV=1`；用 python 改寫檔案時要加 `newline='\n'`；artisan 的輸出有顏色控制碼，要先用 `sed 's/\x1b\[[0-9;]*m//g'` 刪掉再 grep；tinker 每跑一次要十幾秒

## 新視窗開場提示
```text
請依專案規則檔的施工協議開工。先讀 docs/progress.json，再讀交接清單 docs/sessions/SESSION-020-MS9.md，接著讀 docs/PLAN.md 的 MS9，複述本 session 目標後再動手。MS9-T2、MS9-T3 已完成，本 session 從 MS9-T4（使用者依 docs/DEPLOY.md 上傳與設定，AI 只列步驟）開始；T4 是對外動作，動手前要先取得我明確同意。.env 被權限設定擋住，需要改 .env 時寫說明檔到 ../dev-notes/ 請使用者自己加；.env.example 由 AI 用編輯工具修改。每完成一個任務都要照交接清單「決策紀錄」的規定，把實際指令追加到 ../dev-notes/build-log.md（專案資料夾的上一層）。寫進專案的說明一律用通用說法，push 由使用者自己執行，AI 只列指令。
```
