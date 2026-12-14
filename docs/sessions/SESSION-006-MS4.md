# 交接清單 SESSION-006

## 基本資訊
- 里程碑：MS4
- 日期：2026-12-14
- 觸發原因：用量門檻

## 本 session 完成
- MS4-T1：官網下單頁。`Storefront\CheckoutController`（GET /shop、POST /shop/orders、GET /shop/orders/{order_no}）、`app/Services/Orders/WebsiteOrderService::place()`、`resources/views/storefront/` 的 layout、checkout、order 三個 view；tests/Feature/Payment/StorefrontCheckoutTest.php 14 支；瀏覽器實測下單成功、扣庫存、無簽章 403（0575e00）

## 目前狀態
- 測試：通過（`docker compose exec -T laravel.test php artisan test`：82 passed，437 assertions）
- 最後 commit：0575e00（MS4-T1，main 分支，本機，未 push）；本交接清單在其後另一個 commit
- 半改檔案：無
- 交接依據：代理指標「讀過或改過的檔案超過 25 個」成立，且剛好停在 MS4-T1 檢查點

## 未完成與下一步
- 下一個任務：MS4-T2
- 第一個動作：確認 `docker compose ps` 三個服務都在跑，跑 `docker compose exec -T laravel.test php artisan test` 確認 82 passed；接著查綠界 AIO 金流測試環境的送單參數與 CheckMacValue 算法（可用 ecpay skill），在 app/Services/Payment/ 寫送單與檢查碼產生，公開測試帳號的特店編號、HashKey、HashIV 放 config/services.php 讀環境變數，並用編輯工具在 .env.example 加對應的空白或公開測試值欄位

## 決策紀錄
- 建單邏輯放在 files_in_scope 以外新增的 `app/Services/Orders/WebsiteOrderService.php`（使用者同意），理由是 SDD 規定商業邏輯放 app/Services/、Controller 只收請求；之後 MS5 匯入可以比照
- MS4-T1 的測試放在範圍內的 tests/Feature/Payment/StorefrontCheckoutTest.php（使用者同意），沒有另開 tests/Feature/Storefront/
- .env.example 由 AI 用編輯工具（不是終端機指令）修改（使用者同意，MS4-T2 適用）
- 官網訂單的 order_no 格式：MO＋年月日時分秒＋4 位亂數，共 18 碼英數字，在綠界特店交易編號 20 碼上限內，T2 可以直接當 MerchantTradeNo 或作為基礎
- 建單、寫品項、扣庫存在同一個 DB::transaction 裡，reserve 只呼叫一次；庫存不足時整張訂單回滾，Controller 把例外轉成 quantities 欄位的驗證錯誤，回下單頁顯示
- 單價與總額一律用資料庫商品價格計算，前端送來的金額忽略；數量欄空白當 0，單品上限 10 件（CheckoutController::MAX_QUANTITY），商品 id 不存在整筆退回
- 訂單頁不需登入，改用 signed 簽章網址防止改網址看別人的訂單；非官網通路的訂單即使有簽章也回 404；POST /shop/orders 掛 throttle:10,1
- 下單頁沿用登入頁的輸入框樣式（專案沒有裝 Tailwind forms 外掛，要寫 border 才看得到框線）
- 做過「故意改壞」驗證：拿掉 reserve、拿掉交易、單價寫死 1、拿掉 signed，對應測試都會失敗，還原後全部通過
- 施工紀錄規定沿用：每完成一個任務（檢查點），把實際指令追加到 `../dev-notes/build-log.md`（專案資料夾的上一層，不進 git）。本 session 已寫 MS4-T1
- push 由使用者自己執行，AI 只列指令：`git push origin main`
- 寫進專案的說明一律用通用說法，不寫本機路徑、磁碟槽、個人電腦狀況
- 角色權限對照仍待使用者確認（同 SESSION-004）

## 已知問題與風險
- 開發資料庫的限量商品 LTD-001 已被瀏覽器實測訂單買走，庫存 0；demo「搶最後一件」前要重灌假資料（DemoOrderSeeder 遇到已有商品會整支跳過，需要先清資料，動手前先問使用者）
- 庫存不足的錯誤訊息只有自動化測試驗過，瀏覽器沒走到（下單頁輸入框上限等於剩餘庫存）
- InventoryService::reserve 沒有防重複呼叫；MS4-T3 付款通知流程不要再呼叫 reserve
- 付款失敗或逾時未付的訂單目前不會回補庫存，PLAN 沒有這個任務；要不要做、放哪個里程碑先問使用者
- 後台庫存頁（admin.inventory）仍是占位 closure，放哪個里程碑先問使用者（同 SESSION-005）
- 容器內 Vite dev 通常已在跑，再執行 `npm run dev` 會因 command lock 失敗，可忽略；瀏覽器自動化時要先 read_page 取得 ref 再點擊
- 用 python 改寫檔案時，Windows 預設會寫成 CRLF；要加 `newline='\n'` 或 `newline=''`
- 沿用 SESSION-004、005 尚未處理：403 頁是 Laravel 預設英文；以 root 跑 artisan 時 storage 擁有者是 root（`docker compose exec -T laravel.test chown -R sail:sail storage`）；APP_URL 與實際服務的 port 不一致（綠界回傳網址會用到，T2 要留意）；README 的本機啟動沒從乾淨 clone 跑過；Vite 警告缺少選用套件 fontaine；config.platform.php 修補版號待 MS9 確認
- 在 Git Bash 執行 docker 指令時，別用 `| tail` 判斷成敗，要看 `${PIPESTATUS[0]}`

## 新視窗開場提示
```text
請依專案規則檔的施工協議開工。先讀 docs/progress.json，再讀交接清單 docs/sessions/SESSION-006-MS4.md，接著讀 docs/PLAN.md 的 MS4，複述本 session 目標後再動手。本 session 從 MS4-T2 開始，MS4-T1 已完成。.env.example 由 AI 用編輯工具修改，不要用終端機指令碰它。每完成一個任務都要照交接清單「決策紀錄」的規定，把實際指令追加到 ../dev-notes/build-log.md（專案資料夾的上一層）。寫進專案的說明一律用通用說法，push 由使用者自己執行，AI 只列指令。
```
