# 多通路訂單整合後台：開發計畫（PLAN）

規則：一個 session 只做一個里程碑；停工只能停在檢查點（任務完成、測試通過、無半改檔）。
session 用量接近 70% 且停在檢查點時寫交接清單，開新視窗接續。

| 里程碑 | 標題 | 依賴 | 任務數 |
|---|---|---|---|
| MS1 | 環境與專案骨架 | 無 | 5 |
| MS2 | 登入與三角色權限 | MS1 | 5 |
| MS3 | 訂單與共用庫存 | MS2 | 4 |
| MS4 | 官網下單與綠界金流 | MS3 | 5 |
| MS5 | 蝦皮、momo 模擬訂單匯入 | MS4 | 4 |
| MS6 | 綠界物流 | MS5 | 4 |
| MS7 | LINE 與 Email 通知 | MS6 | 5 |
| MS8 | 報表與 ERP 匯出 | MS7 | 3 |
| MS9 | demo 上線 | MS8 | 5 |
| MS10 | 文件收尾 | MS9 | 4 |
| MS11 | 庫存頁與補貨 | MS10 | 3 |

## MS1｜環境與專案骨架

目標：本機 Docker 能跑 Laravel 13，PHP 8.4 與 MySQL 8.0 版本和主機一致，Pest 測試在 MySQL 上跑通。

依賴：無。涵蓋功能：無。

可修改範圍（files_in_scope）：

- `compose.yaml`
- `composer.json`
- `composer.lock`
- `package.json`
- `package-lock.json`
- `vite.config.js`
- `.gitattributes`
- `.editorconfig`
- `.gitignore`
- `.env.example`
- `phpunit.xml`
- `config/database.php`
- `resources/css/`
- `resources/js/`
- `resources/views/`
- `tests/`
- `README.md`
- `AI_WORKFLOW.md`
- `AI_LOG.md`

任務（每個任務完成＝一個檢查點）：

- [ ] MS1-T1：建立 Laravel 13 專案與 Sail 的 compose.yaml（PHP 8.4、MySQL 8.0、Mailpit），以 docker compose 指令操作，不用 sail 腳本
- [ ] MS1-T2：composer.json 設 config.platform.php 為 8.4；加 .gitattributes（eol=lf）與 .editorconfig；git init 並做第一個 commit
- [ ] MS1-T3：測試資料庫改用 MySQL 的 testing 資料庫，Pest 範例測試跑通
- [ ] MS1-T4：設定 Tailwind CSS、Alpine.js、Vite，實測熱更新；偵測不到掛載資料夾的檔案變動就開 Vite 輪詢
- [ ] MS1-T5：建立 README、AI_WORKFLOW.md、AI_LOG.md 骨架；列出建 GitHub repo 與 push 的指令，由使用者自己執行

| 驗收 | 標準 | 驗證方式 |
|---|---|---|
| MS1-A1 | 容器內 PHP 版本是 8.4 | `docker compose exec laravel.test php -v` |
| MS1-A2 | Laravel 版本是 13 | `docker compose exec laravel.test php artisan --version` |
| MS1-A3 | 測試在 MySQL 上通過 | `docker compose exec laravel.test php artisan test` |

## MS2｜登入與三角色權限

目標：老闆、客服、倉管三組帳號能登入，後台動作依角色由 Policy 擋下，有權限測試證明。

依賴：MS1。涵蓋功能：F1 登入與三角色、F11 三個關鍵測試。

可修改範圍（files_in_scope）：

- `app/Models/User.php`
- `app/Models/Role.php`
- `app/Models/Permission.php`
- `app/Policies/`
- `app/Providers/AppServiceProvider.php`
- `app/Http/Controllers/Auth/`
- `app/Http/Middleware/`
- `bootstrap/app.php`
- `routes/web.php`
- `database/migrations/`
- `database/seeders/`
- `database/factories/`
- `resources/views/auth/`
- `resources/views/layouts/`
- `tests/Feature/Permission/`

任務（每個任務完成＝一個檢查點）：

- [ ] MS2-T1：建立 roles、permissions、permission_role 資料表，users 加 role_id，寫三種角色與權限的預設資料
- [ ] MS2-T2：登入、登出頁（Blade），不用套件
- [ ] MS2-T3：用 Gate 與 Policy 實作權限檢查，後台路由套 middleware
- [ ] MS2-T4：後台版面與選單依角色顯示
- [ ] MS2-T5：權限測試：客服帳號直接打倉管才能用的網址會被擋下（故事 3）

| 驗收 | 標準 | 驗證方式 |
|---|---|---|
| MS2-A1 | 權限測試通過 | `docker compose exec laravel.test php artisan test --filter=Permission` |
| MS2-A2 | 三組帳號各自登入，看到的選單不同 | 手動：用三組預設帳號依序登入後台比對選單 |

