"""Backend tests against the local test WordPress (tools/testenv.py, port 8097).

  python tests/admin_test.py [migration.zip]

Needs `requests`; openpyxl from the tds-rangliste venv is used for the expected values
(run it with that venv's python). Prints one line per check and exits 1 on failure.
"""
import html
import re
import sys
from pathlib import Path

import openpyxl
import requests

URL = "http://127.0.0.1:8097"
ROOT = Path(__file__).resolve().parent.parent
ok = fail = 0


def check(name, cond, info=""):
    global ok, fail
    ok, fail = ok + bool(cond), fail + (not cond)
    print(("PASS " if cond else "FAIL ") + name + (f"  ({info})" if info and not cond else ""))


def nonce(page, action_field):
    m = re.search(r'name="action" value="' + action_field + r'".*?', page, re.S)
    forms = re.findall(r"<form[^>]*>(.*?)</form>", page, re.S)
    for f in forms:
        if f'value="{action_field}"' in f:
            return dict(re.findall(r'name="([^"]+)" value="([^"]*)"', f))
    raise AssertionError(f"form {action_field} not found")


def expected_bouts(xlsx):
    rows = openpyxl.load_workbook(xlsx, read_only=True)["Bouts"].iter_rows(min_row=2, values_only=True)
    return sum(1 for r in rows if r and isinstance(r[0], (int, float)))


