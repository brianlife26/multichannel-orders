# 多通路訂單整合後台

一家小品牌同時在自家官網、蝦皮、momo 銷售，所有訂單收進同一個後台，統一處理出貨、庫存、付款、通知與報表。

> 蝦皮、momo 的訂單是模擬資料（模擬訂單檔或模擬 API），沒有串接真實平台。

## Demo

（待 MS9 上線後補：demo 網址、三組 demo 帳號）

## 三個故事

（待 MS10 補，各連到對應的測試檔）

1. 不會賣超
2. 付款通知不重複入帳
3. 權限照角色走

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

## AI 協作紀錄

- [AI_WORKFLOW.md](AI_WORKFLOW.md)：怎麼和 AI 分工施工
- [AI_LOG.md](AI_LOG.md)：施工過程中的關鍵決策與修正
