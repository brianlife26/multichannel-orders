# 多通路訂單整合後台

一家小品牌同時在自家官網、蝦皮、momo 銷售，所有訂單收進同一個後台，統一處理出貨、庫存、付款、通知與報表。

> 蝦皮、momo 的訂單是模擬資料（模擬訂單檔或模擬 API），沒有串接真實平台。

## Demo

（待 MS9 上線後補：demo 網址、三組 demo 帳號）

## 三個故事

每個故事都有對應的自動測試，測試跑在真的 MySQL 上。

### 1. 不會賣超

**情境**：官網、蝦皮、momo 共用一份庫存。某商品只剩 1 件，兩張訂單同時進來搶。

**做法**：三個通路的訂單扣庫存都走 [InventoryService](app/Services/Inventory/InventoryService.php)。它在資料庫交易裡先鎖住商品列（`SELECT ... FOR UPDATE`）再讀庫存，後到的訂單要等前一張處理完，才會讀到扣過的數字。一張訂單只要有一項商品不夠，就整張都不扣。

**測試**：[OversellTest.php](tests/Feature/Inventory/OversellTest.php) 開兩個獨立的 PHP 程序，讓它們卡在同一把鎖上再同時放行。結果必須是一張成功、一張庫存不足，庫存剩 0，庫存異動紀錄只有一筆。

```bash
docker compose exec -T laravel.test php artisan test --filter=Oversell
```

### 2. 付款通知不重複入帳

**情境**：綠界沒收到商店回應的 `1|OK` 時，會重送同一筆付款通知，所以同一筆通知可能來好幾次。

**做法**：[EcpayNotificationService](app/Services/Payment/EcpayNotificationService.php) 先驗證檢查碼，再鎖住那筆金流紀錄。已經處理過的通知照樣回 `1|OK` 讓綠界停止重送，但不再改任何資料。

**測試**：[PaymentIdempotencyTest.php](tests/Feature/Payment/PaymentIdempotencyTest.php) 把同一筆通知送兩次，中間把時間往後推 5 分鐘。兩次都要回 `1|OK`，而且第二次之後，訂單和金流紀錄的每個欄位都要和第一次之後一樣。付款失敗的通知重送也有測。

```bash
docker compose exec -T laravel.test php artisan test --filter=PaymentIdempotency
```

### 3. 權限照角色走

**情境**：後台有老闆、客服、倉管三種角色。客服的選單上沒有物流頁，但客服知道網址，直接在網址列輸入。

**做法**：權限由後端檢查，不只是藏選單。除了後台首頁，[每條後台路由](routes/web.php)都掛了權限檢查，沒有權限就回 403。

**測試**：

- [CrossRoleUrlTest.php](tests/Feature/Permission/CrossRoleUrlTest.php)：客服走真的登入流程後直接打物流網址，必須回 403；倉管和老闆打同一個網址，必須回 200。
- [AdminRouteGuardTest.php](tests/Feature/Permission/AdminRouteGuardTest.php)：檢查有沒有後台路由漏掛權限，並用三種角色逐一開啟每個後台頁面，有權限回 200、沒權限回 403。

```bash
docker compose exec -T laravel.test php artisan test --filter='CrossRoleUrl|AdminRouteGuard'
```

## 技術棧

- Laravel 13、PHP 8.4、MySQL 8.0
- Pest 4（測試跑在 MySQL 的 `testing` 資料庫）
- Tailwind CSS 4、Alpine.js 3、Vite
- 本機開發：Docker（Laravel Sail 的 `compose.yaml`，用 `docker compose` 指令操作）

## 本機啟動

需要 Docker Desktop。以下指令都在專案根目錄執行。

```bash
cp .env.example .env
docker compose up -d
docker compose exec -T laravel.test composer install
docker compose exec -T laravel.test php artisan key:generate
docker compose exec -T laravel.test php artisan migrate
docker compose exec -T laravel.test npm install
docker compose exec -T laravel.test npm run dev
```

開 http://localhost/ 。

跑測試：

```bash
docker compose exec -T laravel.test php artisan test
```

### 在 Windows 上開發

在 Windows 上用 Docker 掛載專案資料夾時，容器內收不到檔案變動通知，所以 `vite.config.js` 讓 Vite 改用輪詢偵測檔案變動，並排除 `vendor` 以免輪詢拖慢編譯。

## 蝦皮、momo 模擬訂單匯入

本專案**沒有串接真的蝦皮、momo**。兩個通路的訂單來自模擬訂單檔，內容全部是編的假資料：

- 模擬檔放在 [database/mock-data/](database/mock-data/README.md)，檔名以 `mock-` 開頭，每列「資料來源」欄寫「模擬資料」，訂單號以 `MOCK-SP-`、`MOCK-MM-` 開頭。
- 在後台「訂單匯入」頁選通路、上傳 CSV，訂單會轉成統一的訂單並扣共用庫存；每次匯入留下成功、失敗筆數與錯誤明細。
- 同一張訂單（通路＋通路訂單號）只會建立一次。同一份檔案重複上傳時，已匯入的訂單記為失敗並註明「已經匯入過」，不會重複建單、不會重複扣庫存。

匯入相關測試：

```bash
docker compose exec -T laravel.test php artisan test --filter=Import
```

## AI 協作紀錄

- [AI_WORKFLOW.md](AI_WORKFLOW.md)：怎麼和 AI 分工施工
- [AI_LOG.md](AI_LOG.md)：施工過程中的關鍵決策與修正
