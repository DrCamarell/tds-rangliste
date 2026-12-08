# TdS-Rangliste (WordPress-Plugin)

Jahresranglisten der Torneo-di-Spada-Liga (HEMA) als WordPress-Plugin für schildwache-potsdam.de.
Ergebnisse kommen als Excel-Exporte aus der Turniersoftware und werden im WordPress-Backend hochgeladen.
Das Plugin rechnet die Wertung und zeigt die Ranglisten per Shortcode an.

Stand: Import und Rechnung fertig (Ergebnis identisch mit der Python-Version), Anzeige folgt.

## Aufbau

- `plugin/tds-rangliste/`: Plugin (PHP 8.1+, WordPress 6.4+, Prefix `tdsr_`). Der Excel-Leser nutzt das in WordPress
  enthaltene PclZip, die PHP-Erweiterung `zip` ist also nicht nötig.
- `tools/build_zip.py` → `dist/tds-rangliste-<version>.zip` (Installation: Plugins → Installieren → Plugin hochladen).
- `tools/testenv.py`: lokale Test-WordPress (SQLite, Port 8097).
- `tools/export_migration.py`: Paket für die einmalige Übernahme aus der bisherigen Python-Version.
- `tests/`: `admin_test.py` (Backend), `xlsx_test.py` (Excel-Leser gleich openpyxl), `parity_test.py`
  (Rechnung gleich der Python-Version, Referenz über `tools/python_reference.py`).

Keine Turnierdaten oder Namen in dieses Repository einchecken (`migration/` ist ausgeschlossen).

## Release

Version in `tds-rangliste.php` erhöhen (Header und `TDSR_VERSION`), `python tools/build_zip.py`, dann ein GitHub-Release
`vX.Y.Z` mit `dist/tds-rangliste-X.Y.Z.zip` anlegen. Installierte Plugins bieten das Update dann im WordPress-Backend an.

## Lizenz

GPL-3.0-or-later
