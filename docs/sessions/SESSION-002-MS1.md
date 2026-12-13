# 交接清單 SESSION-002

## 基本資訊
- 里程碑：MS1
- 日期：2026-12-13
- 觸發原因：里程碑完成

## 本 session 完成
- MS1-T4：npm 套件在容器內安裝並產生 package-lock.json，加裝 Alpine.js 3.17.6 並在 app.js 啟動；Tailwind 4 沿用骨架既有設定；vite.config.js 設 host 0.0.0.0、HMR host localhost，並開輪詢、排除 vendor；瀏覽器實測 CSS 熱更新（1 秒內、不重整）與 Blade 整頁重整都成功；新增 tests/Unit/FrontendToolingTest.php 防呆
- MS1-T5：README 換成專案內容（簡介、模擬資料聲明、技術棧、本機啟動、Windows 開發說明），新增 AI_WORKFLOW.md、AI_LOG.md 骨架，新增 tests/Unit/ProjectDocsTest.php 防呆；列出建 GitHub repo 與 push 的指令給使用者自己執行

## 目前狀態
- 測試：通過（`docker compose exec -T laravel.test php artisan test`：9 passed，21 assertions）
- 最後 commit：3d82fd8（main 分支，本機，未 push，也尚未建 GitHub repo）
- 半改檔案：無

## 未完成與下一步
- 下一個任務：里程碑完成
- 第一個動作：下一個里程碑是 MS2，從 MS2-T1 開始。確認 `docker info` 正常，在專案資料夾執行 `docker compose up -d`，再用 `docker compose exec -T laravel.test php artisan test` 確認仍是 9 passed；接著讀 docs/PLAN.md 的 MS2 與 docs/SDD.md 的權限相關章節

## 決策紀錄
- 開發用資料庫 laravel 執行 `php artisan migrate`（使用者同意）：首頁因為沒有 sessions 表回 500，無法實測熱更新；只建了 Laravel 骨架自帶的 users、cache、jobs 三支 migration 的資料表，testing 資料庫沒動
- 改了範圍外的執行期檔案：`storage/logs` 擁有者改成 sail（`chown -R sail:sail storage/logs`）。log 檔是以 root 執行 artisan 時建立的，網頁伺服器以 sail 身分寫不進去；這是不進 git 的執行期檔案
- vite.config.js 開輪詢並排除 vendor：在 Windows 上用 Docker 掛載專案資料夾時，容器內收不到檔案變動通知；只開輪詢不排除 vendor 時，Vite 常態吃 60% CPU、CSS 編譯要 60 秒，排除後降到 3.7% 與 1.6 秒。輪詢間隔 1000ms
- 文件措辭（使用者要求）：寫進專案的說明要用通用說法，例如「在 Windows 上用 Docker 掛載專案資料夾時，收不到檔案變動通知」，不要寫只有使用者自己知道的環境細節（例如哪一個磁碟槽）
- 新增兩支防退化測試（tests/ 在範圍內）：FrontendToolingTest 檢查 Vite 輪詢、排除 vendor、HMR host、Alpine；ProjectDocsTest 檢查三份文件存在、README 不是 Laravel 預設。兩支都實際把設定拿掉驗證過會失敗
- 施工紀錄（沿用 SESSION-001 的規定，往後每個 session 照做）：每完成一個任務（檢查點），把該任務實際執行的指令追加到 `D:\brian_data\side_project\dev-notes\build-log.md`。這個檔案在專案資料夾外、不進 git、不屬 files_in_scope，使用者已同意寫入。格式：每個任務一節，寫任務編號與標題；依序列出指令（整行可複製，註明在哪台機器、哪個資料夾執行）；每行指令一句白話說明；遇到的錯誤與解法。T1 到 T5 已寫
- GitHub repo 與 push 由使用者自己執行，AI 不執行。指令：`gh auth status`，然後 `gh repo create multichannel-orders --public --source . --remote origin --push`；不用 gh 的話，在 GitHub 網頁建空 repo 後執行 `git remote add origin https://github.com/<帳號>/multichannel-orders.git` 與 `git push -u origin main`。公開或私人由使用者決定

## 已知問題與風險
- 用 root 身分 `docker compose exec` 執行 artisan 時，新建的 storage 檔案擁有者是 root，網頁伺服器（sail）可能寫不進去，症狀是首頁 500 的 `could not be opened in append mode`。解法是 `docker compose exec -T laravel.test chown -R sail:sail storage`；要不要改成一律用 `--user sail` 執行，尚未決定，改之前先問使用者
- README 的「本機啟動」指令沒有從乾淨的 clone 從頭跑過一次，MS9 或 MS10 要實際走一次
- APP_URL 是 http://localhost:8000，但服務實際在 http://localhost/（port 80）；改要動環境檔，先問使用者
- Vite 啟動時警告缺少選用套件 fontaine（字型 fallback 最佳化），不影響功能，沒有處理
- Vite 開發伺服器沒有常駐，要看熱更新時執行 `docker compose exec -T laravel.test npm run dev`
- 這台筆電記憶體吃緊、Docker Desktop 曾中途停掉；本 session 也遇到容器在 session 中斷後停掉，開工前先確認 `docker info` 與 `docker compose ps`
- 在 Git Bash 執行 composer、npm 或 docker 指令時，別用 `| tail` 判斷成敗，要看 `${PIPESTATUS[0]}`
- config.platform.php 是 8.4.1，MS9 實測主機 PHP 修補版號後要再確認

## 新視窗開場提示
```text
請依專案規則檔的施工協議開工。先讀 docs/progress.json，再讀交接清單 docs/sessions/SESSION-002-MS1.md，接著讀 docs/PLAN.md 的 MS2，複述本 session 目標後再動手。每完成一個任務都要照交接清單「決策紀錄」的規定，把實際指令追加到 D:\brian_data\side_project\dev-notes\build-log.md。
```
