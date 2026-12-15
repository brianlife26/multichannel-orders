# 交接清單 SESSION-011

## 基本資訊
- 里程碑：MS5
- 日期：2026-12-15
- 觸發原因：里程碑完成

## 本 session 完成
- MS5-T4：新增 tests/Feature/Import/DuplicateImportTest.php，從匯入頁上傳同一份蝦皮、momo 模擬檔兩次，第二次前後訂單、訂單明細、庫存、庫存異動完全不變，第二筆匯入紀錄全數失敗；README.md 新增「蝦皮、momo 模擬訂單匯入」一節，標明兩個通路是模擬資料（e37b68d）

## 目前狀態
- 測試：通過（MS5-A1 `docker compose exec -T laravel.test php artisan test --filter=Import`：24 passed；全套 `docker compose exec -T laravel.test php artisan test`：155 passed）
- 最後 commit：e37b68d（MS5-T4，main 分支，本機，未 push）；progress.json 更新與本交接清單在其後另一個 commit
- 半改檔案：無

## 未完成與下一步
- 下一個任務：里程碑完成
- 第一個動作：下一個里程碑是 MS6 綠界物流，從 MS6-T1 開始。先確認 `docker compose ps` 三個服務都在跑（Docker Desktop 沒開時引擎連不到），跑 `docker compose exec -T laravel.test php artisan test` 確認 155 passed；接著讀 PLAN 的 MS6，做 MS6-T1：查綠界物流文件，確認選店結果與物流單建立在本機能不能收到回應，結論記進 docs/

## 決策紀錄
- 重複匯入測試走使用者路徑（POST 匯入頁），不是直接呼叫 importer；ChannelImporterTest 已有單張訂單重複的 importer 層測試
- 測試做過變異驗證：只拿掉 CsvChannelImporter 的「已匯入」檢查時仍通過（orders 的「通路＋通路訂單號」唯一索引讓交易回滾、不扣庫存）；兩道防線都拿掉才失敗。兩個變異都已還原，testing 資料庫的唯一索引已確認存在
- README 新段落放在「本機啟動」之後、「AI 協作紀錄」之前；README 第 5 行原有的「模擬訂單檔或模擬 API」沒有改動（目前只有模擬檔，沒有模擬 API，要不要改字由使用者決定）
- 施工紀錄規定沿用：每完成一個任務（檢查點），把實際指令追加到 `../dev-notes/build-log.md`（專案資料夾的上一層，不進 git）。本 session 已寫 MS5-T4
- .env 被使用者的權限設定 deny，需要改時由 AI 在專案上一層的 dev-notes 寫說明檔，使用者自己加；.env.example 由 AI 用編輯工具修改（沿用，本 session 沒動到）
- push 由使用者自己執行，AI 只列指令：`git push origin main`
- 寫進專案的說明一律用通用說法，不寫本機路徑、磁碟槽、個人電腦狀況
- 角色權限對照仍待使用者確認（同 SESSION-004）

## 已知問題與風險
- MS4-A2（綠界測試卡付款到付款完成頁）仍待使用者手動驗收
- 開發資料庫有 5 張模擬蝦皮訂單（MOCK-SP-0001～0005）與 2 筆匯入紀錄，庫存已依訂單扣除；demo 前要重灌假資料，動手前先問使用者
- 後台畫面上的時間看起來是 UTC，要不要改 app timezone 先問使用者
- 匯入 CSV 只處理 UTF-8（含 BOM）；Big5 檔案會讀成亂碼，目前沒有偵測編碼
- 付款失敗或逾時未付的訂單不會回補庫存，PLAN 沒有這個任務；要不要做、放哪個里程碑先問使用者
- 後台庫存頁（admin.inventory）仍是占位 closure
- 測試裡的全域 helper 新增：DuplicateImportTest（duplicateImportSnapshot、duplicateImportUpload）；舊的見 SESSION-009、SESSION-010，新測試檔不要用同名函式
- 在測試裡做 DDL（例如 drop index）會讓 MySQL 隱式 commit，RefreshDatabase 的交易擋不住；做這類變異驗證後要再跑一次測試讓 migrate:fresh 重建，並確認索引回來
- 沿用尚未處理：403 頁是 Laravel 預設英文；以 root 跑 artisan 時 storage 擁有者是 root（`docker compose exec -T laravel.test chown -R sail:sail storage`）；README 的本機啟動沒從乾淨 clone 跑過；Vite 警告缺少選用套件 fontaine；config.platform.php 修補版號待 MS9 確認
- 在 Git Bash 執行 docker 指令時，別用 `| tail` 判斷成敗，要看 `${PIPESTATUS[0]}`；對 docker exec 傳 `/tmp/...` 要先 `export MSYS_NO_PATHCONV=1`；用 python 改寫檔案時要加 `newline='\n'`

## 新視窗開場提示
```text
請依專案規則檔的施工協議開工。先讀 docs/progress.json，再讀交接清單 docs/sessions/SESSION-011-MS5.md，接著讀 docs/PLAN.md 的 MS6，複述本 session 目標後再動手。本 session 從 MS6-T1 開始，MS5 已全部完成。.env 被權限設定擋住，需要改 .env 時寫說明檔到 ../dev-notes/ 請使用者自己加；.env.example 由 AI 用編輯工具修改。每完成一個任務都要照交接清單「決策紀錄」的規定，把實際指令追加到 ../dev-notes/build-log.md（專案資料夾的上一層）。寫進專案的說明一律用通用說法，push 由使用者自己執行，AI 只列指令。
```
