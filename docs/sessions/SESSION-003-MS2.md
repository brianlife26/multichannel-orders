# 交接清單 SESSION-003

## 基本資訊
- 里程碑：MS2
- 日期：2026-12-14
- 觸發原因：用量門檻

## 本 session 完成
- MS2-T1：新增 roles、permissions、permission_role 資料表，users 加可為空的 role_id；Role、Permission Model 與 User 的 role()、hasRole()、hasPermission()；RolePermissionSeeder 寫入十個權限與三種角色的對照，可重複執行；UserFactory 加 withRole()
- MS2-T2：自寫 LoginController（登入、登出，不用套件）、登入頁與後台版面骨架；登入限流每分鐘 5 次；DemoUserSeeder 建三組 demo 帳號（owner@example.com、support@example.com、warehouse@example.com，密碼 password）
- MS2-T3：每個權限代號在 AppServiceProvider 註冊成同名 Gate；後台八個功能區占位路由全部掛 `can:權限代號`；AdminRouteGuardTest 掃全部後台路由檢查沒有漏掛
- MS2-T4：後台左側選單依 `@can` 顯示；AdminMenuTest 檢查三個角色的選單不同，而且選單連結剛好等於該角色打得開的路由；MS2-A2 已在瀏覽器用三組帳號手動驗收

## 目前狀態
- 測試：通過（`docker compose exec -T laravel.test php artisan test`：40 passed，200 assertions）
- 最後 commit：dbc6444（main 分支，本機，未 push）
- 半改檔案：無

## 未完成與下一步
- 下一個任務：MS2-T5
- 第一個動作：確認 `docker info` 與 `docker compose ps` 正常，跑 `docker compose exec -T laravel.test php artisan test` 確認 40 passed；接著在 tests/Feature/Permission/ 寫故事 3 的測試：用 support@example.com（DemoUserSeeder 建的客服帳號）直接打倉管才能用的 /admin/shipments，要回 403，倉管與老闆打同一個網址要回 200；寫完跑驗收 MS2-A1 `docker compose exec -T laravel.test php artisan test --filter=Permission`，再把 MS2 標成 done

## 決策紀錄
- （SESSION-002 之後、本 session 開工前發生，使用者告知）2026-12-13 使用者用 rebase 把全部 commit 的作者信箱從個人信箱改成 GitHub noreply 信箱，SESSION-001、002 交接清單裡的舊 commit hash（例如 17ab7c6、3d82fd8）已失效，一律以 git log 為準
- （使用者告知）經使用者同意，commit fb71eb0 把 docs/SDD.md、docs/PLAN.md、.sdd-spec.json、SESSION-001／002 交接清單裡的本機路徑與個人狀況改成通用說法（例如「D 槽」改成「掛載資料夾」），build-log 路徑改成 ../dev-notes/build-log.md；只改措辭，技術內容與主機架構沒動
- （使用者告知）使用者已自己建好公開 GitHub repo 並 push，remote 是 origin，main 追蹤 origin/main，當時最新 commit 是 fb71eb0。之後的 push 一樣由使用者自己執行，AI 只列指令：`git push origin main`
- （使用者規定）寫進專案的說明一律用通用說法，不寫本機路徑、磁碟槽、個人電腦狀況這類只有使用者知道的細節
- 本次交接依據：用量代理指標成立（本 session 讀過或改過的檔案超過 25 個），且剛好停在 MS2-T4 檢查點，所以不開 T5，直接交接
- 施工紀錄規定沿用：每完成一個任務（檢查點），把實際指令追加到 `../dev-notes/build-log.md`（專案資料夾的上一層，不進 git）。本 session 已寫 MS2-T1 到 T4
- 角色權限對照（SDD 只定了資料表，沒定對照，由 AI 依各角色職責提出，尚待使用者確認）：老闆擁有全部十個權限；客服有 orders.view、orders.update、orders.import、inventory.view、payments.view、notifications.view；倉管有 orders.view、inventory.view、inventory.update、shipments.manage。要改只動 RolePermissionSeeder::ROLES 與 RolePermissionSeederTest、AdminMenuTest 的預期值
- 權限清單放在 `App\Models\Permission::ALL`（不放 seeder），因為正式程式的 Gate 註冊也要讀它
- 「Gate 與 Policy」的分工：MS2 用 Gate 把十個權限代號接到資料庫的角色權限，路由掛 `can:`。各 Model 的 Policy（OrderPolicy 等）在建立該 Model 的里程碑寫（MS3 的 files_in_scope 有 app/Policies/），Policy 內一樣呼叫 `$user->hasPermission()`。現在 Model 不存在，沒有預先寫 Policy 或抽象基底類別
- 後台八個功能區（orders、imports、inventory、shipments、payments、notifications、reports、exports）先做占位路由，顯示「此功能在後續里程碑完成」；之後的里程碑把 closure 換成 app/Http/Controllers/Admin/ 的 Controller，`can:` 要保留，AdminRouteGuardTest 會擋漏掛
- 範圍限制下的寫法：resources/views/admin/ 與 resources/views/components/ 不在 MS2 範圍，所以後台首頁與占位頁直接渲染 layouts.admin，Blade 版面用 `@extends`／`@yield`，不用 `<x-layouts.*>` 元件
- role_id 刻意不放進 User 的 Fillable，seeder 用 forceFill 指定，有測試保護
- DatabaseSeeder 拿掉骨架自帶的 Test User，改成呼叫 RolePermissionSeeder 與 DemoUserSeeder
- 開發用資料庫已執行 `php artisan migrate` 與 `php artisan db:seed`（為了瀏覽器實測登入），testing 資料庫由測試的 RefreshDatabase 自行重建
- 權限測試共用的 `adminRouteAbilities()`、`adminMenuLinks()` 放在 tests/Feature/Permission/helpers.php，由測試檔 require_once（tests/Pest.php 不在範圍）
- 每個任務都做過「故意改壞，確認測試會失敗，再改回」的驗證，細節在 build-log

