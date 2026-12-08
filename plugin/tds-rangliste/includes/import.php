<?php
/*
 * Import of exports from the legacy tournament app (uploaded by hand in the backend):
 *  - category export  GET /turnier/:tid/category/:cid/export  -> "<Kategoriename>.xlsx", sheets Bouts + Ranking
 *  - HEMA Ratings     GET /turnier/:tid/export_hemaratings    -> sheet Fighters (HEMA Ratings IDs)
 * and the one-time migration package of the Python version (tools/export_migration.py).
 */

defined('ABSPATH') || exit;

const TDSR_BOUTS_HEAD = ['fighter_1 id', 'fighter_1 name', 'fighter_1 team', 'fighter_2 id', 'fighter_2 name',
    'fighter_2 team', 'bout', 'fighter_1 points', 'fighter_2 points', 'date_time'];
const TDSR_RANKING_HEAD = ['#', 'ID', 'Name', 'Team', 'Unharmed', 'Points', 'Head', 'Cards', 'Fights'];

/**
 * Check a category export and summarize it.
 * @return array{bouts:int, first_day:?string, last_day:?string}
 */
function tdsr_check_category_export(string $path): array {
    $sh = tdsr_xlsx_read($path);
    foreach (['Bouts' => TDSR_BOUTS_HEAD, 'Ranking' => TDSR_RANKING_HEAD] as $name => $head) {
        if (!isset($sh[$name])) {
            throw new TDSR_Xlsx_Error("Blatt „{$name}“ fehlt – ist das ein Kategorie-Export der Turniersoftware?");
        }
        $got = array_map(fn($v) => trim((string) $v), array_slice($sh[$name][0] ?? [], 0, count($head)));
        if ($got !== $head) {
            throw new TDSR_Xlsx_Error("Blatt „{$name}“: unerwartete Spalten (" . implode(', ', $got) . ')');
        }
    }
    $n = 0;
    $days = [];
    foreach (array_slice($sh['Bouts'], 1) as $r) {
        if (isset($r[0]) && (is_int($r[0]) || is_float($r[0]))) {
            $n++;
            if (preg_match('/^(\d{4}-\d\d-\d\d)/', (string) ($r[9] ?? ''), $m)) {
                $days[] = $m[1];
            }
        }
    }
    sort($days);
    return ['bouts' => $n, 'first_day' => $days[0] ?? null, 'last_day' => $days ? end($days) : null];
}

function tdsr_check_hema_export(string $path): int {
    $sh = tdsr_xlsx_read($path);
    $head = array_map('strval', $sh['Fighters'][0] ?? []);
    if (!in_array('Name', $head, true) || !in_array('HEMA Ratings ID', $head, true)) {
        throw new TDSR_Xlsx_Error('Blatt „Fighters“ mit den Spalten Name und HEMA Ratings ID fehlt – ist das der HEMA-Ratings-Export?');
    }
    return count($sh['Fighters']) - 1;
}

/**
 * Add or replace the export of one category. The category name comes from the file name, which the legacy app
 * sets to "<Kategoriename>.xlsx" (browsers may add " (1)" for repeated downloads, which is removed).
 * @return array{id:int, name:string, replaced:bool, bouts:int}
 */
function tdsr_import_category(int $event_id, string $tmp, string $filename, bool $move = true, array $extra = []): array {
    $info = tdsr_check_category_export($tmp);
    $name = $extra['name'] ?? trim(preg_replace('/\s*\(\d+\)$/', '', preg_replace('/\.xlsx$/i', '', wp_basename($filename))));
    if ($name === '') {
        throw new TDSR_Xlsx_Error('Kategoriename fehlt (Dateiname)');
    }
    $existing = null;
    foreach (tdsr_categories($event_id) as $c) {
        if (isset($extra['source_cat_id']) ? (int) $c['source_cat_id'] === (int) $extra['source_cat_id']
                                           : mb_strtolower($c['name']) === mb_strtolower($name)) {
            $existing = $c;
            break;
        }
    }
    $sug = $existing ? ['ranking' => $existing['ranking'], 'discipline' => $existing['discipline']] : tdsr_suggest_ranking($name);
    $row = array_merge(['event_id' => $event_id, 'name' => $name], $sug, $extra, $info, ['uploaded' => current_time('mysql')]);
    $id = tdsr_save_category($row, $existing ? (int) $existing['id'] : 0);
    if ($existing) {
        tdsr_delete_raw($existing['file']);
    }
    $rel = tdsr_store_raw($tmp, $event_id, 'category_' . $id . '.xlsx', $move);
    tdsr_save_category(['file' => $rel], $id);
    return ['id' => $id, 'name' => $name, 'replaced' => (bool) $existing, 'bouts' => $info['bouts']];
}

