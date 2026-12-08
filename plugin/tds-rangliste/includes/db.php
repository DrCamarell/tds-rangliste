<?php
/*
 * Tables:
 *  tdsr_events      one event (Veranstaltung) of the league, e.g. "Torneo di Spada a Rostock 2026"
 *  tdsr_categories  one category of the legacy app inside an event, with its export file and its
 *                   assignment to a ranking (seitschwert_open | seitschwert_damen | rapier_open | rapier_damen |
 *                   extra | ignorieren; '' = not assigned yet). All categories of an event with the same
 *                   ranking form one tournament (A1).
 * PO-maintained settings (name variants, clubs, memberships, locations, exclusions, logos, ...) are kept in the
 * option tdsr_config, an array with the same structure as the YAML files in config/ of the Python version.
 */

defined('ABSPATH') || exit;

const TDSR_RANKINGS = [
    'seitschwert_open'  => 'Seitschwert Offen',
    'seitschwert_damen' => 'Seitschwert Damen+',
    'rapier_open'       => 'Rapier Offen',
    'rapier_damen'      => 'Rapier Damen+',
    'extra'             => 'Zusatzturnier (ohne Wertung)',
    'ignorieren'        => 'ignorieren',
];

function tdsr_table(string $name): string {
    global $wpdb;
    return $wpdb->prefix . 'tdsr_' . $name;
}

function tdsr_install_schema(): void {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $c = $wpdb->get_charset_collate();
    $e = tdsr_table('events');
    $k = tdsr_table('categories');
    dbDelta("CREATE TABLE $e (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  source varchar(32) NOT NULL DEFAULT '',
  source_id int(11) DEFAULT NULL,
  name varchar(200) NOT NULL DEFAULT '',
  date date DEFAULT NULL,
  counts tinyint(1) NOT NULL DEFAULT 1,
  location varchar(100) NOT NULL DEFAULT '',
  hema_file varchar(255) NOT NULL DEFAULT '',
  created datetime DEFAULT NULL,
  PRIMARY KEY  (id)
) $c;");
    dbDelta("CREATE TABLE $k (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  event_id bigint(20) unsigned NOT NULL,
  source_cat_id int(11) DEFAULT NULL,
  name varchar(200) NOT NULL DEFAULT '',
  ranking varchar(32) NOT NULL DEFAULT '',
  discipline varchar(100) NOT NULL DEFAULT '',
  stages text,
  file varchar(255) NOT NULL DEFAULT '',
  first_day date DEFAULT NULL,
  last_day date DEFAULT NULL,
  bouts int(11) NOT NULL DEFAULT 0,
  uploaded datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY event_id (event_id)
) $c;");
    update_option('tdsr_db_version', TDSR_VERSION, false);
}

/** Events, newest first. */
function tdsr_events(): array {
    global $wpdb;
    return $wpdb->get_results('SELECT * FROM ' . tdsr_table('events') . ' ORDER BY date DESC, id DESC', ARRAY_A) ?: [];
}

function tdsr_event(int $id): ?array {
    global $wpdb;
    return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . tdsr_table('events') . ' WHERE id = %d', $id), ARRAY_A) ?: null;
}

function tdsr_categories(int $event_id): array {
    global $wpdb;
    return $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . tdsr_table('categories')
        . ' WHERE event_id = %d ORDER BY COALESCE(source_cat_id, 2147483647), id', $event_id), ARRAY_A) ?: [];
}

function tdsr_category(int $id): ?array {
    global $wpdb;
    return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . tdsr_table('categories') . ' WHERE id = %d', $id), ARRAY_A) ?: null;
}

/** Insert or update an event; returns its id. */
function tdsr_save_event(array $data, int $id = 0): int {
    global $wpdb;
    $row = array_intersect_key($data, array_flip(['source', 'source_id', 'name', 'date', 'counts', 'location', 'hema_file']));
    if ($id) {
        $wpdb->update(tdsr_table('events'), $row, ['id' => $id]);
        return $id;
    }
    $row['created'] = current_time('mysql');
    $wpdb->insert(tdsr_table('events'), $row);
    return (int) $wpdb->insert_id;
}

function tdsr_save_category(array $data, int $id = 0): int {
    global $wpdb;
    $row = array_intersect_key($data, array_flip(['event_id', 'source_cat_id', 'name', 'ranking', 'discipline', 'stages',
        'file', 'first_day', 'last_day', 'bouts', 'uploaded']));
    if ($id) {
        $wpdb->update(tdsr_table('categories'), $row, ['id' => $id]);
        return $id;
    }
    $wpdb->insert(tdsr_table('categories'), $row);
    return (int) $wpdb->insert_id;
}

function tdsr_delete_category(int $id): void {
    global $wpdb;
    $c = tdsr_category($id);
    if ($c) {
        tdsr_delete_raw($c['file']);
        $wpdb->delete(tdsr_table('categories'), ['id' => $id]);
    }
}

function tdsr_delete_event(int $id): void {
    global $wpdb;
    foreach (tdsr_categories($id) as $c) {
        tdsr_delete_category((int) $c['id']);
    }
    $e = tdsr_event($id);
    if ($e) {
        tdsr_delete_raw($e['hema_file']);
        $wpdb->delete(tdsr_table('events'), ['id' => $id]);
    }
}

/**
 * Suggested assignment for a category name: the one used most recently for the same name (case-insensitive),
 * as in kategorien.yml where a name entry applies everywhere.
 */
function tdsr_suggest_ranking(string $name): array {
    global $wpdb;
    $r = $wpdb->get_row($wpdb->prepare('SELECT ranking, discipline FROM ' . tdsr_table('categories')
        . " WHERE LOWER(name) = LOWER(%s) AND ranking <> '' ORDER BY id DESC LIMIT 1", $name), ARRAY_A);
    return $r ?: ['ranking' => '', 'discipline' => ''];
}

/** PO settings (structure as config/*.yml of the Python version). */
function tdsr_config(?string $key = null) {
    $cfg = get_option('tdsr_config', []);
    return $key === null ? $cfg : ($cfg[$key] ?? []);
}
