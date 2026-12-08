"""Run the page checks of the Python version (tools/check_views.py, check_sorting.py) against the page the plugin
delivers in the test WordPress (mode "vollbild"), instead of the static site/index.html.

  <tds-rangliste>/.venv/Scripts/python tools/check_wp.py [page url]

The served HTML (data computed by the plugin, asset URLs of the plugin) is saved to a temporary folder together
with the two config files the hidden-name check needs; nothing in the Python project is changed.
"""
import shutil
import sys
import tempfile
from pathlib import Path

import requests

SRC = Path(__file__).resolve().parent.parent.parent / "tds-rangliste"
URL = sys.argv[1] if len(sys.argv) > 1 else "http://127.0.0.1:8097/?page_id=6"
sys.path.insert(0, str(SRC / "tools"))
import edge  # noqa: E402  (changes the working directory to the Python project; harmless, nothing is written there)
import check_sorting  # noqa: E402
import check_views  # noqa: E402

tmp = Path(tempfile.mkdtemp(prefix="tdsr-check-"))
(tmp / "site").mkdir()
(tmp / "config").mkdir()
page = requests.get(URL, timeout=60).text
if "const DATA = {" not in page:
    sys.exit("the URL does not deliver the full ranking page (display mode vollbild?)")
(tmp / "site" / "index.html").write_text(page, encoding="utf-8")
for name in ("ausschluss.yml", "personen.yml"):
    shutil.copy(SRC / "config" / name, tmp / "config" / name)


def probe(body, lang="de"):
    script = ("<script>setTimeout(async () => { const errors = [], out = {}; try {\n" + body
              + "\n} catch (e) { errors.push(e.stack); }\nconst pre = document.createElement('pre'); pre.id = 'probe';"
                " pre.textContent = JSON.stringify({ errors, out }); document.body.append(pre); }, 300)</script></body>")
    target = tmp / "_check.html"
    target.write_text(page.replace("</body>", script), encoding="utf-8")
    return edge.dump_dom(target, "?lang=" + lang)


check_views.ROOT = tmp
check_views.probe = probe
check_sorting.probe = probe
try:
    print("== check_views (plugin page)")
    failed = check_views.main()
    print("== check_sorting (plugin page)")
    failed = check_sorting.main() or failed
finally:
    shutil.rmtree(tmp, ignore_errors=True)
sys.exit(1 if failed else 0)
