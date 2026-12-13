# 多通路訂單整合後台：施工包使用說明

## 怎麼用

1. 把整個資料夾的內容複製到專案根目錄。
2. 打開 START_PROMPT.md，把開場提示貼進 IDE 的新視窗。
3. agent 每做完一個任務就停在檢查點；用量接近 70% 或里程碑完成時，會寫交接清單到 docs/sessions/。
4. 開新視窗，貼上交接清單最後的開場提示，接著施工。

## 目標工具與規則檔

| 工具 | 交付方式 | 檔案或貼上位置 | 用量怎麼看 |
|---|---|---|---|
| Claude | 自動讀檔 | `CLAUDE.md` | Claude Code 由使用者下 /context 查看用量 |

## 檔案清單

- `docs/SDD.md`：系統設計規格
- `docs/PLAN.md`：開發計畫
- `docs/progress.json`：進度（交接驗證以此為準）
- `docs/sessions/HANDOFF_TEMPLATE.md`：交接清單模板
- `tools/validate_handoff.py`：交接清單驗證器（需要 Python 3）
- `CLAUDE.md`：規則檔
