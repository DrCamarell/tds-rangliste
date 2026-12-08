"""DDHF export of the plugin == export_ddhf.py of the Python version, for every counted event (all sheets, all cells).

  <tds-rangliste>/.venv/Scripts/python tests/ddhf_test.py
Needs the test WordPress with the migration imported. Prints no names.
"""
import html
import io
import json
import re
import subprocess
import sys
import tempfile
from pathlib import Path

import openpyxl
import requests

URL = "http://127.0.0.1:8097"
ROOT = Path(__file__).resolve().parent.parent
SRC = ROOT.parent / "tds-rangliste"
LEAGUE = {"seitschwert_open", "seitschwert_damen", "rapier_open", "rapier_damen"}


def cells(wb):
    out = {}
    for ws in wb.worksheets:
        rows = [[None if v in ("", None) else v for v in r] for r in ws.iter_rows(values_only=True)]
        for r in rows:
            while r and r[-1] is None:
                r.pop()
        out[ws.title] = rows
    return out


def main():
    tmp = Path(tempfile.mkdtemp())
    subprocess.run([sys.executable, str(ROOT / "tools" / "python_reference.py"), str(tmp / "ref.json")], check=True)
    placings = json.loads((tmp / "ref.placings.json").read_text(encoding="utf-8"))
    sys.path.insert(0, str(SRC))
    import export_ddhf

    s = requests.Session()
    s.cookies.set("wordpress_test_cookie", "WP Cookie check")
    s.post(f"{URL}/wp-login.php", data={"log": "admin", "pwd": "admin-test-pw", "testcookie": "1"})
    events = s.get(f"{URL}/wp-admin/admin.php?page=tdsr").text
    by_tref = {}
    for link, src in re.findall(r'<a href="([^"]+page=tdsr-event[^"]+)"><strong>.*?</strong></a> <span class="tdsr-src">([^<]+)</span>', events):
        dl = re.search(r'href="([^"]+action=tdsr_ddhf[^"]+)"', s.get(html.unescape(link)).text)
        if dl:
            by_tref[src] = html.unescape(dl.group(1))
    ok = fail = 0
    for tref in sorted({t["event"] for t in placings if t["turnier"] in LEAGUE}):
        ts = [t for t in placings if t["event"] == tref and t["turnier"] in LEAGUE]
        want = cells(openpyxl.load_workbook(export_ddhf.write(ts, folder=tmp / "py")))
        if tref not in by_tref:
            print(f"FAIL {tref}: no download button")
            fail += 1
            continue
        r = s.get(by_tref[tref])
        got = cells(openpyxl.load_workbook(io.BytesIO(r.content)))
        name_ok = "filename*=UTF-8''" in r.headers.get("Content-Disposition", "")
        if got == want and name_ok:
            ok += 1
            print(f"PASS {tref}: {len(got)} sheets, {sum(len(v) for v in got.values())} rows identical")
        else:
            fail += 1
            for sh in want:
                if got.get(sh) != want[sh]:
                    g, w = got.get(sh) or [], want[sh]
                    i = next((i for i in range(max(len(g), len(w))) if g[i:i + 1] != w[i:i + 1]), None)
                    print(f"FAIL {tref} sheet {sh!r} row {i}: columns differ at", [c for c in range(8)
                          if (g[i] if i < len(g) else [None] * 8)[c:c + 1] != (w[i] if i < len(w) else [None] * 8)[c:c + 1]])
                    break
            else:
                print(f"FAIL {tref}: sheets {sorted(got)} vs {sorted(want)}, filename header {name_ok}")
    print(f"\n{ok} passed, {fail} failed")
    sys.exit(1 if fail else 0)


if __name__ == "__main__":
    main()
