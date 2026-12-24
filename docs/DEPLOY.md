# demo 站部署步驟

把本專案部署到 cPanel 虛擬主機的子網域 `orders.brian4ai.com`。主機沒有 SSH 也沒有 Git，流程是：先在本機打包 zip，用 cPanel 的檔案管理員上傳並解壓縮，再用 cPanel Cron 執行 artisan 指令。

本文件不寫主機帳號、IP、伺服器名稱、資料庫密碼。下面用角括號標示的地方要換成你自己的值，例如 `<cPanel 帳號>`、`<資料庫名稱>`。

## 部署前確認

- 主機的 PHP 是 8.4（本專案 `composer.json` 的 `config.platform.php` 是 8.4.1，所以要 8.4.1 以上）。
- PHP 擴充：`pdo_mysql`、`openssl`、`mbstring`、`ctype`、`fileinfo`、`tokenizer`、`dom`、`iconv`、`filter`、`session`。這份清單是在本機跑 `composer check-platform-reqs --lock --no-dev` 得到的；`pdo_mysql` 不在 composer 的清單裡，但是連 MySQL 要用到。可在 cPanel 的「Select PHP Version」或「MultiPHP INI Editor」之類的頁面確認，各家主機的頁面名稱不一樣。
- MySQL 8.0。
- 網域的 DNS 放在 Cloudflare。

## 一、本機打包

在本機的專案資料夾執行（Sail 容器要在跑）：

```bash
docker compose exec -T laravel.test bash scripts/package.sh
```

- 只有已 commit 的檔案會被包進去。已追蹤的檔案有改動時，腳本會停下來，請先 commit。
- 產出 `dist/multichannel-orders-<commit 短碼>.zip`，裡面有 `vendor/`（不含 dev 套件）和 `public/build/`，沒有 `.env`、`node_modules/`、`.git/`、`tests/`。腳本最後會自動檢查 zip 內容，有問題就回非 0 退出碼。
- 要單獨重新檢查一個 zip：`docker compose exec -T laravel.test bash scripts/package.sh --verify dist/<檔名>.zip`

產生 APP_KEY（只在第一次部署時需要；這個指令只會印出新金鑰，不會改到本機的設定）：

```bash
docker compose exec -T laravel.test php artisan key:generate --show
```

把印出來的 `base64:...` 整串記下來，第四步要用。這把金鑰不要 commit，也不要貼到任何公開的地方。

## 二、建子網域與 HTTPS

順序很重要：AutoSSL 要能從外部查到這個子網域指向主機，才簽得出憑證。

1. cPanel →「Domains」（或「Subdomains」）→ 新增 `orders.brian4ai.com`。
   - 文件根目錄（Document Root）指到專案的 `public/`，例如 `<專案資料夾>/public`。
   - 專案資料夾放在 `public_html` 以外，這樣 `.env`、`vendor/`、`storage/` 都不會被直接讀到。
2. Cloudflare → 該網域的 DNS → 新增記錄：
   - 類型 `A`，名稱 `orders`，內容是主機的 IP（cPanel 首頁的「Shared IP Address」之類的欄位）。
   - Proxy status 先設成 **DNS only（灰雲）**。
3. 回 cPanel →「SSL/TLS Status」，對 `orders.brian4ai.com` 執行 AutoSSL，等它顯示已簽發。
4. 憑證簽好後，回 Cloudflare：
   - 把這筆記錄改成 **Proxied（橘雲）**。
   - 「SSL/TLS」→ 加密模式設 **Full (strict)**。

為什麼一定要 Full (strict)：設成 Flexible 的話，Cloudflare 會用 http 連到主機，Laravel 產生的網址就變成 http。付款與選門市的連結用的是簽名網址（`signed`），網址的 http/https 一不同，簽名驗證就會失敗；綠界的通知網址也會變成 http。

## 三、建資料庫

cPanel →「MySQL Databases」（或「Manage My Databases」）：

1. 建一個資料庫，例如 `<cPanel 帳號>_orders`（主機通常會自動在前面加帳號前綴）。
2. 建一個資料庫使用者，密碼用產生器產生。
3. 把這個使用者加到這個資料庫，權限勾 ALL PRIVILEGES。

記下資料庫名稱、使用者名稱、密碼，第四步要用。

## 四、上傳、解壓縮、建立 .env

1. cPanel →「File Manager」，在 `public_html` 以外建立專案資料夾（就是第二步文件根目錄的上一層），把 zip 上傳進去，再用 Extract 解壓縮，解完刪掉 zip。
   - 解壓縮完，專案資料夾裡應該直接看到 `artisan`、`app/`、`public/`、`vendor/`，而不是多一層資料夾。
2. 在專案資料夾裡，把 `.env.example` 複製一份，改名成 `.env`，用 File Manager 的 Edit 修改下表列出的值，其他值照 `.env.example` 不動。