## MS3｜訂單與共用庫存

目標：三通路共用一份庫存，統一訂單列表可篩選，同時搶最後一件不會賣超。

依賴：MS2。涵蓋功能：F4 統一訂單列表、F5 共用庫存與防超賣、F11 三個關鍵測試。

可修改範圍（files_in_scope）：

- `app/Models/Product.php`
- `app/Models/Order.php`
- `app/Models/OrderItem.php`
- `app/Models/StockMovement.php`
- `app/Services/Inventory/`
- `app/Http/Controllers/Admin/`
- `app/Policies/`
- `routes/web.php`
- `database/migrations/`
- `database/factories/`
- `database/seeders/`
- `resources/views/admin/`
- `tests/Feature/Inventory/`
- `tests/Feature/Orders/`

任務（每個任務完成＝一個檢查點）：

- [ ] MS3-T1：建立 products、orders、order_items、stock_movements 資料表、factory 與假資料
- [ ] MS3-T2：InventoryService：交易中依商品 id 排序後 lockForUpdate 扣庫存，不足就整筆不扣並丟例外，寫庫存異動紀錄
- [ ] MS3-T3：統一訂單列表，可依通路、訂單狀態篩選
- [ ] MS3-T4：超賣測試：庫存剩 1 件、兩筆訂單同時扣，只有一筆成功（故事 1）

| 驗收 | 標準 | 驗證方式 |
|---|---|---|
| MS3-A1 | 超賣測試通過 | `docker compose exec laravel.test php artisan test --filter=Oversell` |
| MS3-A2 | 訂單列表可以依通路篩選 | 手動：以老闆帳號登入，在訂單列表切換通路篩選 |

## MS4｜官網下單與綠界金流

目標：官網可以下單並用綠界測試環境付款，付款通知重複送來也不會重複入帳。

依賴：MS3。涵蓋功能：F2 官網下單頁、F6 綠界金流、F11 三個關鍵測試。

可修改範圍（files_in_scope）：

- `app/Http/Controllers/Storefront/`
- `app/Http/Controllers/Admin/`
- `app/Services/Payment/`
- `app/Models/PaymentTransaction.php`
- `config/services.php`
- `.env.example`
- `bootstrap/app.php`
- `routes/web.php`
- `database/migrations/`
- `resources/views/storefront/`
- `resources/views/admin/`
- `tests/Feature/Payment/`

任務（每個任務完成＝一個檢查點）：

- [ ] MS4-T1：官網下單頁（Blade＋Alpine.js），建單並扣庫存
- [ ] MS4-T2：綠界測試環境送單與 CheckMacValue，使用公開測試帳號，金鑰只放 .env
- [ ] MS4-T3：付款通知端點：驗證檢查碼、綠界交易編號唯一、重複通知回 1|OK 但不重複入帳；端點排除 CSRF
- [ ] MS4-T4：後台金流紀錄頁
- [ ] MS4-T5：冪等測試：同一筆帶正確檢查碼的模擬通知送兩次，只入帳一次（故事 2）

| 驗收 | 標準 | 驗證方式 |
|---|---|---|
| MS4-A1 | 冪等測試通過 | `docker compose exec laravel.test php artisan test --filter=PaymentIdempotency` |
| MS4-A2 | 用綠界測試卡付款能到付款完成頁 | 手動：本機下單後用綠界公開測試卡付款；伺服器端付款通知要等 MS9 上線後才會真的送到 |

## MS5｜蝦皮、momo 模擬訂單匯入

目標：兩個通路的模擬訂單能匯入統一列表，重複匯入同一份檔案不會產生重複訂單。

依賴：MS4。涵蓋功能：F3 蝦皮、momo 模擬訂單匯入。

可修改範圍（files_in_scope）：

- `app/Services/Channels/`
- `app/Models/ImportBatch.php`
- `app/Http/Controllers/Admin/`
- `routes/web.php`
- `database/migrations/`
- `database/mock-data/`
- `resources/views/admin/`
- `tests/Feature/Import/`
- `README.md`

任務（每個任務完成＝一個檢查點）：

- [ ] MS5-T1：準備蝦皮、momo 模擬訂單檔，檔名與內容標明「模擬」，全部假資料
- [ ] MS5-T2：ChannelImporter 介面與兩個實作，轉成統一的 Order 並扣共用庫存
- [ ] MS5-T3：匯入頁與 import_batches 紀錄（成功、失敗筆數與錯誤明細）；通路＋通路訂單號唯一
- [ ] MS5-T4：匯入測試：同一份檔案匯入兩次不產生重複訂單；README 標明蝦皮、momo 為模擬

