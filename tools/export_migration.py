"""Package the data of the Python version (tds-rangliste) for the plugin's "Datenübernahme" page.

  <tds-rangliste>/.venv/Scripts/python tools/export_migration.py [path to tds-rangliste]

Writes migration/tds-migration-<date>.zip (git-ignored: contains names and results). Content:
  manifest.json  events with categories (assignment from kategorien.yml, location from standorte.yml,
                 bouts per stage from the saved category pages) and all other config/*.yml as JSON
  files/...      category exports and HEMA Ratings exports from data/raw/
  logos/...      club logos listed in config/logos.yml
Only events with at least one saved category export are included.
"""
import datetime
import json
import sys
import zipfile
from pathlib import Path

import yaml

ROOT = Path(__file__).resolve().parent.parent
SRC = Path(sys.argv[1]) if len(sys.argv) > 1 else ROOT.parent / "tds-rangliste"
sys.path.insert(0, str(SRC))
from tds.parse import StructureError, parse_category_stages  # noqa: E402

CFG, RAW = SRC / "config", SRC / "data" / "raw"
SKIP_CFG = {"turniere", "kategorien", "standorte"}  # go into the events/categories tables


def load(name):
    return yaml.safe_load((CFG / f"{name}.yml").read_text(encoding="utf-8")) or {}


def main():
    turniere = load("turniere")["turniere"]
    kat = load("kategorien")["kategorien"]
    standorte = load("standorte").get("standorte", {})
    listings = {p.parent.name: {t["id"]: t for t in json.loads(p.read_text(encoding="utf-8"))["turniere"]}
                for p in RAW.glob("*/turniere.json")}
    events, files = [], {}
    for t in turniere:
        tref = f"{t['server']}/{t['id']}"
        d = RAW / tref
        if not any(d.glob("category_*.xlsx")):
            continue
        cats = []
        for k in listings[t["server"]][t["id"]]["categories"]:
            e = kat.get(f"{tref}/{k['id']}") or kat.get(k["name"]) or {}
            x, h = d / f"category_{k['id']}.xlsx", d / f"category_{k['id']}.html"
            stages = {}
            if h.exists():
                try:
                    stages = parse_category_stages(h.read_text(encoding="utf-8"))
                except StructureError:
                    pass
            c = {"source_cat_id": k["id"], "name": k["name"], "ranking": e.get("rangliste", ""),
                 "discipline": e.get("disziplin", ""), "stages": stages, "file": ""}
            if x.exists():
                c["file"] = f"files/{tref}/{x.name}"
                files[c["file"]] = x
            cats.append(c)
        ev = {"source": t["server"], "source_id": t["id"], "name": t["name"], "date": str(t["datum"]),
              "counts": t["zaehlt"] in (True, "ja"), "location": standorte.get(tref, ""), "categories": cats, "hema": ""}
        if (d / "hemaratings.xlsx").exists():
            ev["hema"] = f"files/{tref}/hemaratings.xlsx"
            files[ev["hema"]] = d / "hemaratings.xlsx"
        events.append(ev)

    config = {p.stem: yaml.safe_load(p.read_text(encoding="utf-8")) or {}
              for p in sorted(CFG.glob("*.yml")) if p.stem not in SKIP_CFG}
    for f in (config.get("logos", {}).get("logos") or {}).values():
        files[f"logos/{f}"] = SRC / "assets" / "logos" / f

    out = ROOT / "migration" / f"tds-migration-{datetime.date.today()}.zip"
    out.parent.mkdir(exist_ok=True)
    man = {"format": "tds-rangliste-migration-1", "created": datetime.datetime.now().isoformat(timespec="seconds"),
           "events": events, "config": config}
    with zipfile.ZipFile(out, "w", zipfile.ZIP_DEFLATED) as z:
        z.writestr("manifest.json", json.dumps(man, ensure_ascii=False, indent=1, default=str))
        for name, p in files.items():
            z.write(p, name)
    print(f"{out}: {len(events)} events, {sum(len(e['categories']) for e in events)} categories, {len(files)} files")


if __name__ == "__main__":
    main()
