# 多通路訂單整合後台：系統設計規格（SDD）

版本 0.1.0，建立於 2026-12-12，專案類型 web-development。

## 1. 專案概述

一家小品牌同時在自家官網、蝦皮、momo 賣東西，所有訂單收進同一個後台，統一處理出貨、庫存、付款、通知與報表。

要解決的問題：多通路各自一套後台，訂單要分開處理，庫存各算各的容易賣超，付款、出貨、通知與報表都要人工對齊。

## 2. 使用者與成功標準

使用者：老闆、客服、倉管、面試官（透過 demo 網址與 GitHub 檢視作品）。

成功標準：demo 網址可以打開，三組帳號可以登入；測試卡可以付款，超商地圖可以選門市，通知紀錄頁有資料；GitHub 上有 README、三個故事、三個關鍵測試、至少 8 個 PR、兩份 AI 紀錄；一段 2～3 分鐘的錄影。

## 3. 功能範圍

### 必備

| 編號 | 功能 | 說明 |
|---|---|---|
| F1 | 登入與三角色 | 老闆、客服、倉管三種角色，畫面與操作依角色權限顯示與阻擋。 |
| F2 | 官網下單頁 | 簡單的官網下單頁，產生官網通路的訂單。 |
| F3 | 蝦皮、momo 模擬訂單匯入 | 用模擬訂單檔或模擬 API 匯入，README 標明是模擬的。 |
| F4 | 統一訂單列表 | 三個通路的訂單在同一個列表，可依通路、狀態篩選。 |
| F5 | 共用庫存與防超賣 | 三個通路共用一份庫存，同時搶最後一件時不會賣超。 |
| F6 | 綠界金流 | 綠界測試環境付款，付款通知冪等處理、不重複入帳，有金流紀錄頁。 |
| F7 | 綠界物流 | 超商門市地圖選店、建立物流單，物流狀態用標明「測試用」的按鈕模擬。 |
| F8 | LINE 與 Email 通知 | LINE Messaging API 加 Email 通知，有通知紀錄頁。 |
| F9 | 報表 | 依通路、期間的銷售與訂單報表。 |
| F10 | ERP 匯出 | 把訂單匯出成 ERP 可匯入的檔案格式。 |
| F11 | 三個關鍵測試 | 不會賣超、付款通知不重複入帳、權限照角色走，各有自動化測試。 |
| F12 | demo 上線 | 部署到 orders.brian4ai.com，每天重設資料，三組 demo 帳號；部署前要使用者同意。 |
| F13 | 文件與 AI 紀錄 | README 三個故事、AI_WORKFLOW.md、AI_LOG.md。 |

### 建議

| 編號 | 功能 | 說明 |
|---|---|---|
| F14 | 低庫存提醒 | 庫存低於門檻時在後台提示並發通知。 |

### 可選

| 編號 | 功能 | 說明 |
|---|---|---|
| F15 | 多店家 | 一個後台管理多個品牌或店家。 |
| F16 | n8n 串接 | 用 n8n 做通知或匯出的自動化流程。 |

延後處理：F15、F16。

### 不做的事

- 不做會員、購物車、優惠券這類完整購物前台
- 不串接真的蝦皮、momo API
- 不接綠界正式環境
- 不做電子發票
- 不做訂單 AI 助理（中期作品）
- 不做多店家、n8n 串接（已延後）

## 4. 技術棧（唯一來源）

本節是技術選型的唯一來源，PLAN 與任何規則檔都不得另立技術棧。

- 前端：Blade、Tailwind CSS、Alpine.js、Vite
- 後端：PHP 8.4、Laravel 13
- 資料：MySQL 8.0（本機用 Docker 容器，主機是 MySQL 8.0）；測試也跑在 MySQL 上，不用 SQLite。主機不提供 Redis，cache、session 用 file 或 database driver。
- 部署：本機：Windows 上的 Docker Desktop，使用 Sail 產生的 compose.yaml（PHP 8.4、MySQL 8.0、Mailpit），以 docker compose 指令操作。demo：使用者自有的 cPanel 虛擬主機，子網域 orders.brian4ai.com 的根目錄指到專案的 public/；主機沒有 SSH 與 Git，所以在本機 build 後打包 zip（含 vendor/、public/build/）上傳，artisan 指令與每天重設資料用 cPanel Cron 執行。
- 測試：Pest