| 設定 | 值 | 說明 |
|---|---|---|
| `APP_NAME` | 例如 `多通路訂單後台` | 信件主旨與頁面標題會用到 |
| `APP_ENV` | `demo` | 一定要是 `demo`。`demo:reset` 只在這個環境執行，每天的重設排程也只在這個環境登記 |
| `APP_KEY` | 第一步印出的 `base64:...` | |
| `APP_DEBUG` | `false` | 公開網站不能開除錯模式，錯誤頁會露出設定值 |
| `APP_URL` | `https://orders.brian4ai.com` | |
| `LOG_STACK` | `daily` | 每天一個檔，預設保留 14 天，不會無限長大 |
| `DB_CONNECTION` | `mysql` | |
| `DB_HOST` | `localhost` | 大多數 cPanel 主機的資料庫在同一台；以主機商的說明為準 |
| `DB_PORT` | `3306` | |
| `DB_DATABASE`、`DB_USERNAME`、`DB_PASSWORD` | 第三步建的值 | `.env.example` 裡是本機 Docker 用的值，三個都要換掉 |
| `SESSION_SECURE_COOKIE` | `true` | 新增這一行。登入 cookie 只走 https |
| `QUEUE_CONNECTION` | `sync` | 主機不能跑常駐程式，佇列一律同步執行 |
| `MAIL_MAILER` | `log` | demo 站不真的寄信：訪客下單時可以自己填 Email，真的寄出去等於任何人都能透過主機寄信給任意地址。通知紀錄頁照常有資料，信件內容寫進 `storage/logs/` |
| `MAIL_FROM_ADDRESS` | 例如 `noreply@brian4ai.com` | |
| `LINE_CHANNEL_ACCESS_TOKEN`、`LINE_NOTIFY_TO` | 要推 LINE 才填 | 留空時 LINE 通知記成失敗，不影響 Email。填了會真的推到店家的 LINE |

綠界的 `ECPAY_*` 照 `.env.example` 的測試環境值即可，demo 不接正式環境。

`LOG_LEVEL` 維持 `debug`：`log` 寄信方式是用 debug 等級寫信件內容，調高等級信件就不會留下紀錄。

3. 確認 `storage/` 和 `bootstrap/cache/` 可以寫入（一般 cPanel 主機預設的 755 就可以；有錯誤再改）。

本專案不跑 `config:cache`。原因：主機沒有 SSH，之後每改一次 `.env` 都得再用 Cron 清一次快取，忘了就會一直讀到舊設定。

## 五、Cron：建資料表、每天重設

### 先找 PHP 8.4 的 CLI 路徑

網站用的 PHP 和 Cron 用的 PHP 不一定是同一個。常見路徑有 `/usr/local/bin/php`、`/opt/cpanel/ea-php84/root/usr/bin/php`，實際以主機為準。可以先加一個一次性的 Cron 確認版本：

```text
<PHP 路徑> -v > $HOME/php-cli-check.txt 2>&1
```

等一兩分鐘後，用 File Manager 打開家目錄的 `php-cli-check.txt`，第一行要是 `PHP 8.4.x`。確認後刪掉這個 Cron 和這個檔案。

### 第一次部署：建資料表並灌入 demo 資料

加一個一次性的 Cron（每分鐘），跑一次 `demo:reset`。它會執行 `migrate:fresh --seed --force`，建好所有資料表，並灌入角色權限、三組 demo 帳號和假訂單：

```text
cd <專案資料夾的完整路徑> && <PHP 路徑> artisan demo:reset >> storage/logs/cron-once.log 2>&1
```

等一兩分鐘，用 File Manager 看 `storage/logs/cron-once.log`，要看到「demo 資料已重設。」。看到之後**馬上刪掉這個 Cron**，不然它會每分鐘清空一次資料庫。

如果 log 裡出現「只能在 APP_ENV=demo 執行」，表示 `.env` 的 `APP_ENV` 沒設成 `demo`。

### 常駐：每分鐘跑 Laravel 排程

```text
* * * * * cd <專案資料夾的完整路徑> && <PHP 路徑> artisan schedule:run >> /dev/null 2>&1
```

- 每天台北時間 04:00 的 `demo:reset` 由 `routes/console.php` 的排程決定，Cron 本身不用管時區。
- 排程只在 `APP_ENV=demo` 登記，指令本身也會再檢查一次環境。
- 很多虛擬主機會停用 `proc_open`、`pcntl_signal` 等 PHP 函式，`Schedule::command` 會因此失敗。本專案的排程用 `Schedule::call` 在同一個程序裡執行，新增排程時也要照這個寫法，`tests/Feature/Demo/DemoResetTest.php` 會檢查。
- 設好的隔天要確認真的有重設：後台訂單的建立時間會往後移一天。沒變的話，把指令的 `/dev/null` 換成 `storage/logs/schedule.log`，等下一次 04:00 後看紀錄。
- 重設時會一起清掉 session，那一刻已登入的人會被登出。

