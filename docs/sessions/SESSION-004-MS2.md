# 交接清單 SESSION-004

## 基本資訊
- 里程碑：MS2
- 日期：2026-12-14
- 觸發原因：里程碑完成

## 本 session 完成
- MS2-T5：新增 tests/Feature/Permission/CrossRoleUrlTest.php（故事 3），用 DemoUserSeeder 的 demo 帳號走真的 POST /login。客服 support@example.com 登入後直接打 /admin/shipments 回 403，而且看不到占位頁內容；倉管與老闆打同一個網址回 200
- MS2 驗收：MS2-A1 `docker compose exec -T laravel.test php artisan test --filter=Permission` 34 passed；MS2-A2 已在 SESSION-003 手動驗收。progress.json 已把 MS2 標成 done，current_milestone 改成 MS3

## 目前狀態
- 測試：通過（`docker compose exec -T laravel.test php artisan test`：43 passed，213 assertions）
- 最後 commit：a928142（MS2-T5，main 分支，本機，未 push）；本交接清單與 progress.json 的里程碑狀態在其後另一個 commit
- 半改檔案：無

## 未完成與下一步
- 下一個任務：里程碑完成
- 第一個動作：確認 `docker compose ps` 三個服務都在跑（沒跑就 `docker compose up -d`，等 mysql 變 healthy），跑 `docker compose exec -T laravel.test php artisan test` 確認 43 passed；接著讀 docs/PLAN.md 的 MS3 與 docs/SDD.md 的資料表章節，開始 MS3-T1：建立 products、orders、order_items、stock_movements 資料表、factory 與假資料

## 決策紀錄
- 沿用 SESSION-003 的決策紀錄（角色權限對照、Permission::ALL、Gate 與 Policy 分工、占位路由、`@extends` 版面、role_id 不放 Fillable、權限測試 helpers.php 等），本 session 沒有改動
- 角色權限對照仍待使用者確認：老闆全部十個權限；客服 orders.view、orders.update、orders.import、inventory.view、payments.view、notifications.view；倉管 orders.view、inventory.view、inventory.update、shipments.manage
- 故事 3 測試刻意走真的登入流程（POST /login），不用 actingAs，和 AdminRouteGuardTest 的角色乘路由矩陣互補：前者證明使用者路徑，後者證明沒有路由漏掛
- 施工紀錄規定沿用：每完成一個任務（檢查點），把實際指令追加到 `../dev-notes/build-log.md`（專案資料夾的上一層，不進 git）。本 session 已寫 MS2-T5
- 做過「故意改壞」驗證：暫時讓 shipments 路由不掛 can，客服那支測試失敗（403 變 200），還原後全部通過
- push 由使用者自己執行，AI 只列指令：`git push origin main`
- 寫進專案的說明一律用通用說法，不寫本機路徑、磁碟槽、個人電腦狀況

## 已知問題與風險
- 403 頁仍是 Laravel 預設英文「This action is unauthorized.」；改中文要新增 resources/views/errors/403.blade.php，不在 MS2、MS3 範圍，要做先問使用者放在哪個里程碑
- 開工時容器可能沒在跑，`docker compose exec` 會回 service "laravel.test" is not running；先 `docker compose up -d`
- MS3 要把後台 orders、inventory 的占位 closure 換成 app/Http/Controllers/Admin/ 的 Controller，`can:` 要保留，AdminRouteGuardTest 會擋漏掛；選單（layouts/admin.blade.php）不在 MS3 範圍，路由名稱不要改
- 沿用 SESSION-003 尚未處理：以 root 身分跑 artisan 時 storage 檔案擁有者是 root（解法 `docker compose exec -T laravel.test chown -R sail:sail storage`）；APP_URL 與實際服務的 port 不一致；README 的本機啟動沒從乾淨 clone 跑過；Vite 警告缺少選用套件 fontaine；config.platform.php 修補版號待 MS9 確認；瀏覽器實測前要先 `docker compose exec -T laravel.test npm run dev`
- 在 Git Bash 執行 docker 指令時，別用 `| tail` 判斷成敗，要看 `${PIPESTATUS[0]}`

## 新視窗開場提示
```text
請依專案規則檔的施工協議開工。先讀 docs/progress.json，再讀交接清單 docs/sessions/SESSION-004-MS2.md，接著讀 docs/PLAN.md 的 MS3，複述本 session 目標後再動手。本 session 從 MS3-T1 開始，MS2 已全部完成。每完成一個任務都要照交接清單「決策紀錄」的規定，把實際指令追加到 ../dev-notes/build-log.md（專案資料夾的上一層）。寫進專案的說明一律用通用說法，push 由使用者自己執行，AI 只列指令。
```