function tdsr_import_hema(int $event_id, string $tmp, bool $move = true): int {
    $n = tdsr_check_hema_export($tmp);
    $e = tdsr_event($event_id);
    tdsr_delete_raw($e['hema_file'] ?? '');
    $rel = tdsr_store_raw($tmp, $event_id, 'hemaratings.xlsx', $move);
    tdsr_save_event(['hema_file' => $rel], $event_id);
    return $n;
}

/** Real fight days of an event (from the bouts), as the PO decided: never the creation date. */
function tdsr_event_days(int $event_id): array {
    $first = $last = null;
    foreach (tdsr_categories($event_id) as $c) {
        if ($c['first_day'] && (!$first || $c['first_day'] < $first)) $first = $c['first_day'];
        if ($c['last_day'] && (!$last || $c['last_day'] > $last)) $last = $c['last_day'];
    }
    return [$first, $last];
}

/**
 * Migration package of the Python version: manifest.json + files/<...>.xlsx + logos/<file>.
 * Replaces all events, categories and settings. Returns counts.
 */
function tdsr_import_migration(string $zip): array {
    $entries = tdsr_zip_entries($zip);
    $man = json_decode($entries['manifest.json'] ?? '', true);
    if (!is_array($man) || ($man['format'] ?? '') !== 'tds-rangliste-migration-1') {
        throw new TDSR_Xlsx_Error('manifest.json fehlt oder hat ein unbekanntes Format');
    }
    foreach (tdsr_events() as $e) {
        tdsr_delete_event((int) $e['id']);
    }
    $tmpdir = get_temp_dir() . 'tdsr-' . wp_generate_password(8, false);
    wp_mkdir_p($tmpdir);
    $put = function (string $name) use ($entries, $tmpdir): string {
        if (!isset($entries[$name]) || str_contains($name, '..')) {
            throw new TDSR_Xlsx_Error("Datei {$name} fehlt im Paket");
        }
        $p = $tmpdir . '/' . md5($name) . '.xlsx';
        file_put_contents($p, $entries[$name]);
        return $p;
    };
    $ne = $nc = 0;
    $warn = [];
    try {
        foreach ($man['events'] as $ev) {
            $eid = tdsr_save_event(['source' => $ev['source'], 'source_id' => $ev['source_id'], 'name' => $ev['name'],
                'date' => $ev['date'], 'counts' => $ev['counts'] ? 1 : 0, 'location' => $ev['location'] ?? '']);
            $ne++;
            if (!empty($ev['hema'])) {
                tdsr_import_hema($eid, $put($ev['hema']), false);
            }
            foreach ($ev['categories'] as $c) {
                $extra = ['name' => $c['name'], 'source_cat_id' => $c['source_cat_id'], 'ranking' => $c['ranking'] ?? '',
                    'discipline' => $c['discipline'] ?? '', 'stages' => wp_json_encode($c['stages'] ?? new stdClass())];
                if (!empty($c['file'])) {
                    tdsr_import_category($eid, $put($c['file']), $c['name'] . '.xlsx', false, $extra);
                } else {
                    tdsr_save_category(array_merge($extra, ['event_id' => $eid]));
                    $warn[] = "{$ev['name']}: „{$c['name']}“ ohne Export-Datei";
                }
                $nc++;
            }
        }
        $logos = 0;
        $ldir = wp_upload_dir()['basedir'] . '/tds-rangliste/logos';
        wp_mkdir_p($ldir);
        foreach ($entries as $name => $content) {
            if (preg_match('#^logos/([a-z0-9][a-z0-9._-]*\.(png|webp|jpg|jpeg|svg))$#i', $name, $m)) {
                file_put_contents("$ldir/{$m[1]}", $content);
                $logos++;
            }
        }
        update_option('tdsr_config', $man['config'] ?? [], false);
    } finally {
        array_map('unlink', glob("$tmpdir/*") ?: []);
        @rmdir($tmpdir);
    }
    return ['events' => $ne, 'categories' => $nc, 'logos' => $logos, 'warnings' => $warn];
}
