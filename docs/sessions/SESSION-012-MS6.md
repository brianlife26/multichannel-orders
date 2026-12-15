# 交接清單 SESSION-012

## 基本資訊
- 里程碑：MS6
- 日期：2026-12-15
- 觸發原因：用量門檻

## 本 session 完成
- MS6-T1：查綠界國內物流文件並對測試環境實測選店流程。選店結果由瀏覽器自動送表單，本機收得到；建單是同步回應；狀態通知本機收不到，測試環境也不發。結論寫在 docs/ECPAY-LOGISTICS.md（7fd50d2）
- MS6-T2：新增 shipments 表與 Shipment model、綠界測試地圖選店、選店結果回存門市代號與名稱，訂單頁顯示門市。用瀏覽器實際走過選店流程（cb9b736）
- MS6-T3：後台「物流」頁（/admin/shipments）列出已選門市的訂單，按「建立物流單（綠界測試環境）」呼叫 /Express/Create，驗證回應的 MD5 檢查碼後存下物流單號，狀態改為「已建立物流單」。對測試環境實際建成一筆（385185c）

## 目前狀態
- 測試：通過（MS6-A1 `docker compose exec -T laravel.test php artisan test --filter=Shipment`：27 passed；全套 `docker compose exec -T laravel.test php artisan test`：182 passed，951 assertions）
- 最後 commit：385185c（MS6-T3，main 分支，本機，未 push；7fd50d2、cb9b736 使用者已 push）；本交接清單在其後另一個 commit
- 半改檔案：無

## 未完成與下一步
- 下一個任務：MS6-T4
- 第一個動作：先確認 `docker compose ps` 三個服務都在跑，再跑 `docker compose exec -T laravel.test php artisan test --filter=Shipment`，確認 27 passed。接著讀 PLAN 的 MS6-T4 與 SDD 物流狀態相關章節，列出要加的狀態（Shipment::STATUSES 目前只有 store_selected、created）以及「測試用」按鈕放在後台物流頁的哪裡，先給使用者確認再動手

## 決策紀錄
- 交接依代理指標判定：本 session 出現過對話壓縮，讀過或改過的檔案超過 25 個；停在 MS6-T3 檢查點
- 選店結果回傳路由不改 bootstrap/app.php，而是在 routes/web.php 對該路由 withoutMiddleware：StartSession、ShareErrorsFromSession、PreventRequestForgery。這版 Laravel 的 web 群組用 PreventRequestForgery，ValidateCsrfToken 只是它的子類別，排除子類別無效。不啟動 session，就不會蓋掉消費者原本的 session Cookie
- 選店結果對回訂單用每次發的 20 碼隨機特店交易編號，cache 30 分鐘，用過即丟；不用 ExtraData（測試環境由 JavaScript 補，不可靠）
- 國內物流檢查碼另寫 app/Services/Logistics/LogisticsCheckMacValue.php（MD5）。演算法和金流那支（SHA256）相同，但金流那支不在 MS6 範圍內，所以沒有共用；要不要合併由使用者決定
- 不做物流狀態通知接收路由：綠界測試環境不發狀態通知，本機也收不到。Admin\ShipmentController::STATUS_NOTIFY_PATH 只是建單時必填的 ServerReplyURL，沒有對應路由，程式註解有說明
- 建單用的寄件人名稱放在 config（ECPAY_LOGISTICS_SENDER_NAME，預設「展示商店」）；商品名稱固定為「官網訂單商品」，避開綠界禁用字元
- 已有物流單號的訂單：後台不再送建單請求，按鈕隱藏；消費者端也不能再改門市
- 使用者同意對綠界測試環境建物流單（僅限測試環境）。開發資料庫的訂單 MO2612150048314236 已建單，物流單號 3904000
- 施工紀錄規定沿用：每完成一個任務（檢查點），把實際指令追加到 `../dev-notes/build-log.md`（專案資料夾的上一層，不進 git）。本 session 已寫 MS6-T1、T2、T3
- .env 被使用者的權限設定 deny，需要改時由 AI 在專案上一層的 dev-notes 寫說明檔，使用者自己加；.env.example 由 AI 用編輯工具修改。物流的設定說明在 `../dev-notes/ecpay-logistics-env.md`，使用者已加好 T2、T3 的值
- 執行 Bash 時，指令文字只要含有 .env 字樣就會被使用者的 hook 擋下；寫含這個字樣的內容要用編輯工具
- push 由使用者自己執行，AI 只列指令：`git push origin main`
- 寫進專案的說明一律用通用說法，不寫本機路徑、磁碟槽、個人電腦狀況
- 角色權限對照仍待使用者確認（同 SESSION-004）

## 已知問題與風險
- 未付款的訂單目前也能選門市、建物流單，沒有檢查付款狀態；SDD／PLAN 沒寫，要不要擋先問使用者
- 選店回傳的門市代號目前接受 1～10 碼英數，綠界建單參數 ReceiverStoreID 文件寫上限 6 碼；全家本島 6 碼沒問題，其他通路要注意
- .env.example 的 APP_URL 是 http://localhost:8000，Sail 實際開在 80 埠；沒改，要不要改先問使用者
- 綠界測試地圖固定回全家板橋板農店 002816，這間門市可以直接建單，不一定要用文件上的 006598
- MS6-A2（地圖選門市並存回訂單）已由 AI 用內建瀏覽器走過一次，使用者自己還沒手動驗收
- MS4-A2（綠界測試卡付款到付款完成頁）仍待使用者手動驗收
- 開發資料庫除了 SESSION-011 記的模擬蝦皮訂單，又多了訂單 MO2612150048314236（手工冷製皂 1 件，庫存扣 1，已建物流單）；demo 前要重灌假資料，動手前先問使用者
- 測試裡的全域 helper 新增：CvsStoreSelectionTest（cvsStoreUrl、cvsMapFields、cvsMapResult）、EcpayShipmentCreateTest（shipmentCreateSuccessBody、createShipmentAs）；舊的見 SESSION-009 到 SESSION-011，新測試檔不要用同名函式
- 沿用尚未處理：後台時間看起來是 UTC；匯入 CSV 只處理 UTF-8；付款失敗或逾時未付不回補庫存；後台庫存頁仍是占位；403 頁是英文；以 root 跑 artisan 時 storage 擁有者是 root（`docker compose exec -T laravel.test chown -R sail:sail storage`）；README 本機啟動沒從乾淨 clone 跑過；Vite 警告缺少 fontaine；config.platform.php 修補版號待 MS9 確認
- 在 Git Bash 執行 docker 指令時，別用 `| tail` 判斷成敗，要看 `${PIPESTATUS[0]}`；對 docker exec 傳 `/tmp/...` 要先 `export MSYS_NO_PATHCONV=1`；用 python 改寫檔案時要加 `newline='\n'`

## 新視窗開場提示
```text
請依專案規則檔的施工協議開工。先讀 docs/progress.json，再讀交接清單 docs/sessions/SESSION-012-MS6.md，接著讀 docs/PLAN.md 的 MS6，複述本 session 目標後再動手。本 session 從 MS6-T4 開始，MS6-T1 到 T3 已完成。.env 被權限設定擋住，需要改 .env 時寫說明檔到 ../dev-notes/ 請使用者自己加；.env.example 由 AI 用編輯工具修改。每完成一個任務都要照交接清單「決策紀錄」的規定，把實際指令追加到 ../dev-notes/build-log.md（專案資料夾的上一層）。寫進專案的說明一律用通用說法，push 由使用者自己執行，AI 只列指令。
```