## 六、上線後檢查

1. 打開 `https://orders.brian4ai.com`，網址列顯示有鎖頭、沒有憑證警告。
2. 三組 demo 帳號（老闆、客服、倉管）都能登入，帳號見 `database/seeders/DemoUserSeeder.php`。
3. 官網下單 → 用綠界公開測試卡付款 → 回到網站後訂單變成已付款。這一步才會真的收到綠界伺服器送來的付款通知（本機收不到）。
4. 官網訂單可以打開超商地圖選門市，選完回到網站。
5. 通知紀錄頁有剛才那張訂單的通知。
6. 打開 `storage/logs/` 最新的 log，沒有 ERROR。

## 之後更新版本

平常用 GitHub Actions 更新。Actions 不能用時，才用後面的手動上傳。

### 用 GitHub Actions 更新

`.github/workflows/deploy.yml` 會在 GitHub 上跑 `scripts/package.sh` 打包，再用 FTPS 傳到主機。只能手動觸發，push 不會部署。

第一次使用前的設定：

1. cPanel →「FTP Accounts」，建一個只給這個專案用的帳號，目錄設成專案資料夾（不是 `public/`，也不是家目錄）。
2. GitHub repo →「Settings」→「Secrets and variables」→「Actions」，新增三個 secrets：

| Secret | 值 |
|---|---|
| `FTP_SERVER` | FTP 主機名稱，要和主機憑證上的名稱一致，不加 `ftp://` |
| `FTP_USERNAME` | 完整的 FTP 帳號，通常是 `<名稱>@<網域>` |
| `FTP_PASSWORD` | 這個 FTP 帳號的密碼 |

每次更新：

1. 本機跑過測試，commit 並 push 到 `main`。
2. GitHub →「Actions」→「Deploy demo site」→「Run workflow」，分支選 `main`，`mode` 選 `dry-run`。這個模式只列出會改哪些檔案，不會寫入主機。
3. 清單沒問題，再用 `mode` 選 `deploy` 跑一次。中途不要取消，不然主機上會新舊檔案混在一起。避開台北時間 04:00 的每日重設。
4. 如果這次有新的 migration，用一次性 Cron 跑 `migrate --force`，指令見下面手動上傳的第 3 步。Actions 不會動資料庫。

要知道的事：

- 上傳前會先讀主機上的 `docs/progress.json`，確認是本專案才繼續。所以第一次部署要先照前面的步驟手動上傳一次。
- 主機上的 `.env` 和 `storage/` 不會被動到。`.env` 要改的話，用 File Manager 改。
- 專案資料夾裡的 `.ftp-deploy-sync-state.json` 記錄上次傳了哪些檔案，不要刪。沒有這個檔案時會全部重傳，大約要半小時；有的話只傳有變動的檔案。
- 用 File Manager 直接改過的程式檔，不會記進這份紀錄，下次部署也不會還原。改程式一律從 repo 改。

失敗時看「Check remote folder」那一步的訊息：

| 訊息 | 處理 |
|---|---|
| FTP 登入失敗 | 檢查 `FTP_USERNAME` 是不是完整帳號，再檢查密碼 |
| 主機憑證和 FTP_SERVER 對不上 | `FTP_SERVER` 改成主機憑證上的名稱 |
| 遠端找不到 docs/progress.json、遠端資料夾不是本專案 | 檢查 FTP 帳號的目錄設定 |

### 手動上傳

1. 本機 commit 後重新跑 `scripts/package.sh`，產生新的 zip。
2. 在主機上保留 `.env`，刪掉專案資料夾裡其他舊檔案（包括 `.ftp-deploy-sync-state.json`，手動上傳後它的內容就不準了，下次用 Actions 會全部重傳），再上傳新 zip 解壓縮。不刪就直接解壓縮覆蓋的話，程式碼裡已經刪掉的舊檔案會留在主機上。
3. 如果這次有新的 migration，用一次性 Cron 跑一次（跑完刪掉 Cron）：

   ```text
   cd <專案資料夾的完整路徑> && <PHP 路徑> artisan migrate --force >> storage/logs/cron-once.log 2>&1
   ```

   不跑的話，最晚隔天 04:00 的 `demo:reset` 也會用新的 migration 重建所有資料表。

## 已知限制

- 走 Cloudflare 代理（橘雲）時，Laravel 看到的來源 IP 可能是 Cloudflare 的，而不是訪客的。登入限流和官網下單限流是照 IP 算的，訪客多時可能互相占用額度。上線後實測，必要時再處理。
- 綠界送付款通知時，如果被 Cloudflare 的安全功能（例如 Bot Fight Mode）擋下，付款會停在未付款。檢查時先看 Cloudflare 的「Security → Events」。
