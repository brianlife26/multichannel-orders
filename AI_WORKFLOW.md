# AI 協作流程

（骨架，MS10 整理成完整版）

## 規格與計畫

- 系統設計規格：[docs/SDD.md](docs/SDD.md)
- 開發計畫（里程碑與任務）：[docs/PLAN.md](docs/PLAN.md)
- 進度：[docs/progress.json](docs/progress.json)

## 施工方式

- 一個 session 只做一個里程碑，只改該里程碑列出的檔案。
- 每完成一個任務就是一個檢查點：測試通過、沒有半改的檔案、commit。
- 用量接近上限且停在檢查點時，寫交接清單（[docs/sessions/](docs/sessions/)），開新視窗接續。

## 人與 AI 的分工

（待補：哪些事交給 AI、哪些事一定由人決定，例如對外動作、資料結構變更、範圍擴大）

## 驗證方式

（待補：測試、瀏覽器實測、防退化檢查）
