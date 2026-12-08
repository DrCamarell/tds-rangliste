"""The plugin's xlsx reader (via tests/xlsx_dump.php) must read every saved export exactly like openpyxl.

  <tds-rangliste>/.venv/Scripts/python tests/xlsx_test.py [raw data dir]
"""
import json
import os
import subprocess
import sys
from pathlib import Path

import openpyxl

ROOT = Path(__file__).resolve().parent.parent
RAW = Path(sys.argv[1]) if len(sys.argv) > 1 else ROOT.parent / "tds-rangliste" / "data" / "raw"
ENV = Path(os.environ["LOCALAPPDATA"]) / "tdsr-wptest"


def norm(rows):
    out = [list(r) for r in rows]
    for r in out:
        while r and r[-1] in (None, ""):
            r.pop()
    while out and not out[-1]:
        out.pop()
    return out


def main():
    files = sorted(RAW.glob("*/*/*.xlsx"))
    bad = 0
    for f in files:
        php = subprocess.run([str(ENV / "php" / "php.exe"), str(ROOT / "tests" / "xlsx_dump.php"), str(ENV / "wordpress"), str(f)],
                             capture_output=True, text=True, encoding="utf-8")
        got = {k: norm(v) for k, v in json.loads(php.stdout).items()}
        wb = openpyxl.load_workbook(f, read_only=True)
        want = {ws.title: norm(ws.iter_rows(values_only=True)) for ws in wb.worksheets}
        if got != want:
            bad += 1
            for k in want:
                if got.get(k) != want[k]:
                    g, w = got.get(k) or [], want[k]
                    i = next((i for i in range(max(len(g), len(w))) if (g[i:i + 1] != w[i:i + 1])), None)
                    print(f"FAIL {f.relative_to(RAW)} sheet {k!r} row {i}: php={g[i] if g and i < len(g) else None} openpyxl={w[i] if i < len(w) else None}")
                    break
    print(f"{len(files) - bad}/{len(files)} files identical")
    sys.exit(1 if bad else 0)


if __name__ == "__main__":
    main()
