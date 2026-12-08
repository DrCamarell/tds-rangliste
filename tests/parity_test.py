"""Plugin result == Python reference: compares the complete page data (DATA) field by field.

  <tds-rangliste>/.venv/Scripts/python tests/parity_test.py
Needs the test WordPress with the migration imported (tests/admin_test.py). Ignores "stand" (date of the
build) and the logo URLs (only the club names are compared).
"""
import json
import re
import subprocess
import sys
import tempfile
from pathlib import Path

import requests

URL = "http://127.0.0.1:8097"
ROOT = Path(__file__).resolve().parent.parent


def diff(a, b, path="", out=None):
    out = [] if out is None else out
    if len(out) >= 30:
        return out
    if isinstance(a, dict) and isinstance(b, dict):
        for k in sorted(set(a) | set(b)):
            if k not in a or k not in b:
                out.append(f"{path}/{k}: only in {'php' if k in a else 'python'}")
            else:
                diff(a[k], b[k], f"{path}/{k}", out)
    elif isinstance(a, list) and isinstance(b, list):
        if len(a) != len(b):
            out.append(f"{path}: length php {len(a)} python {len(b)}")
        for i, (x, y) in enumerate(zip(a, b)):
            diff(x, y, f"{path}[{i}]", out)
    elif a != b and not (a in ([], {}) and b in ([], {})):
        out.append(f"{path}: php {a!r} python {b!r}")
    return out


def main():
    ref = Path(tempfile.mkdtemp()) / "ref.json"
    subprocess.run([sys.executable, str(ROOT / "tools" / "python_reference.py"), str(ref)], check=True)
    want = json.loads(ref.read_text(encoding="utf-8"))
    s = requests.Session()
    s.cookies.set("wordpress_test_cookie", "WP Cookie check")
    s.post(f"{URL}/wp-login.php", data={"log": "admin", "pwd": "admin-test-pw", "testcookie": "1"})
    page = s.get(f"{URL}/wp-admin/admin.php?page=tdsr").text
    form = next(f for f in re.findall(r"<form[^>]*>(.*?)</form>", page, re.S) if 'value="tdsr_rebuild"' in f)
    r = s.post(f"{URL}/wp-admin/admin-post.php", data=dict(re.findall(r'name="([^"]+)" value="([^"]*)"', form)))
    print(re.findall(r"Ranglisten neu berechnet[^<]*|Neuberechnung fehlgeschlagen[^<]*", r.text))
    got = requests.get(f"{URL}/wp-content/uploads/tds-rangliste/data.json").json()
    for d in (got, want):
        d.pop("stand", None)
        d["logos"] = sorted(d.get("logos") or {})
    problems = diff(got, want)
    for p in problems:
        print("DIFF", p)
    print("identical" if not problems else f"{len(problems)}+ differences")
    sys.exit(1 if problems else 0)


if __name__ == "__main__":
    main()