## 已知問題與風險
- 403 頁是 Laravel 預設英文「This action is unauthorized.」；改中文要新增 resources/views/errors/403.blade.php，不在 MS2 範圍，要做先問使用者放在哪個里程碑
- 版面一律用 `@vite`，沒有開 Vite 開發伺服器、也沒有 `npm run build` 時，瀏覽器打開登入頁或後台會出錯；瀏覽器實測前先執行 `docker compose exec -T laravel.test npm run dev`。測試用 `withoutVite()` 不受影響
- 選單清單（layouts/admin.blade.php 的 $menu）與路由清單（routes/web.php 的 $sections）各寫一份；兩邊不一致時 AdminMenuTest 會失敗
- 試過拿掉 LoginController 的 `session()->regenerate()`，測試仍通過，因為 `Auth::attempt` 本身就會換 session id；那一行是多一層保險
- 沿用 SESSION-002 尚未處理：以 root 身分 `docker compose exec` 跑 artisan 時，新建的 storage 檔案擁有者是 root，網頁伺服器可能寫不進去（解法 `docker compose exec -T laravel.test chown -R sail:sail storage`）；APP_URL 與實際服務的 port 不一致；README 的本機啟動沒從乾淨 clone 跑過；Vite 警告缺少選用套件 fontaine；config.platform.php 修補版號待 MS9 確認
- 在 Git Bash 執行 docker 指令時，別用 `| tail` 判斷成敗，要看 `${PIPESTATUS[0]}`
- 瀏覽器內建工具在一次批次裡導向 http://localhost 會失敗，要單獨呼叫 navigate

## 新視窗開場提示
```text
請依專案規則檔的施工協議開工。先讀 docs/progress.json，再讀交接清單 docs/sessions/SESSION-003-MS2.md，接著讀 docs/PLAN.md 的 MS2，複述本 session 目標後再動手。本 session 從 MS2-T5 開始，T1 到 T4 已完成。每完成一個任務都要照交接清單「決策紀錄」的規定，把實際指令追加到 ../dev-notes/build-log.md（專案資料夾的上一層）。寫進專案的說明一律用通用說法，push 由使用者自己執行，AI 只列指令。
```
