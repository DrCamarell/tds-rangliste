"""Page data (DATA) as build.py of the Python version computes it, without touching its site/ or bericht/.

  <tds-rangliste>/.venv/Scripts/python tools/python_reference.py <out.json> [path to tds-rangliste]
"""
import json
import os
import sys
import tempfile
from pathlib import Path

out = Path(sys.argv[1]).resolve()
src = Path(sys.argv[2]) if len(sys.argv) > 2 else Path(__file__).resolve().parent.parent.parent / "tds-rangliste"
os.chdir(src)
sys.path.insert(0, str(src))
import build  # noqa: E402
import tds.site  # noqa: E402

tmp = Path(tempfile.mkdtemp())
build.OUT = tmp / "bericht"
build.OUT.mkdir()
real = tds.site.write_site


def capture(results, **kw):
    path = real(results, out=tmp / "site", **kw)
    html = path.read_text(encoding="utf-8")
    start = html.index("const DATA = ") + len("const DATA = ")
    data, _ = json.JSONDecoder().raw_decode(html[start:].replace(r"<\/", "</"))
    out.write_text(json.dumps(data, ensure_ascii=False), encoding="utf-8")
    placings = build.OUT / "platzierungen.json"  # input of export_ddhf.py
    if placings.exists():
        out.with_suffix(".placings.json").write_text(placings.read_text(encoding="utf-8"), encoding="utf-8")
    return out


build.write_site = capture
sys.stdout = open(os.devnull, "w", encoding="utf-8")
build.main()
