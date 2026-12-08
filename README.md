# TdS-Rangliste (WordPress-Plugin)

Jahresranglisten der Torneo-di-Spada-Liga (HEMA) als WordPress-Plugin für schildwache-potsdam.de.
Ergebnisse kommen als Excel-Exporte aus der Turniersoftware und werden im WordPress-Backend hochgeladen.
Das Plugin rechnet die Wertung und zeigt die Ranglisten per Shortcode an.

Stand: 0.1.0, Grundgerüst und Import. Rechnung und Anzeige folgen.

## Aufbau

- `plugin/tds-rangliste/`: Plugin (PHP 8.1+, WordPress 6.4+, Prefix `tdsr_`). Der Excel-Leser nutzt das in WordPress
  enthaltene PclZip, die PHP-Erweiterung `zip` ist also nicht nötig.
- `tools/build_zip.py` → `dist/tds-rangliste-<version>.zip` (Installation: Plugins → Installieren → Plugin hochladen).
- `tools/testenv.py`: lokale Test-WordPress (SQLite, Port 8097).
- `tools/export_migration.py`: Paket für die einmalige Übernahme aus der bisherigen Python-Version.
- `tests/`: `admin_test.py` (Backend), `xlsx_test.py` (Excel-Leser gleich openpyxl).

Keine Turnierdaten oder Namen in dieses Repository einchecken (`migration/` ist ausgeschlossen).

## Lizenz

GPL-3.0-or-later
