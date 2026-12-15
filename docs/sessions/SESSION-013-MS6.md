# 交接清單 SESSION-013

## 基本資訊
- 里程碑：MS6
- 日期：2026-12-15
- 觸發原因：里程碑完成

## 本 session 完成
- MS6-T4：物流狀態加上配送中、已到店、已取貨三段，只能單向推進。後台物流頁在建單後顯示「【測試用】改為「下一個狀態」」按鈕，只改本機資料、不呼叫綠界，同時同步訂單出貨狀態。新增 ShipmentStatusTest，用瀏覽器把一筆已建單的訂單推到已取貨（3cd791d）

## 目前狀態
- 測試：通過（MS6-A1 `docker compose exec -T laravel.test php artisan test --filter=Shipment`：38 passed，150 assertions；全套 `docker compose exec -T laravel.test php artisan test`：193 passed，997 assertions）
- 最後 commit：3cd791d（MS6-T4，main 分支，本機，未 push）；本交接清單在其後另一個 commit
- 半改檔案：無

## 未完成與下一步
- 下一個任務：里程碑完成
- 第一個動作：MS7 開工。先用 `docker compose ps` 確認三個服務都在跑，再跑 `docker compose exec -T laravel.test php artisan test`，確認 193 passed（全套約 110 秒，工具逾時要拉長或放背景）。接著讀 PLAN 的 MS7 和 SDD 的通知章節，再複述 MS7 目標給使用者確認

## 決策紀錄
- 物流狀態由使用者決定採三段單向：created → in_transit（配送中）→ arrived（已到店）→ picked_up（已取貨），不做「未取退回」。這是本專案自訂的模擬狀態，不是綠界貨態代碼。流程定義在 Shipment::NEXT_STATUS
- 使用者決定推進時同步訂單出貨狀態：配送中改成 orders.shipping_status=shipped，已取貨改成 delivered，已到店不改；訂單主狀態 orders.status 不動。對照表在 Shipment::ORDER_SHIPPING_STATUS。Order.php 不在 MS6 範圍內，只寫欄位，沒有改 model
- 推進邏輯放在 app/Services/Logistics/ShipmentStatusService.php。表單帶著畫面上看到的目前狀態（from）送出，和資料庫不同就不推進，避免連按兩次跳兩關；資料列用 lockForUpdate 鎖住
- 路由 POST /admin/shipments/{shipment}/advance-status，can:shipments.manage、throttle:30,1
- 驗證時 AI 用瀏覽器在開發資料庫把訂單 MO2612150048314236 從已建立物流單推到已取貨，訂單出貨狀態因此變成 delivered（只改本機，綠界那邊沒有變化）
- 施工紀錄規定沿用：每完成一個任務（檢查點），把實際指令追加到 `../dev-notes/build-log.md`（專案資料夾的上一層，不進 git）。本 session 已寫 MS6-T4
- .env 被使用者的權限設定 deny，需要改時由 AI 在專案上一層的 dev-notes 寫說明檔，使用者自己加；.env.example 由 AI 用編輯工具修改。MS6-T4 沒有新增設定
- 執行 Bash 時，指令文字只要含有 .env 字樣就會被使用者的 hook 擋下；寫含這個字樣的內容要用編輯工具
- push 由使用者自己執行，AI 只列指令：`git push origin main`
- 寫進專案的說明一律用通用說法，不寫本機路徑、磁碟槽、個人電腦狀況
- 角色權限對照仍待使用者確認（同 SESSION-004）

## 已知問題與風險
- MS7-T4 的「出貨事件」最自然的觸發點是 ShipmentStatusService 推進到配送中的時候，但 app/Services/Logistics/ 不在 MS7 的 files_in_scope。開工時要先問使用者：擴大範圍，或改用 Laravel 事件、由 MS7 範圍內的程式監聽
- 未付款的訂單目前也能選門市、建物流單、推進到已取貨，沒有檢查付款狀態（開發資料的 MO2612150048314236 就是「未付款」加「已送達」）；SDD／PLAN 沒寫，要不要擋先問使用者
- 本機 Vite 開發伺服器沒開（瀏覽器對 localhost:5173 出現 ERR_EMPTY_RESPONSE），後台頁面沒有樣式，功能正常；要嘛開 `npm run dev`，要嘛 build 並移除 public/hot，動手前先問使用者
- 選店回傳的門市代號目前接受 1～10 碼英數，綠界建單參數 ReceiverStoreID 文件寫上限 6 碼；全家本島 6 碼沒問題，其他通路要注意
- .env.example 的 APP_URL 是 http://localhost:8000，Sail 實際開在 80 埠；沒改，要不要改先問使用者
- MS6-A2（地圖選門市並存回訂單）已由 AI 用內建瀏覽器走過一次，使用者自己還沒手動驗收
- MS4-A2（綠界測試卡付款到付款完成頁）仍待使用者手動驗收
- 開發資料庫有模擬蝦皮訂單（SESSION-011）與訂單 MO2612150048314236（已建物流單、已推到已取貨）；demo 前要重灌假資料，動手前先問使用者
- 國內物流檢查碼（MD5）和金流那支（SHA256）沒有共用，要不要合併由使用者決定（同 SESSION-012）
- 測試裡的全域 helper 新增：ShipmentStatusTest（advanceShipmentAs）；舊的見 SESSION-009 到 SESSION-012，新測試檔不要用同名函式
- 沿用尚未處理：後台時間看起來是 UTC；匯入 CSV 只處理 UTF-8；付款失敗或逾時未付不回補庫存；後台庫存頁仍是占位；403 頁是英文；以 root 跑 artisan 時 storage 擁有者是 root（`docker compose exec -T laravel.test chown -R sail:sail storage`）；README 本機啟動沒從乾淨 clone 跑過；Vite 警告缺少 fontaine；config.platform.php 修補版號待 MS9 確認
- 在 Git Bash 執行 docker 指令時，別用 `| tail` 判斷成敗，要看 `${PIPESTATUS[0]}`；對 docker exec 傳 `/tmp/...` 要先 `export MSYS_NO_PATHCONV=1`；用 python 改寫檔案時要加 `newline='\n'`

## 新視窗開場提示
```text
請依專案規則檔的施工協議開工。先讀 docs/progress.json，再讀交接清單 docs/sessions/SESSION-013-MS6.md，接著讀 docs/PLAN.md 的 MS7，複述本 session 目標後再動手。本 session 從 MS7-T1 開始，MS6 已全部完成。.env 被權限設定擋住，需要改 .env 時寫說明檔到 ../dev-notes/ 請使用者自己加；.env.example 由 AI 用編輯工具修改。每完成一個任務都要照交接清單「決策紀錄」的規定，把實際指令追加到 ../dev-notes/build-log.md（專案資料夾的上一層）。寫進專案的說明一律用通用說法，push 由使用者自己執行，AI 只列指令。
```