選型理由：Laravel 13 是現行版，貼近求職市場；PHP 與 MySQL 版本和主機一致，避免上傳後才壞；超賣測試要靠資料庫列鎖，所以測試跑 MySQL；權限用內建 Gate 與 Policy 自己設計，才有故事可講；虛擬主機不能常駐程式，所以通知同步送出、不用佇列。

AI 在本專案扮演的角色：資深 Laravel 工程師兼教練：每一步說明在做什麼、為什麼這樣做；對外動作（push、部署、建帳號）只列指令，不自己執行。。

## 5. 架構

單一 Laravel 應用，分前台（官網下單頁）與後台（訂單、庫存、金流、物流、通知、報表、匯出）。各通路訂單一律先轉成同一種 Order，後續流程不分通路。商業邏輯放 app/Services/，Controller 只負責接收請求與回應。

### 模組

| 編號 | 模組 | 職責 | 路徑 |
|---|---|---|---|
| M1 | 認證與權限 | 登入、角色、權限、Gate 與 Policy；每個後台動作都經 Policy 檢查，不只藏按鈕 | `app/Policies/`、`app/Models/Role.php`、`app/Models/Permission.php`、`app/Http/Controllers/Auth/` |
| M2 | 訂單 | 統一訂單列表、篩選、狀態流轉 | `app/Models/Order.php`、`app/Models/OrderItem.php`、`app/Http/Controllers/Admin/` |
| M3 | 通路匯入 | 蝦皮、momo 模擬訂單轉成 Order；通路＋通路訂單號唯一，重複匯入不產生重複訂單 | `app/Services/Channels/`、`database/mock-data/` |
| M4 | 庫存 | 交易中依商品 id 排序後 lockForUpdate 扣庫存，防超賣並寫庫存異動紀錄 | `app/Services/Inventory/` |
| M5 | 金流 | 綠界測試環境付款、接收付款通知（綠界交易編號唯一、重複通知回 1|OK 但不重複入帳）、金流紀錄頁 | `app/Services/Payment/` |
| M6 | 物流 | 超商地圖選店、建立物流單、標明「測試用」的狀態按鈕 | `app/Services/Logistics/` |
| M7 | 通知 | LINE Messaging API 與 Email 同步送出，每次寫通知紀錄 | `app/Services/Notifications/` |
| M8 | 報表與匯出 | 依通路與期間的報表、自訂欄位的 ERP 匯出 CSV | `app/Services/Reports/`、`app/Services/Export/` |
| M9 | 官網下單 | 前台下單頁，產生官網通路訂單並導向綠界付款 | `app/Http/Controllers/Storefront/`、`resources/views/storefront/` |
| M10 | demo 維運 | 每天重設資料、三組 demo 帳號、打包部署 | `app/Console/Commands/`、`database/seeders/`、`scripts/` |

### 資料模型

| 實體 | 欄位 |
|---|---|
| users | `name`、`email`、`password`、`role_id` |
| roles | `name`、`label` |
| permissions | `key`、`description` |
| permission_role | `permission_id`、`role_id` |
| products | `sku`、`name`、`price`、`stock`、`low_stock_threshold` |
| orders | `order_no`、`channel`、`channel_order_no`、`status`、`payment_status`、`shipping_status`、`recipient_name`、`recipient_phone`、`recipient_email`、`total` |
| order_items | `order_id`、`product_id`、`quantity`、`unit_price` |
| stock_movements | `product_id`、`order_id`、`change`、`reason` |
| payment_transactions | `order_id`、`merchant_trade_no`、`amount`、`status`、`raw_payload`、`received_at` |
| shipments | `order_id`、`logistics_type`、`store_id`、`store_name`、`logistics_no`、`status` |
| notification_logs | `order_id`、`channel`、`recipient`、`event`、`status`、`error`、`sent_at` |
| import_batches | `channel`、`filename`、`total`、`succeeded`、`failed`、`errors` |

