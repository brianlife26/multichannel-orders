# 交接清單 SESSION-022

## 基本資訊
- 里程碑：MS10
- 日期：2026-12-24
- 觸發原因：里程碑完成

## 本 session 完成
- MS10-T1：README 寫三個故事（情境、做法、測試），各連到測試檔並附單獨執行的指令（ce292fc）
- MS10-T2：README 補 demo 網址、三組帳號、模擬資料標示；本機啟動步驟改成在乾淨 clone 實跑過的版本（c20cc70）
- MS10-T3：整理 AI_WORKFLOW.md（分工、檢查點、驗證方式、限制）與 AI_LOG.md（9 件出錯與決策紀錄）（da1fe05）
- MS10-T4：錄影腳本 docs/DEMO-SCRIPT.md，全套測試跑過一次（e11b791）

## 目前狀態
- 測試：通過。全套 302 passed（1501 assertions），平行 4 個程序，在 da1fe05 上跑的；之後只加了 docs/
- MS10-A1：通過
- MS10-A2：待使用者依 docs/DEMO-SCRIPT.md 錄影
- 最後 commit：e11b791（MS10-T4，main 分支，本機，未 push）；本交接清單在其後另一個 commit
- 主機上的版本：d50a088。之後沒有改執行中的程式，不用為此重新部署
- 半改檔案：無

## 未完成與下一步
- 下一個任務：里程碑完成
- 第一個動作：PLAN 的 10 個里程碑任務都已完成，沒有下一個里程碑。使用者先 push（`git push origin main`），再依 docs/DEMO-SCRIPT.md 錄影；要做新功能時，先在 docs/PLAN.md 加新的里程碑再開工

## 決策紀錄
- `.env.example` 不在 MS10 的 files_in_scope，使用者同意修改：資料庫改成連 Docker 的 MySQL，APP_URL 改成 http://localhost。docs/DEPLOY.md 的對照表跟著改一句
- 本機啟動改成先用一次性容器裝 PHP 套件，再啟動容器。原因：Dockerfile 和建立 testing 資料庫的腳本都在 vendor/ 裡，舊步驟在乾淨 clone 上第一步就失敗
- SDD 的成功標準「至少 8 個 PR」沒有達成，全部 commit 直接進 main。使用者決定照實保留：規格不改，AI_LOG.md 的「還沒做的事」已寫明
- 沒有下一個里程碑，所以 progress.json 的 current_milestone 維持 MS10，狀態為 done
- 測試用的 clone（資料夾、容器、資料庫、映像檔）使用者同意後已刪除
- 施工紀錄規定沿用：每完成一個任務（檢查點），把實際指令追加到 `../dev-notes/build-log.md`（專案資料夾的上一層，不進 git）。本 session 已寫 MS10-T1 到 T4
- .env 由使用者自己修改，AI 只寫說明檔；push 和部署由使用者自己執行；寫進專案的說明一律用通用說法（沿用）

## 已知問題與風險
- 錄影腳本的流程，AI 只在本機核對過不寫資料的部分（訂單篩選、金流紀錄、通知紀錄、客服 403）。下單和付款沒有重走，依據是 MS9-T5 使用者在 demo 站的驗收
- 錄影要在同一天先付好一張訂單，每天 04:00 重設會清掉
- 超賣測試在電腦很忙時可能誤報「子程序 30 秒內沒有報 ready」，單獨重跑即可
- README「埠號被占用」那段沒有照字面實測：實跑時是用終端機的環境變數指定同樣的埠號。`npm run dev` 只確認能啟動、拿得到 CSS，沒有測存檔後自動更新
- .env.example 的 APP_NAME 仍是 Laravel，照 README 啟動後，下單頁標題會是「Laravel 官網」，要不要改由使用者決定
- AI_LOG.md 第 6 件，主機資料庫設定當時改了哪一項沒有紀錄，使用者記得的話可以補上
- AI_WORKFLOW.md 的分工描述是 AI 依紀錄整理的，使用者還沒逐句確認
- 角色權限對照、LINE 收件人四個字以上姓名的遮罩方式，仍待使用者確認（同 SESSION-004、SESSION-015）
- 沿用 SESSION-016～021 尚未處理：MS8-A2、MS7-A2、MS6-A2 待使用者手動驗收；低庫存提醒真實環境驗證（會真的推 LINE）；ERP 匯出還沒用 Excel 打開、也還沒匯入 ERP；後台時間顯示 UTC；補貨沒有入口，後台庫存頁仍是占位；付款失敗不回補庫存；未付款訂單也能建物流單；通知同步送出會拖慢請求；CSV 匯入只吃 UTF-8；403 頁是英文；開發資料庫還是舊的假資料，重灌前要先問使用者；測試環境的 HTML 錯誤頁一次要四十秒左右；`resources/views/welcome.blade.php` 沒有路由用到；Vite 缺 fontaine 警告

## 新視窗開場提示
```text
請依專案規則檔的施工協議開工。先讀 docs/progress.json，再讀交接清單 docs/sessions/SESSION-022-MS10.md。PLAN 的 10 個里程碑任務都已完成，沒有下一個里程碑。請先列出交接清單裡還沒處理的事，問我要做哪一件；要做新功能時，先在 docs/PLAN.md 加新的里程碑、列出可以改的檔案，我確認後再動手。.env 由我自己修改，push 和部署也由我自己執行，AI 只列指令。每完成一個任務，把實際指令追加到 ../dev-notes/build-log.md（專案資料夾的上一層）。寫進專案的說明一律用通用說法。
```
