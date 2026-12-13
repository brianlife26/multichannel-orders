#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
交接清單驗證器（handoff-v1）。由 SDD Spec 放進施工包的 tools/，給 IDE 裡的 agent 自己跑。
獨立單檔、只用標準庫，不依賴 SDD Spec 其他模組。

核心：交接清單說的話要和 docs/progress.json 對得上（獨立依據），不能只看格式。
  1. 七個標題齊全且順序正確，沒有殘留 {{佔位}}。
  2. 檔名是 SESSION-NNN-<里程碑>.md，且和「里程碑」欄一致。
  3. 里程碑存在於 progress.json；找不到 progress.json 一律擋下（fail-closed）。
  4. 觸發原因只能是：用量門檻、里程碑完成、使用者喊交接。
  5. 「本 session 完成」列的任務必須屬於該里程碑，且 progress.json 已標 done。
  6. 檢查點條件：除非使用者喊交接，測試必須通過、半改檔案必須是「無」。
  7. 下一個任務必須是該里程碑尚未完成的任務；寫「里程碑完成」時 progress.json 該里程碑所有任務都要是 done。
  8. 開場提示是 text 程式碼區塊，且指名本檔檔名與 docs/progress.json。
用法：python tools/validate_handoff.py docs/sessions/SESSION-001-MS1.md [--progress docs/progress.json]
"""
import json
import os
import re
import sys

HEADINGS = [
    "## 基本資訊",
    "## 本 session 完成",
    "## 目前狀態",
    "## 未完成與下一步",
    "## 決策紀錄",
    "## 已知問題與風險",
    "## 新視窗開場提示",
]
TRIGGERS = ["用量門檻", "里程碑完成", "使用者喊交接"]
FNAME = re.compile(r"^SESSION-(\d{3})-([A-Za-z0-9_-]+)\.md$")


def _sections(text):
    parts, cur = {}, None
    for line in text.splitlines():
        if line.startswith("## "):
            cur = line.strip()
            parts[cur] = []
        elif cur:
            parts[cur].append(line)
    return {k: "\n".join(v).strip() for k, v in parts.items()}


def _field(body, name):
    m = re.search(rf"^-\s*{re.escape(name)}\s*[：:]\s*(.+?)\s*$", body, re.M)
    return m.group(1).strip() if m else None


def check(note_path, progress_path=None):
    errs = []
    if not os.path.isfile(note_path):
        print(f"❌ 找不到交接清單：{note_path}")
        return 1
    with open(note_path, encoding="utf-8") as f:
        text = f.read()

    if progress_path is None:
        root = os.path.dirname(os.path.dirname(os.path.abspath(note_path)))  # docs/
        progress_path = os.path.join(root, "progress.json")
    if not os.path.isfile(progress_path):
        print(f"❌ 找不到 progress.json（{progress_path}），無法對帳，不放行。")
        return 1
    with open(progress_path, encoding="utf-8") as f:
        prog = json.load(f)
    ms_map = {m["id"]: m for m in prog.get("milestones", [])}

    # 1. 標題
    found = [l.strip() for l in text.splitlines() if l.startswith("## ")]
    if found != HEADINGS:
        missing = [h for h in HEADINGS if h not in found]
        if missing:
            errs.append(f"缺少標題：{'、'.join(missing)}")
        else:
            errs.append("標題順序不對，必須依模板順序")
    if "{{" in text or "}}" in text:
        errs.append("還有沒填的 {{佔位}}")
    sec = _sections(text)

    # 2. 檔名
    fn = os.path.basename(note_path)
    fm = FNAME.match(fn)
    ms_id = _field(sec.get("## 基本資訊", ""), "里程碑")
    if not fm:
        errs.append(f"檔名「{fn}」必須是 SESSION-NNN-<里程碑>.md")
    elif ms_id and fm.group(2) != ms_id:
        errs.append(f"檔名里程碑「{fm.group(2)}」和內文「{ms_id}」不一致")

    # 3. 里程碑
    m = ms_map.get(ms_id)
    if not m:
        errs.append(f"里程碑「{ms_id}」不在 progress.json")
        task_status = {}
    else:
        task_status = {t["id"]: t["status"] for t in m.get("tasks", [])}

    # 4. 觸發原因
    trig = _field(sec.get("## 基本資訊", ""), "觸發原因")
    if trig not in TRIGGERS:
        errs.append(f"觸發原因「{trig}」必須是：{'、'.join(TRIGGERS)}")
    forced = trig == "使用者喊交接"

    # 5. 本 session 完成
    done_ids = re.findall(r"^-\s*([A-Za-z0-9_]+-T\d+)\s*[：:]", sec.get("## 本 session 完成", ""), re.M)
    if not done_ids and not forced:
        errs.append("「本 session 完成」至少要列一個任務（格式：- MS1-T1：說明）")
    for tid in done_ids:
        if tid not in task_status:
            errs.append(f"完成清單的「{tid}」不屬於里程碑 {ms_id}")
        elif task_status[tid] != "done":
            errs.append(f"交接清單說「{tid}」完成了，但 progress.json 還是 {task_status[tid]}，請先更新進度")

    # 6. 檢查點條件
    st = sec.get("## 目前狀態", "")
    test = _field(st, "測試")
    half = _field(st, "半改檔案")
    if not test:
        errs.append("「目前狀態」缺少測試結果")
    elif not forced and not test.startswith("通過"):
        errs.append("不是使用者喊交接時，必須停在檢查點：測試要通過")
    if half is None:
        errs.append("「目前狀態」缺少半改檔案")
    elif not forced and half != "無":
        errs.append("不是使用者喊交接時，必須停在檢查點：半改檔案要是「無」")
    if not _field(st, "最後 commit"):
        errs.append("「目前狀態」缺少最後 commit")

    # 7. 下一步
    nx = sec.get("## 未完成與下一步", "")
    nxt = _field(nx, "下一個任務")
    if not nxt:
        errs.append("缺少下一個任務")
    elif nxt == "里程碑完成":
        not_done = [k for k, v in task_status.items() if v != "done"]
        if not_done:
            errs.append(f"寫了里程碑完成，但 progress.json 還有未完成任務：{'、'.join(not_done)}")
    elif task_status and nxt not in task_status:
        errs.append(f"下一個任務「{nxt}」不屬於里程碑 {ms_id}")
    elif task_status.get(nxt) == "done":
        errs.append(f"下一個任務「{nxt}」已經標 done")
    if not _field(nx, "第一個動作"):
        errs.append("缺少第一個動作，新視窗會不知道從哪裡開始")

    for h in ("## 決策紀錄", "## 已知問題與風險"):
        if not re.search(r"^-\s*\S", sec.get(h, ""), re.M):
            errs.append(f"「{h[3:]}」至少要一條，沒有就寫「- 無」")

    # 8. 開場提示
    sp = sec.get("## 新視窗開場提示", "")
    blk = re.search(r"```text\n(.+?)\n```", sp, re.S)
    if not blk:
        errs.append("開場提示要放在 ```text 程式碼區塊裡")
    else:
        if fn not in blk.group(1):
            errs.append(f"開場提示沒有指名本檔「{fn}」")
        if "docs/progress.json" not in blk.group(1):
            errs.append("開場提示沒有要求先讀 docs/progress.json")

    if errs:
        print(f"❌ 交接清單驗證失敗，共 {len(errs)} 項：")
        for e in errs:
            print(f"  - {e}")
        return 1
    print(f"✅ 交接清單驗證通過：{fn}，可以開新視窗接續。")
    return 0


if __name__ == "__main__":
    args = sys.argv[1:]
    prog = None
    if "--progress" in args:
        i = args.index("--progress")
        prog = args[i + 1]
        args = args[:i] + args[i + 2:]
    if len(args) != 1:
        print("用法：python tools/validate_handoff.py <交接清單.md> [--progress docs/progress.json]")
        sys.exit(2)
    sys.exit(check(args[0], prog))
