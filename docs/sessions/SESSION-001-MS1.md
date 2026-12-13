# 交接清單 SESSION-001

## 基本資訊
- 里程碑：MS1
- 日期：2026-12-13
- 觸發原因：用量門檻

## 本 session 完成
- MS1-T1：建立 Laravel 13.46.0 專案與 Sail 的 compose.yaml（PHP 8.4.28、MySQL 8.0.46、Mailpit），A1、A2 驗過
- MS1-T2：composer.json 設 config.platform.php 為 8.4.1；.gitattributes、.editorconfig 沿用 Laravel 預設（已是 eol=lf）；git init 並完成第一個 commit
- MS1-T3：安裝 Pest 4.7，phpunit.xml 指定 MySQL 的 testing 資料庫，新增 TestDatabaseTest 防呆，A3 通過（3 passed）

## 目前狀態
- 測試：通過（`docker compose exec laravel.test php artisan test`：3 passed，6 assertions）
- 最後 commit：17ab7c6（main 分支，本機，未 push，也尚未建 GitHub repo）
- 半改檔案：無

## 未完成與下一步
- 下一個任務：MS1-T4
- 第一個動作：確認 Docker Desktop 在跑，在專案資料夾執行 `docker compose up -d`，再用 `docker compose exec laravel.test php artisan test` 確認仍是 3 passed；接著讀 package.json 與 vite.config.js，規劃 Tailwind CSS、Alpine.js、Vite 熱更新與 D 槽輪詢設定

## 決策紀錄
- 範圍擴大（使用者同意）：MS1-T1 允許新增 Laravel 預設骨架檔（app/、bootstrap/、config/、database/、public/、routes/、storage/、artisan、.npmrc 等），即使不在 files_in_scope。專案自帶的 CLAUDE.md 未被覆蓋；Laravel 自帶的 AGENTS.md 沒有搬進來
- 建專案方式：根目錄非空，先在暫存目錄 composer create-project，再複製進根目錄、略過撞名檔
- laravel/sail 不在 Laravel 13 骨架內，以 `composer require laravel/sail --dev` 安裝（^1.72）
- compose.yaml 偏離 Sail 預設：mysql 映像由 8.4 改為 8.0（SDD 要求與主機一致）；WWWUSER、WWWGROUP 給預設值 1000，因為不用 sail 腳本時沒人代入這兩個值
- config.platform.php 填 8.4.1 而非 8.4（使用者決定）：填 8.4 會被當成 8.4.0，symfony/http-foundation v8.2.1 要求 >=8.4.1，lock 無法更新。MS9 實測主機 PHP 修補版號後要再確認，若主機低於 8.4.1 需回頭處理
- 環境檔改動兩次，都經使用者逐次同意：sail:install 改寫 DB 與 MAIL 設定、key:generate 寫入 APP_KEY。使用者有 guardrail hook 擋所有含環境檔檔名的 Bash 指令，連 commit 訊息也算；要改環境檔一律先問
- phpunit.xml 直接指定 DB_CONNECTION=mysql，測試不依賴環境檔；新增 tests/Feature/TestDatabaseTest.php 防呆，測試若退回 sqlite 或連到開發用資料庫就會失敗
- 安裝 Pest 時 phpunit 由 12.5.48 降到 12.5.33（Pest 4.7 鎖定版本）
- 施工紀錄（使用者要求，往後每個 session 照做）：每完成一個任務（檢查點），把該任務實際執行的指令追加到 `D:\brian_data\side_project\dev-notes\build-log.md`。這個檔案在專案資料夾外、不進 git、不屬 files_in_scope，使用者已同意寫入。格式：每個任務一節，寫任務編號與標題；依序列出指令（整行可複製，註明在哪台機器、哪個資料夾執行）；每行指令一句白話說明；遇到的錯誤與解法。T1 到 T3 已寫

## 已知問題與風險
- 測試速度不穩：3 支測試第一次跑 72 秒、第二次 11.6 秒，疑似 D 槽掛載進 Docker 的檔案 I/O 慢；T4 的 Vite 熱更新同樣受 D 槽影響，PLAN 已預期可能要開輪詢
- 這台筆電記憶體吃緊：曾有其他程序佔 5.7 GB，導致 composer 下載卡住；Docker Desktop 也曾在 session 中途停掉，開工前先確認 `docker info` 正常
- 在 Git Bash 執行 composer 或 docker 指令時，別用 `| tail` 判斷成敗，要看 `${PIPESTATUS[0]}`，否則失敗會被當成成功
- MySQL root 有密碼，從容器內查詢要用 `-p"$MYSQL_ROOT_PASSWORD"`
- `.sdd-spec.json` 是 CRLF，git 提示下次會轉成 LF，目前不影響功能

## 新視窗開場提示
```text
請依專案規則檔的施工協議開工。先讀 docs/progress.json，再讀交接清單 docs/sessions/SESSION-001-MS1.md，接著讀 docs/PLAN.md 的 MS1，複述本 session 目標後再動手。這個 session 從 MS1-T4 開始；每完成一個任務都要照交接清單「決策紀錄」的規定，把實際指令追加到 D:\brian_data\side_project\dev-notes\build-log.md。
```