| 驗收 | 標準 | 驗證方式 |
|---|---|---|
| MS5-A1 | 匯入測試通過 | `docker compose exec laravel.test php artisan test --filter=Import` |

## MS6｜綠界物流

目標：訂單能選超商門市並建立物流單，狀態可用測試用按鈕推進。

依賴：MS5。涵蓋功能：F7 綠界物流。

可修改範圍（files_in_scope）：

- `app/Services/Logistics/`
- `app/Models/Shipment.php`
- `app/Http/Controllers/Admin/`
- `app/Http/Controllers/Storefront/`
- `config/services.php`
- `.env.example`
- `bootstrap/app.php`
- `routes/web.php`
- `database/migrations/`
- `resources/views/admin/`
- `resources/views/storefront/`
- `tests/Feature/Shipment/`
- `docs/`

任務（每個任務完成＝一個檢查點）：

- [ ] MS6-T1：先查綠界物流文件，確認選店結果與物流單建立在本機能不能收到回應，結論記進 docs/
- [ ] MS6-T2：超商地圖選店，存門市代號與名稱
- [ ] MS6-T3：用綠界測試環境建立物流單
- [ ] MS6-T4：物流狀態用標明「測試用」的按鈕推進，寫物流狀態測試

| 驗收 | 標準 | 驗證方式 |
|---|---|---|
| MS6-A1 | 物流測試通過 | `docker compose exec laravel.test php artisan test --filter=Shipment` |
| MS6-A2 | 能在地圖選一間門市並存回訂單 | 手動：本機下單選超商取貨，於綠界測試地圖選門市後確認訂單頁顯示門市 |

## MS7｜LINE 與 Email 通知

目標：付款完成、出貨時同步送出 LINE 與 Email，每次都有通知紀錄，低庫存會提醒。

依賴：MS6。涵蓋功能：F8 LINE 與 Email 通知、F14 低庫存提醒。

可修改範圍（files_in_scope）：

- `app/Services/Notifications/`
- `app/Models/NotificationLog.php`
- `app/Mail/`
- `app/Http/Controllers/Admin/`
- `app/Services/Inventory/`
- `config/services.php`
- `.env.example`
- `routes/web.php`
- `database/migrations/`
- `resources/views/admin/`
- `resources/views/mail/`
- `tests/Feature/Notification/`

任務（每個任務完成＝一個檢查點）：

- [ ] MS7-T1：Notifier 與 notification_logs，同步送出、成功失敗都記錄
- [ ] MS7-T2：Email 通知，本機用 Mailpit 收信
- [ ] MS7-T3：LINE Messaging API 推播；官方帳號由使用者自己申請並加好友，Channel token 只放 .env
- [ ] MS7-T4：付款完成、出貨兩個事件觸發通知；後台通知紀錄頁
- [ ] MS7-T5：低庫存提醒：低於門檻時後台提示並發通知

| 驗收 | 標準 | 驗證方式 |
|---|---|---|
| MS7-A1 | 通知測試通過（外部 HTTP 用 fake） | `docker compose exec laravel.test php artisan test --filter=Notification` |
| MS7-A2 | Mailpit 與使用者的 LINE 都收到通知 | 手動：本機完成一筆付款，到 Mailpit 與自己的 LINE 確認，通知紀錄頁有兩筆 |

## MS8｜報表與 ERP 匯出

目標：後台能看依通路與期間的報表，並匯出自訂欄位的 ERP CSV。

依賴：MS7。涵蓋功能：F9 報表、F10 ERP 匯出。

可修改範圍（files_in_scope）：

- `app/Services/Reports/`
- `app/Services/Export/`
- `app/Http/Controllers/Admin/`
- `routes/web.php`
- `resources/views/admin/`
- `tests/Feature/Export/`
- `tests/Feature/Reports/`
- `docs/erp-export.md`

任務（每個任務完成＝一個檢查點）：

- [ ] MS8-T1：報表頁：依通路、期間的訂單數與銷售額
- [ ] MS8-T2：ERP 匯出 CSV，欄位為自訂格式，定義寫在 docs/erp-export.md
- [ ] MS8-T3：匯出與報表測試

| 驗收 | 標準 | 驗證方式 |
|---|---|---|
| MS8-A1 | 匯出測試通過 | `docker compose exec laravel.test php artisan test --filter=Export` |
| MS8-A2 | 報表數字與訂單列表一致 | 手動：以老闆帳號選一段期間，比對報表與訂單列表筆數 |

## MS9｜demo 上線

目標：orders.brian4ai.com 可以打開，三組 demo 帳號可登入，資料每天自動重設。

依賴：MS8。涵蓋功能：F12 demo 上線。

可修改範圍（files_in_scope）：

- `app/Console/Commands/`
- `routes/console.php`
- `database/seeders/`
- `scripts/`
- `docs/DEPLOY.md`
- `.env.example`

