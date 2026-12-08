"""Backend pages Personen & Vereine, Vereinslogos, Prüfbericht (test WordPress with the migration imported).

  <tds-rangliste>/.venv/Scripts/python tests/config_test.py
Saving the settings unchanged must keep the page data identical to the Python version (run parity_test.py after).
No names are written to the output.
"""
import html
import io
import re
import sys

import requests

URL = "http://127.0.0.1:8097"
ok = fail = 0


def check(name, cond, info=""):
    global ok, fail
    ok, fail = ok + bool(cond), fail + (not cond)
    print(("PASS " if cond else "FAIL ") + name + (f"  ({info})" if info and not cond else ""))


def form(page, action):
    f = next(f for f in re.findall(r"<form[^>]*>(.*?)</form>", page, re.S) if f'value="{action}"' in f)
    data = dict(re.findall(r'<input type="hidden" name="([^"]+)" value="([^"]*)"', f))
    data.update(re.findall(r'name="(_wpnonce|_wp_http_referer)" value="([^"]*)"', f))
    for name, text in re.findall(r'<textarea[^>]*name="([^"]+)"[^>]*>(.*?)</textarea>', f, re.S):
        data[name] = html.unescape(text)
    return data


def notices(page):
    return [html.unescape(re.sub("<[^>]+>", "", n)) for n in re.findall(r'class="notice notice-\w+"><p>(.*?)</p>', page, re.S)]


def png(transparent):
    """Tiny 2x2 RGBA PNG."""
    import struct, zlib
    px = (b"\x00\x00\x00\x00" if transparent else b"\xff\xff\xff\xff") * 2
    raw = b"".join(b"\x00" + px for _ in range(2))
    chunk = lambda t, d: struct.pack(">I", len(d)) + t + d + struct.pack(">I", zlib.crc32(t + d) & 0xFFFFFFFF)
    return b"\x89PNG\r\n\x1a\n" + chunk(b"IHDR", struct.pack(">IIBBBBB", 2, 2, 8, 6, 0, 0, 0)) + chunk(b"IDAT", zlib.compress(raw)) + chunk(b"IEND", b"")


def main():
    s = requests.Session()
    s.cookies.set("wordpress_test_cookie", "WP Cookie check")
    s.post(f"{URL}/wp-login.php", data={"log": "admin", "pwd": "admin-test-pw", "testcookie": "1"})
    data_url = f"{URL}/wp-content/uploads/tds-rangliste/data.json"

    page = s.get(f"{URL}/wp-admin/admin.php?page=tdsr-people").text
    orig = form(page, "tdsr_people")
    check("people page lists the migrated settings", sum(bool(v.strip()) for k, v in orig.items() if k.startswith("f[")) >= 5)
    before = requests.get(data_url).json()
    r = s.post(f"{URL}/wp-admin/admin-post.php", data=orig)
    check("unchanged save accepted", "Gespeichert." in notices(r.text), notices(r.text))
    after = requests.get(data_url).json()
    before.pop("stand"), after.pop("stand")
    check("unchanged save keeps the page data", before == after)

    bad = dict(orig, **{"f[personen]": orig["f[personen]"] + "\nohne Gleichheitszeichen"})
    r = s.post(f"{URL}/wp-admin/admin-post.php", data=bad)
    check("bad line rejected, nothing saved", "Nichts gespeichert." in notices(r.text) and "ohne Gleichheitszeichen" in html.unescape(r.text))
    check("rejected text kept in the form", "ohne Gleichheitszeichen" in form(r.text, "tdsr_people")["f[personen]"])

    # anonymize the first ranked person of a table, then undo
    row = after["jahre"]["2025"]["rapier_open"][0]
    name = row["name"]
    r = s.post(f"{URL}/wp-admin/admin-post.php", data=dict(orig, **{"f[anonym]": orig["f[anonym]"] + "\n" + name}))
    d = requests.get(data_url).json()
    check("anonymized person shown as Anonymous", d["jahre"]["2025"]["rapier_open"][0]["name"] == "Anonymous"
          and d["jahre"]["2025"]["rapier_open"][0]["verein"] == "")
    raw = requests.get(data_url).text
    check("anonymized name nowhere in the page data", name not in raw)
    s.post(f"{URL}/wp-admin/admin-post.php", data=form(s.get(f"{URL}/wp-admin/admin.php?page=tdsr-people").text, "tdsr_people") | {"f[anonym]": orig["f[anonym]"]})
    d = requests.get(data_url).json()
    d.pop("stand")
    check("undo restores the page data", d == after)

    # logos
    page = s.get(f"{URL}/wp-admin/admin.php?page=tdsr-logos").text
    n_before = page.count("tdsr_logo_delete")
    club = "Testverein Ärger e.V."
    r = s.post(f"{URL}/wp-admin/admin-post.php", data=form(page, "tdsr_logo") | {"club": club},
               files={"logo": ("mein logo.png", png(False), "image/png")})
    t = notices(r.text)
    check("logo saved with clean file name", any("testverein-aerger-e-v.png" in x for x in t), t)
    check("warning for unknown club", any("kommt in den Ranglisten nicht vor" in x for x in t))
    check("warning for opaque background", any("nicht durchsichtig" in x for x in t))
    check("logo file served", requests.get(f"{URL}/wp-content/uploads/tds-rangliste/logos/testverein-aerger-e-v.png").status_code == 200)
    r = s.post(f"{URL}/wp-admin/admin-post.php", data=form(r.text, "tdsr_logo") | {"club": club},
               files={"logo": ("x.png", png(True), "image/png")})
    check("transparent logo without warning", not any("nicht durchsichtig" in x for x in notices(r.text)))
    r = s.post(f"{URL}/wp-admin/admin-post.php", data=form(r.text, "tdsr_logo") | {"club": club},
               files={"logo": ("x.png", b"<?php echo 1;", "image/png")})
    check("non-image rejected", any("Nur PNG" in x for x in notices(r.text)))
    m = re.search(r'href="([^"]+action=tdsr_logo_delete[^"]*Testverein[^"]*)"', r.text)
    r = s.get(html.unescape(m.group(1)))
    check("logo removed", any("entfernt" in x for x in notices(r.text)) and r.text.count("tdsr_logo_delete") == n_before
          and requests.get(f"{URL}/wp-content/uploads/tds-rangliste/logos/testverein-aerger-e-v.png", allow_redirects=False).status_code != 200)

    # report
    r = s.get(f"{URL}/wp-admin/admin.php?page=tdsr-report").text
    secs = dict((a, int(b)) for a, b in re.findall(r"<summary><strong>(.*?)</strong> \((\d+)\)</summary>", html.unescape(r)))
    check("report sections", len(secs) >= 10 and secs.get("Karten (nur Anzeige, T8)", 0) > 0, secs)
    print("report:", {k: v for k, v in secs.items()})
    print(f"\n{ok} passed, {fail} failed")
    sys.exit(1 if fail else 0)


if __name__ == "__main__":
    main()
