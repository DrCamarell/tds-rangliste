"""Display modes of [tds_rangliste] in the test WordPress (needs a published page with the shortcode).

  <tds-rangliste>/.venv/Scripts/python tests/frontend_test.py
Uses Edge headless for the framed mode. Leaves the setting at "vollbild".
"""
import re
import subprocess
import sys

import requests

URL = "http://127.0.0.1:8097"
EDGE = r"C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe"
ok = fail = 0


def check(name, cond, info=""):
    global ok, fail
    ok, fail = ok + bool(cond), fail + (not cond)
    print(("PASS " if cond else "FAIL ") + name + (f"  ({info})" if info and not cond else ""))


def dom(url):
    return subprocess.run([EDGE, "--headless=new", "--disable-gpu", "--virtual-time-budget=10000", "--dump-dom", url],
                          capture_output=True, text=True, encoding="utf-8", errors="replace", timeout=120).stdout


def main():
    s = requests.Session()
    s.cookies.set("wordpress_test_cookie", "WP Cookie check")
    s.post(f"{URL}/wp-login.php", data={"log": "admin", "pwd": "admin-test-pw", "testcookie": "1"})
    pages = requests.get(f"{URL}/?rest_route=/wp/v2/pages&_fields=id,content&per_page=100").json()
    page = next(p["id"] for p in pages if "tds_rangliste" in p["content"]["rendered"] or "TdS-Rangliste" in p["content"]["rendered"]
                or "tdsr" in p["content"]["rendered"])
    purl = f"{URL}/?page_id={page}"

    def mode(m):
        html = s.get(f"{URL}/wp-admin/admin.php?page=tdsr-settings").text
        form = next(f for f in re.findall(r"<form[^>]*>(.*?)</form>", html, re.S) if 'value="tdsr_settings"' in f)
        data = dict(re.findall(r'name="(_wpnonce|_wp_http_referer|action)" value="([^"]*)"', form))
        r = s.post(f"{URL}/wp-admin/admin-post.php", data={**data, "display": m})
        check(f"setting {m} saved", "Einstellungen gespeichert" in r.text and f'value="{m}" checked' in r.text)

    mode("vollbild")
    r = requests.get(purl).text
    check("vollbild: ranking page without theme", "const DATA = {" in r and "wp-site-blocks" not in r)

    mode("kompakt")
    r = requests.get(purl).text
    tables = list(dict.fromkeys(re.findall(r"<h3>(.*?)</h3>", r)))  # the test page may hold the shortcode twice
    check("kompakt: in theme", "wp-site-blocks" in r and 'class="tdsr-kompakt"' in r and "const DATA" not in r)
    check("kompakt: four rankings of the newest year", len(tables) == 4 and all(t.endswith("2026") for t in tables), tables)
    check("kompakt: rows", r.count("<tr><td class=\"n\">") > 20)
    r = requests.get(purl + "&tdsr_jahr=2025&lang=en").text
    check("kompakt: year switch and English", "<h3>Sidesword Open 2025</h3>" in r and ">Rank<" in r)
    full = re.search(r'href="([^"]*tdsr_view=1[^"]*)"', r)
    check("kompakt: link to full view", full and "const DATA = {" in requests.get(full.group(1).replace("&#038;", "&").replace("&amp;", "&")).text)

    mode("theme")
    r = requests.get(purl).text
    check("theme: iframe in theme", "wp-site-blocks" in r and 'id="tdsr-frame"' in r and "const DATA" not in r)
    d = dom(purl + "#ewig/seitschwert_open")
    fr = re.search(r'<iframe id="tdsr-frame"[^>]*>', d)
    tag = fr.group(0) if fr else ""
    h = re.search(r"[; ]height: (\d+)px", tag)
    check("theme: frame sized to content", h and int(h.group(1)) > 1000, tag[:300])
    check("theme: route passed to frame", "tdsr_view=1#ewig/seitschwert_open" in tag.replace("&amp;", "&"), tag[:300])
    framed = requests.get(f"{URL}/?tdsr_view=1")
    check("framed page only same origin", framed.headers.get("X-Frame-Options") == "SAMEORIGIN")

    mode("vollbild")
    print(f"\n{ok} passed, {fail} failed")
    sys.exit(1 if fail else 0)


if __name__ == "__main__":
    main()