def main():
    pkg = Path(sys.argv[1]) if len(sys.argv) > 1 else max((ROOT / "migration").glob("*.zip"))
    s = requests.Session()
    s.cookies.set("wordpress_test_cookie", "WP Cookie check")
    s.post(f"{URL}/wp-login.php", data={"log": "admin", "pwd": "admin-test-pw", "testcookie": "1"})
    plugins = s.get(f"{URL}/wp-admin/plugins.php").text
    m = re.search(r'href="(plugins\.php\?action=activate&amp;plugin=tds-rangliste[^"]+)"', plugins)
    if m:
        s.get(f"{URL}/wp-admin/" + html.unescape(m.group(1)))
    page = s.get(f"{URL}/wp-admin/admin.php?page=tdsr").text
    check("menu page loads", "TdS-Rangliste: Events" in page, page[:200])

    # migration
    mig = s.get(f"{URL}/wp-admin/admin.php?page=tdsr-migration").text
    data = nonce(mig, "tdsr_migration")
    data["replace"] = "1"
    r = s.post(f"{URL}/wp-admin/admin-post.php", data=data, files={"pkg": (pkg.name, pkg.read_bytes())})
    check("migration imported", "Übernommen: 13 Events, 49 Kategorien" in r.text, re.findall(r'class="notice[^>]*><p>(.*?)</p>', r.text))
    rows = re.findall(r'<tr><td><a href="([^"]+page=tdsr-event[^"]+)"><strong>(.*?)</strong>.*?</tr>', r.text, re.S)
    check("13 events listed", len(rows) == 13, len(rows))

    # every category's bout count matches openpyxl on the original file
    import zipfile, tempfile, json
    z = zipfile.ZipFile(pkg)
    man = json.loads(z.read("manifest.json"))
    tmp = Path(tempfile.mkdtemp())
    want, got = {}, {}
    for ev in man["events"]:
        if ev["hema"]:
            z.extract(ev["hema"], tmp)
        for c in ev["categories"]:
            if c["file"]:
                z.extract(c["file"], tmp)
                want[(ev["name"], c["name"])] = expected_bouts(tmp / c["file"])
    for link, name in rows:
        p = s.get(html.unescape(link)).text
        for cname, bouts in re.findall(r"<tr[^>]*><td><strong>(.*?)</strong>.*?</select></td><td><input[^>]*></td><td>(\d+)</td>", p, re.S):
            got[(html.unescape(name), html.unescape(cname))] = int(bouts)
    diff = {k: (want[k], got.get(k)) for k in want if want[k] != got.get(k)}
    check(f"bout counts of {len(want)} exports equal openpyxl", not diff, diff)
    check("total bouts", sum(got.values()) == sum(want.values()), (sum(got.values()), sum(want.values())))

    # manual flow: new event, upload two exports (one with browser suffix " (1)"), assignment suggested by name
    page = s.get(f"{URL}/wp-admin/admin.php?page=tdsr").text
    data = nonce(page, "tdsr_event_save")
    data.update(name="Testevent", location="Teststadt", counts="1", date="")
    r = s.post(f"{URL}/wp-admin/admin-post.php", data=data)
    check("event created", "Event gespeichert" in r.text and "<h1>Testevent</h1>" in r.text)
    ev = next(e for e in man["events"] if e["source"] == "turnier2" and e["source_id"] == 29)
    c1, c2 = ev["categories"][0], ev["categories"][1]
    up = nonce(r.text, "tdsr_upload")
    files = [("cats[]", (c1["name"] + ".xlsx", (tmp / c1["file"]).read_bytes())),
             ("cats[]", (c2["name"] + " (1).xlsx", (tmp / c2["file"]).read_bytes())),
             ("cats[]", ("kaputt.xlsx", b"no zip")),
             ("hema", ("x.xlsx", (tmp / ev["hema"]).read_bytes()))]
    r = s.post(f"{URL}/wp-admin/admin-post.php", data=up, files=files)
    t = html.unescape(r.text)
    check("upload 1 imported", f"„{c1['name']}“: {want[(ev['name'], c1['name'])]} Gänge importiert" in t)
    check("upload 2 name without (1)", f"„{c2['name']}“: {want[(ev['name'], c2['name'])]} Gänge importiert" in t)
    check("broken file rejected", "kaputt.xlsx: keine gültige ZIP/XLSX-Datei" in t, re.findall(r"kaputt[^<]*", t))
    check("hema imported", "HEMA-Ratings-Export:" in t)
    check("ranking suggested from existing name", f'value="{c1["ranking"]}" selected' in r.text)
    check("date filled from bouts", 'name="date" value="2026-11-28"' in r.text)
    # re-upload replaces
    r = s.post(f"{URL}/wp-admin/admin-post.php", data=nonce(r.text, "tdsr_upload"),
               files=[("cats[]", (c1["name"] + ".xlsx", (tmp / c1["file"]).read_bytes()))])
    check("re-upload replaces", "Gänge ersetzt" in html.unescape(r.text))
    # wrong file type for category (HEMA export)
    r = s.post(f"{URL}/wp-admin/admin-post.php", data=nonce(r.text, "tdsr_upload"),
               files=[("cats[]", ("Falsch.xlsx", (tmp / ev["hema"]).read_bytes()))])
    check("HEMA file as category rejected", "Blatt „Bouts“ fehlt" in html.unescape(r.text))
    # raw folder is not public
    raw = re.findall(r"raw-[A-Za-z0-9]+", r.text)
    check("raw folder name not shown", not raw, raw)
    # delete event
    m = re.search(r'href="([^"]+action=tdsr_event_delete[^"]+)"', r.text)
    r = s.get(html.unescape(m.group(1)))
    check("event deleted", "Testevent“ gelöscht" in html.unescape(r.text) and "<strong>Testevent</strong>" not in r.text)
    # no access without login
    r = requests.get(f"{URL}/wp-admin/admin-post.php?action=tdsr_event_delete&id=1", allow_redirects=False)
    check("delete without login refused", r.status_code in (302, 400, 403) or "Keine Berechtigung" in r.text, r.status_code)
    log = Path(__import__("os").environ["LOCALAPPDATA"]) / "tdsr-wptest/wordpress/wp-content/debug.log"
    errs = [l for l in (log.read_text(errors="replace").splitlines() if log.exists() else []) if "tds-rangliste" in l]
    check("no PHP warnings from plugin", not errs, errs[:3])
    print(f"\n{ok} passed, {fail} failed")
    sys.exit(1 if fail else 0)


if __name__ == "__main__":
    main()