任務（每個任務完成＝一個檢查點）：

- [ ] MS9-T1：每天重設資料的 artisan 指令與三組 demo 帳號的 seeder
- [ ] MS9-T2：本機打包腳本：composer install --no-dev、npm run build，產生含 vendor/ 與 public/build/、不含 .env、node_modules/、.git/、tests/ 的 zip
- [ ] MS9-T3：docs/DEPLOY.md：子網域（先在 cPanel 建子網域讓 AutoSSL 簽好，再到 Cloudflare 加記錄）、建資料庫、上傳解壓、.env、Cron 跑 migrate 與每天重設；不寫主機帳號、IP 等私密資料
- [ ] MS9-T4：使用者同意後，由使用者依 DEPLOY.md 上傳與設定，AI 只列步驟
- [ ] MS9-T5：上線驗收，包含真實的綠界付款通知

| 驗收 | 標準 | 驗證方式 |
|---|---|---|
| MS9-A1 | demo 上線可用 | 手動：開 https://orders.brian4ai.com，三組帳號登入、測試卡付款、選門市、通知紀錄頁有資料 |

## MS10｜文件收尾

目標：README 三個故事連到對應測試，AI 紀錄整理完成，可以拿去面試。

依賴：MS9。涵蓋功能：F13 文件與 AI 紀錄、F11 三個關鍵測試。

可修改範圍（files_in_scope）：

- `README.md`
- `AI_WORKFLOW.md`
- `AI_LOG.md`
- `docs/`

任務（每個任務完成＝一個檢查點）：

- [ ] MS10-T1：README 寫三個故事（不會賣超、付款通知不重複入帳、權限照角色走），各連到測試檔
- [ ] MS10-T2：README 寫 demo 網址、三組 demo 帳號、本機啟動方式、標明蝦皮與 momo 為模擬
- [ ] MS10-T3：整理 AI_WORKFLOW.md 與 AI_LOG.md
- [ ] MS10-T4：寫 2～3 分鐘錄影腳本，全部測試跑一次

| 驗收 | 標準 | 驗證方式 |
|---|---|---|
| MS10-A1 | 全部測試通過 | `docker compose exec laravel.test php artisan test` |
| MS10-A2 | 錄影完成 | 手動：依錄影腳本錄 2～3 分鐘影片 |

## MS11｜庫存頁與補貨

目標：後台庫存頁列出每個商品的庫存，老闆與倉管可以補貨，每次補貨都留下庫存異動紀錄。

依賴：MS10。涵蓋功能：F5 共用庫存與防超賣（補上補貨入口）。

不做：付款失敗回補庫存、手動減少庫存（盤點、報廢）、新增或編輯商品、修改低庫存門檻、記錄補貨的操作人。不改資料表。

開發方式：在 `ms11-inventory-restock` 分支施工，每個任務一個 commit，整個里程碑開一個 PR 合併進 `main`。push、開 PR 與合併由使用者執行。

可修改範圍（files_in_scope）：

- `app/Services/Inventory/`
- `app/Http/Controllers/Admin/`
- `app/Models/StockMovement.php`
- `routes/web.php`
- `resources/views/admin/`
- `resources/views/layouts/admin.blade.php`
- `tests/Feature/Inventory/`
- `docs/SDD.md`
- `README.md`
- `AI_LOG.md`

任務（每個任務完成＝一個檢查點）：

- [ ] MS11-T1：`InventoryService::restock()`：鎖住商品列後加庫存，並寫一筆 `reason = adjust` 的異動紀錄；數量必須是正整數；附測試，SDD 的介面契約補上這個方法
- [ ] MS11-T2：庫存頁（`inventory.view`）：列出 SKU、商品名稱、庫存、門檻、是否低庫存，以及最近的庫存異動；取代占位頁，並移除不再使用的占位頁程式；附測試
- [ ] MS11-T3：補貨表單（`inventory.update`）：每次補 1～9999 件，同一張表單重複送出只加一次；客服看不到表單，直接送出請求回 403；附測試，並更新 README 與 AI_LOG 裡「庫存頁是占位頁」的說明

| 驗收 | 標準 | 驗證方式 |
|---|---|---|
| MS11-A1 | 庫存測試通過，包含補貨、重複送出、權限與原有的超賣測試 | `docker compose exec laravel.test php artisan test --filter=Inventory` |
| MS11-A2 | 全部測試通過 | `docker compose exec laravel.test php artisan test` |
| MS11-A3 | 補貨後庫存與異動紀錄一致，超過門檻後低庫存橫幅不再列出該商品 | 手動：以倉管帳號對一個低庫存商品補貨，確認庫存數字、異動紀錄與橫幅；再用客服帳號確認看得到庫存、沒有補貨表單 |