### 介面契約

| 介面 | 輸入 | 輸出 |
|---|---|---|
| `ChannelImporter::import(file)` | 模擬訂單檔 | ImportBatch（成功、失敗筆數與錯誤明細） |
| `InventoryService::reserve(order)` | 含品項的訂單 | 扣庫存成功，或丟出庫存不足例外且不扣任何一件 |
| `InventoryService::restock(product, quantity)` | 商品與正整數數量 | 增加庫存並寫一筆 stock_movements（reason = adjust）；數量小於 1 丟出例外 |
| `POST /payments/ecpay/notify` | 綠界付款通知（含 CheckMacValue） | 字串 1|OK；重複通知不重複入帳 |
| `Notifier::send(order, event)` | 訂單與事件 | 每個管道一筆 notification_logs |
| `ErpExporter::export(from, to)` | 日期區間 | CSV，欄位定義寫在 docs/erp-export.md |

## 6. 限制條件

| 類型 | 限制 | 為什麼適用本專案 |
|---|---|---|
| 資料 | 全部用假資料，不放任何前公司的真實資料或程式碼 | repo 會公開，且牽涉前雇主保密 |
| 對外動作 | 建 GitHub repo、push、申請 LINE 官方帳號、改 DNS、部署，都要使用者明確同意，一次只算一次；AI 只列指令，不自己執行 | 這些動作做了很難收回 |
| 隱私 | 主機帳號、IP、伺服器名稱、訂單編號、各種金鑰不得寫進 repo 或文件；.env 不進版本控制，只提供 .env.example | repo 會公開 |
| 業務 | 蝦皮、momo 為模擬資料，README 要標明；物流狀態按鈕要標明「測試用」 | 不讓人誤以為串接了真的平台 |
| 金流 | 只用綠界測試環境與公開測試帳號，不接正式環境 | demo 不收真的錢 |
| 技術 | LINE 通知用 Messaging API，不用 LINE Notify | LINE Notify 已在 2025/03 停止服務 |
| 技術 | PHP 8.4、MySQL 8.0，composer.json 設 config.platform.php 為 8.4 | 和 demo 主機版本一致，避免上傳後才壞 |
| 技術 | 佇列一律用 sync（QUEUE_CONNECTION=sync），cache 與 session 用 file 或 database driver；artisan 指令在主機上透過 Cron 執行 | demo 主機沒有 SSH，也不能跑常駐程式 |
| 技術 | 測試與開發用同一種資料庫（MySQL），不換成記憶體資料庫 | 超賣測試要靠資料庫列鎖，換資料庫就測不出來 |
| 技術 | 規則檔、計畫與驗收一律寫 docker compose exec laravel.test 版本的指令，不用 sail 腳本 | Windows 不在 WSL 裡不能用 sail 腳本 |
| 資安 | 權限一律在後端用 Policy 檢查，不能只靠隱藏按鈕 | 這是 README 故事 3 的核心 |
| 範圍 | 每個里程碑只動 files_in_scope 內的檔案；要新增套件或換掉既有做法，先說明理由並等使用者同意 | 使用者的工作習慣：做被要求的事，不多做 |
| 費用 | 不替使用者估主機或付費方案的價格，以官方頁面為準 | 交接規定 |

## 待確認問題

- 綠界物流選店結果在本機收不收得到（MS6 查文件確認）
- 掛載資料夾的 Vite 熱更新是否要開輪詢（MS1 實測）
- 超賣測試如何模擬同時扣庫存（MS3 決定寫法）
- 主機上 PHP 8.4 的 CLI 路徑尚未實測（MS9）
- demo 寄信用 SMTP 還是主機的 sendmail（MS9 決定）
