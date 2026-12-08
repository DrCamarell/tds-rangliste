<?php
/* Backend: menu "TdS-Rangliste" with events, event editor (uploads, category assignment) and data transfer. */

defined('ABSPATH') || exit;

add_action('admin_menu', function () {
    add_menu_page('TdS-Rangliste', 'TdS-Rangliste', TDSR_CAP, 'tdsr', 'tdsr_page_events', 'dashicons-awards', 31);
    add_submenu_page('tdsr', 'Events', 'Events', TDSR_CAP, 'tdsr', 'tdsr_page_events');
    add_submenu_page('tdsr', 'Event bearbeiten', '', TDSR_CAP, 'tdsr-event', 'tdsr_page_event');
    add_submenu_page('tdsr', 'Datenübernahme', 'Datenübernahme', TDSR_CAP, 'tdsr-migration', 'tdsr_page_migration');
    add_submenu_page('tdsr', 'Einstellungen', 'Einstellungen', TDSR_CAP, 'tdsr-settings', 'tdsr_page_settings');
});

/* Hide the editor entry in the menu (reachable from the event list only). */
add_action('admin_head', function () {
    remove_submenu_page('tdsr', 'tdsr-event');
});

add_action('admin_enqueue_scripts', function ($hook) {
    if (str_contains($hook, 'tdsr')) {
        wp_enqueue_style('tdsr-admin', TDSR_URL . 'assets/admin.css', [], TDSR_VERSION);
    }
});

function tdsr_admin_url(string $page, array $args = []): string {
    return add_query_arg(array_merge(['page' => $page], $args), admin_url('admin.php'));
}

function tdsr_check(string $action): void {
    if (!current_user_can(TDSR_CAP)) {
        wp_die('Keine Berechtigung.', 403);
    }
    check_admin_referer($action);
}

/** Show messages passed through a transient after a redirect. */
function tdsr_notice(?array $set = null): void {
    $key = 'tdsr_notice_' . get_current_user_id();
    if ($set !== null) {
        set_transient($key, $set, 120);
        return;
    }
    $n = get_transient($key);
    if ($n) {
        delete_transient($key);
        foreach ($n as [$type, $msg]) {
            printf('<div class="notice notice-%s"><p>%s</p></div>', esc_attr($type), esc_html($msg));
        }
    }
}

function tdsr_redirect(string $page, array $args = [], array $notices = []): void {
    if ($notices) {
        tdsr_notice($notices);
    }
    wp_safe_redirect(tdsr_admin_url($page, $args));
    exit;
}

/** Normalized $_FILES list for a multiple file input. */
function tdsr_uploaded(string $field): array {
    $f = $_FILES[$field] ?? null;
    if (!$f || empty($f['name'])) {
        return [];
    }
    $out = [];
    foreach ((array) $f['name'] as $i => $name) {
        $err = ((array) $f['error'])[$i];
        if ($err === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $out[] = ['name' => wp_unslash($name), 'tmp' => ((array) $f['tmp_name'])[$i], 'error' => $err];
    }
    return $out;
}

/** Recompute the rankings after a change; returns a notice. */
function tdsr_after_change(): array {
    try {
        $m = tdsr_rebuild();
        return ['info', sprintf('Ranglisten neu berechnet: %d Events, %d Kategorien, %d Gänge (%s s).', $m['events'], $m['categories'], $m['bouts'], $m['seconds'])];
    } catch (Throwable $ex) {
        return ['error', 'Neuberechnung fehlgeschlagen: ' . $ex->getMessage()];
    }
}

add_action('admin_post_tdsr_rebuild', function () {
    tdsr_check('tdsr_rebuild');
    tdsr_redirect('tdsr', [], [tdsr_after_change()]);
});

// ------------------------------------------------------------------ events list

function tdsr_page_events(): void {
    $events = tdsr_events();
    $loc = array_values(array_unique(array_filter(array_column($events, 'location'))));
    sort($loc);
    echo '<div class="wrap tdsr"><h1>TdS-Rangliste: Events</h1>';
    tdsr_notice();
    echo '<p>Ein Event ist eine Veranstaltung an einem Ort und Termin. Ihre Ergebnisse kommen als Excel-Exporte aus der Turniersoftware '
        . '(je Kategorie „Export“, dazu der HEMA-Ratings-Export).</p>';
    echo '<table class="widefat striped tdsr-events"><thead><tr><th>Event</th><th>Datum</th><th>Standort</th><th>Zählt</th>'
        . '<th>Kategorien</th><th>Gänge</th><th>Offen</th></tr></thead><tbody>';
    if (!$events) {
        echo '<tr><td colspan="7">Noch keine Events. Neues Event unten anlegen oder unter „Datenübernahme“ den Bestand übernehmen.</td></tr>';
    }
    foreach ($events as $e) {
        $cats = tdsr_categories((int) $e['id']);
        $bouts = array_sum(array_column($cats, 'bouts'));
        $todo = [];
        foreach ($cats as $c) {
            if ($c['ranking'] === '') $todo[] = 'Zuordnung fehlt';
            elseif ($c['file'] === '' && $c['ranking'] !== 'ignorieren') $todo[] = 'Datei fehlt';
        }
        if ($e['counts'] && $e['location'] === '') $todo[] = 'Standort fehlt';
        if ($e['counts'] && !$cats) $todo[] = 'keine Kategorien';
        printf('<tr><td><a href="%s"><strong>%s</strong></a>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%d</td><td>%d</td><td>%s</td></tr>',
            esc_url(tdsr_admin_url('tdsr-event', ['id' => $e['id']])), esc_html($e['name']),
            $e['source'] !== '' ? ' <span class="tdsr-src">' . esc_html($e['source'] . ($e['source_id'] ? '/' . $e['source_id'] : '')) . '</span>' : '',
            esc_html($e['date'] ? date_i18n('d.m.Y', strtotime($e['date'])) : '–'), esc_html($e['location']),
            $e['counts'] ? 'ja' : 'nein', count($cats), $bouts,
            $todo ? '<span class="tdsr-warn">' . esc_html(implode(', ', array_unique($todo))) . '</span>' : '✓');
    }
    echo '</tbody></table>';

    $built = get_option('tdsr_built');
    echo '<p><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    wp_nonce_field('tdsr_rebuild');
    echo '<input type="hidden" name="action" value="tdsr_rebuild">'
        . ($built ? esc_html(sprintf('Zuletzt berechnet: %s (%d Gänge). ', date_i18n('d.m.Y H:i', strtotime($built['time'])), $built['bouts'])) : 'Noch nicht berechnet. ');
    submit_button('Neu berechnen', 'secondary', 'submit', false);
    echo '</form></p>';

    echo '<h2>Neues Event</h2><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    wp_nonce_field('tdsr_event_save');
    echo '<input type="hidden" name="action" value="tdsr_event_save">';
    tdsr_event_fields(['name' => '', 'date' => '', 'location' => '', 'counts' => 1, 'source' => '', 'source_id' => ''], $loc);
    submit_button('Event anlegen');
    echo '</form></div>';
}

function tdsr_event_fields(array $e, array $locations): void {
    echo '<table class="form-table"><tbody>';
    printf('<tr><th><label for="tdsr-name">Name</label></th><td><input id="tdsr-name" name="name" class="regular-text" required value="%s">'
        . '<p class="description">Anzeigename, z. B. „Torneo di Spada a Rostock 2026“.</p></td></tr>', esc_attr($e['name']));
    printf('<tr><th><label for="tdsr-date">Datum</label></th><td><input id="tdsr-date" type="date" name="date" value="%s">'
        . '<p class="description">Erster Gefechtstag. Leer lassen: wird aus den Gängen der Exporte übernommen.</p></td></tr>', esc_attr((string) $e['date']));
    printf('<tr><th><label for="tdsr-loc">Standort</label></th><td><input id="tdsr-loc" name="location" list="tdsr-locs" value="%s">'
        . '<datalist id="tdsr-locs">%s</datalist></td></tr>', esc_attr($e['location']),
        implode('', array_map(fn($l) => '<option value="' . esc_attr($l) . '">', $locations)));
    printf('<tr><th>Zählt für die Liga</th><td><label><input type="checkbox" name="counts" value="1"%s> ja</label></td></tr>', checked($e['counts'], 1, false));
    printf('<tr><th><label for="tdsr-src">Herkunft</label></th><td><input id="tdsr-src" name="source" class="small-text" style="width:8em" value="%s" placeholder="turnier2"> / '
        . '<input name="source_id" type="number" min="1" class="small-text" value="%s" placeholder="ID">'
        . '<p class="description">Optional: Server und Turnier-ID in der Turniersoftware (für den späteren automatischen Abruf).</p></td></tr>',
        esc_attr($e['source']), esc_attr((string) $e['source_id']));
    echo '</tbody></table>';
}

add_action('admin_post_tdsr_event_save', function () {
    tdsr_check('tdsr_event_save');
    $id = (int) ($_POST['id'] ?? 0);
    $date = sanitize_text_field(wp_unslash($_POST['date'] ?? ''));
    $data = [
        'name'      => sanitize_text_field(wp_unslash($_POST['name'] ?? '')),
        'date'      => preg_match('/^\d{4}-\d\d-\d\d$/', $date) ? $date : null,
        'location'  => sanitize_text_field(wp_unslash($_POST['location'] ?? '')),
        'counts'    => empty($_POST['counts']) ? 0 : 1,
        'source'    => sanitize_key(wp_unslash($_POST['source'] ?? '')),
        'source_id' => ($_POST['source_id'] ?? '') !== '' ? absint($_POST['source_id']) : null,
    ];
    if ($data['name'] === '') {
        tdsr_redirect($id ? 'tdsr-event' : 'tdsr', $id ? ['id' => $id] : [], [['error', 'Name fehlt.']]);
    }
    if ($id && !tdsr_event($id)) {
        wp_die('Event nicht gefunden.', 404);
    }
    $id = tdsr_save_event($data, $id);
    tdsr_fill_date($id);
    tdsr_redirect('tdsr-event', ['id' => $id], [['success', 'Event gespeichert.'], tdsr_after_change()]);
});

/** Empty date -> first fight day from the exports. */
function tdsr_fill_date(int $id): void {
    $e = tdsr_event($id);
    if ($e && !$e['date']) {
        [$first] = tdsr_event_days($id);
        if ($first) {
            tdsr_save_event(['date' => $first], $id);
        }
    }
}

// ------------------------------------------------------------------ event editor

function tdsr_page_event(): void {
    $id = (int) ($_GET['id'] ?? 0);
    $e = tdsr_event($id);
    if (!$e) {
        echo '<div class="wrap"><h1>Event nicht gefunden</h1></div>';
        return;
    }
    $cats = tdsr_categories($id);
    $loc = array_values(array_unique(array_filter(array_column(tdsr_events(), 'location'))));
    $post = esc_url(admin_url('admin-post.php'));
    echo '<div class="wrap tdsr"><p><a href="' . esc_url(tdsr_admin_url('tdsr')) . '">← Alle Events</a></p>';
    echo '<h1>' . esc_html($e['name']) . '</h1>';
    tdsr_notice();
    [$first, $last] = tdsr_event_days($id);
    if ($first) {
        $span = $first === $last ? date_i18n('d.m.Y', strtotime($first)) : date_i18n('d.m.', strtotime($first)) . '–' . date_i18n('d.m.Y', strtotime($last));
        $hint = $e['date'] && $e['date'] !== $first ? ' <span class="tdsr-warn">(weicht vom eingetragenen Datum ab)</span>' : '';
        echo '<p>Gefechtstage laut Exporten: <strong>' . esc_html($span) . '</strong>' . $hint . '</p>';
    }

    // 1) uploads
    echo '<h2>Exporte hochladen</h2><form method="post" enctype="multipart/form-data" action="' . $post . '">';
    wp_nonce_field('tdsr_upload_' . $id);
    echo '<input type="hidden" name="action" value="tdsr_upload"><input type="hidden" name="id" value="' . $id . '">';
    echo '<table class="form-table"><tbody>'
        . '<tr><th><label for="tdsr-cat-files">Kategorie-Exporte</label></th><td><input id="tdsr-cat-files" type="file" name="cats[]" accept=".xlsx" multiple>'
        . '<p class="description">In der Turniersoftware je Kategorie „Export“ (Datei „&lt;Kategoriename&gt;.xlsx“). Mehrere auf einmal möglich. '
        . 'Eine Datei mit dem Namen einer vorhandenen Kategorie ersetzt deren Export.</p></td></tr>'
        . '<tr><th><label for="tdsr-hema-file">HEMA-Ratings-Export</label></th><td><input id="tdsr-hema-file" type="file" name="hema" accept=".xlsx">'
        . '<p class="description">Optional, liefert die HEMA-Ratings-IDs zum Zusammenführen von Personen. '
        . ($e['hema_file'] ? 'Vorhanden; eine neue Datei ersetzt ihn.' : 'Noch nicht vorhanden.') . '</p></td></tr>'
        . '</tbody></table>';
    submit_button('Hochladen', 'primary', 'submit', false);
    echo '</form>';

    // 2) categories
    echo '<h2>Kategorien</h2>';
    if (!$cats) {
        echo '<p>Noch keine Kategorien. Exporte oben hochladen.</p>';
    } else {
        echo '<p>Alle Kategorien desselben Turniers (z. B. Qualifier und Finals) bekommen dieselbe Zuordnung und werden zusammengelegt. '
            . 'Zusatzturniere (Beginner, Team, Buckler …) werden gleich gerechnet, zählen aber nicht zur Liga; dafür einen Namen eintragen.</p>';
        echo '<form method="post" action="' . $post . '">';
        wp_nonce_field('tdsr_cats_' . $id);
        echo '<input type="hidden" name="action" value="tdsr_cats_save"><input type="hidden" name="id" value="' . $id . '">';
        echo '<table class="widefat striped tdsr-cats"><thead><tr><th>Kategorie</th><th>Zuordnung</th><th>Zusatzturnier</th>'
            . '<th>Gänge</th><th>Tage</th><th>Gänge je Gefecht</th><th>Export</th><th></th></tr></thead><tbody>';
        foreach ($cats as $c) {
            $cid = (int) $c['id'];
            $opts = '<option value="">– bitte wählen –</option>';
            foreach (TDSR_RANKINGS as $k => $label) {
                $opts .= sprintf('<option value="%s"%s>%s</option>', esc_attr($k), selected($c['ranking'], $k, false), esc_html($label));
            }
            $stages = json_decode((string) $c['stages'], true) ?: [];
            $st = implode(', ', array_map(fn($k, $v) => "$k: $v", array_keys($stages), $stages));
            $days = $c['first_day'] ? date_i18n('d.m.', strtotime($c['first_day'])) . ($c['last_day'] !== $c['first_day'] ? '–' . date_i18n('d.m.', strtotime($c['last_day'])) : '') : '–';
            $del = wp_nonce_url(add_query_arg(['action' => 'tdsr_cat_delete', 'cat' => $cid], admin_url('admin-post.php')), 'tdsr_cat_delete_' . $cid);
            printf('<tr%s><td><strong>%s</strong>%s</td><td><select name="cat[%d][ranking]">%s</select></td>'
                . '<td><input name="cat[%d][discipline]" value="%s" placeholder="z. B. Seitschwert Beginner"></td>'
                . '<td>%d</td><td>%s</td><td><input name="cat[%d][stages]" value="%s" placeholder="Pool: 3, Finale: 5" title="Vorgegebene Gänge je Phase (Kategorieseite der Turniersoftware), nur für die Anzeige des Formats"></td>'
                . '<td>%s</td><td><a class="tdsr-del" href="%s" onclick="return confirm(\'Kategorie „%s“ samt Export löschen?\')">löschen</a></td></tr>',
                $c['ranking'] === '' ? ' class="tdsr-todo"' : '', esc_html($c['name']),
                $c['source_cat_id'] ? ' <span class="tdsr-src">#' . (int) $c['source_cat_id'] . '</span>' : '',
                $cid, $opts, $cid, esc_attr($c['discipline']), (int) $c['bouts'], esc_html($days), $cid, esc_attr($st),
                $c['file'] ? esc_html(date_i18n('d.m.Y H:i', strtotime((string) $c['uploaded']))) : '<span class="tdsr-warn">fehlt</span>',
                esc_url($del), esc_js($c['name']));
        }
        echo '</tbody></table>';
        submit_button('Zuordnung speichern');
        echo '</form>';
    }

    // DDHF export
    $ts = $e['counts'] ? tdsr_ddhf_tournaments(tdsr_tref($e)) : [];
    if ($ts) {
        $url = wp_nonce_url(add_query_arg(['action' => 'tdsr_ddhf', 'id' => $id], admin_url('admin-post.php')), 'tdsr_ddhf_' . $id);
        echo '<h2>DDHF-Meldung</h2><p>Ergebnisse in der Vorlage des DDHF-Ligamanagers, ein Blatt je Liga-Turnier ('
            . esc_html(implode(', ', array_column($ts, 'label'))) . '). Platz als Zahl, Verein wie beim Event gemeldet, '
            . 'Anonyme als „' . TDSR_DDHF_ANONYMOUS . '“.</p><p><a class="button" href="' . esc_url($url) . '">DDHF-Meldung herunterladen (xlsx)</a></p>';
    }

    // 3) event data
    echo '<h2>Eventdaten</h2><form method="post" action="' . $post . '">';
    wp_nonce_field('tdsr_event_save');
    echo '<input type="hidden" name="action" value="tdsr_event_save"><input type="hidden" name="id" value="' . $id . '">';
    tdsr_event_fields($e, $loc);
    submit_button('Speichern');
    echo '</form>';

    $del = wp_nonce_url(add_query_arg(['action' => 'tdsr_event_delete', 'id' => $id], admin_url('admin-post.php')), 'tdsr_event_delete_' . $id);
    printf('<h2>Event löschen</h2><p><a class="button tdsr-danger" href="%s" onclick="return confirm(\'Event „%s“ mit allen Kategorien und Exporten löschen?\')">Event löschen</a></p>',
        esc_url($del), esc_js($e['name']));
    echo '</div>';
}

add_action('admin_post_tdsr_upload', function () {
    $id = (int) ($_POST['id'] ?? 0);
    tdsr_check('tdsr_upload_' . $id);
    if (!tdsr_event($id)) {
        wp_die('Event nicht gefunden.', 404);
    }
    $msgs = [];
    foreach (tdsr_uploaded('cats') as $f) {
        try {
            if ($f['error'] !== UPLOAD_ERR_OK) {
                throw new TDSR_Xlsx_Error('Upload fehlgeschlagen (Fehler ' . $f['error'] . ')');
            }
            $r = tdsr_import_category($id, $f['tmp'], $f['name']);
            $msgs[] = ['success', sprintf('„%s“: %d Gänge %s.', $r['name'], $r['bouts'], $r['replaced'] ? 'ersetzt' : 'importiert')];
        } catch (Throwable $ex) {
            $msgs[] = ['error', $f['name'] . ': ' . $ex->getMessage()];
        }
    }
    foreach (tdsr_uploaded('hema') as $f) {
        try {
            if ($f['error'] !== UPLOAD_ERR_OK) {
                throw new TDSR_Xlsx_Error('Upload fehlgeschlagen (Fehler ' . $f['error'] . ')');
            }
            $msgs[] = ['success', sprintf('HEMA-Ratings-Export: %d Personen.', tdsr_import_hema($id, $f['tmp']))];
        } catch (Throwable $ex) {
            $msgs[] = ['error', $f['name'] . ': ' . $ex->getMessage()];
        }
    }
    tdsr_fill_date($id);
    if ($msgs) {
        $msgs[] = tdsr_after_change();
    }
    tdsr_redirect('tdsr-event', ['id' => $id], $msgs ?: [['warning', 'Keine Datei ausgewählt.']]);
});

add_action('admin_post_tdsr_cats_save', function () {
    $id = (int) ($_POST['id'] ?? 0);
    tdsr_check('tdsr_cats_' . $id);
    $own = array_column(tdsr_categories($id), null, 'id');
    $err = [];
    foreach ((array) ($_POST['cat'] ?? []) as $cid => $v) {
        $c = $own[(int) $cid] ?? null;
        if (!$c) {
            continue;
        }
        $v = wp_unslash($v);
        $rank = array_key_exists($v['ranking'] ?? '', TDSR_RANKINGS) ? $v['ranking'] : '';
        $disc = sanitize_text_field($v['discipline'] ?? '');
        if ($rank === 'extra' && $disc === '') {
            $err[] = ['error', "„{$c['name']}“: Zusatzturnier braucht einen Namen."];
        }
        $stages = [];
        foreach (array_filter(array_map('trim', explode(',', sanitize_text_field($v['stages'] ?? '')))) as $part) {
            if (preg_match('/^(.+?)\s*:\s*(\d+)$/', $part, $m)) {
                $stages[$m[1]] = (int) $m[2];
            } else {
                $err[] = ['error', "„{$c['name']}“: „{$part}“ ist keine Angabe der Form „Phase: Zahl“."];
            }
        }
        tdsr_save_category(['ranking' => $rank, 'discipline' => $rank === 'extra' ? $disc : '',
            'stages' => wp_json_encode((object) $stages)], (int) $cid);
    }
    tdsr_redirect('tdsr-event', ['id' => $id], array_merge([['success', 'Zuordnung gespeichert.']], $err, [tdsr_after_change()]));
});

add_action('admin_post_tdsr_cat_delete', function () {
    $cid = (int) ($_GET['cat'] ?? 0);
    tdsr_check('tdsr_cat_delete_' . $cid);
    $c = tdsr_category($cid);
    if (!$c) {
        wp_die('Kategorie nicht gefunden.', 404);
    }
    tdsr_delete_category($cid);
    tdsr_redirect('tdsr-event', ['id' => $c['event_id']], [['success', "Kategorie „{$c['name']}“ gelöscht."], tdsr_after_change()]);
});

add_action('admin_post_tdsr_event_delete', function () {
    $id = (int) ($_GET['id'] ?? 0);
    tdsr_check('tdsr_event_delete_' . $id);
    $e = tdsr_event($id);
    if ($e) {
        tdsr_delete_event($id);
    }
    tdsr_redirect('tdsr', [], [['success', 'Event „' . ($e['name'] ?? '') . '“ gelöscht.'], tdsr_after_change()]);
});

// ------------------------------------------------------------------ migration

function tdsr_page_migration(): void {
    $n = count(tdsr_events());
    echo '<div class="wrap tdsr"><h1>Datenübernahme</h1>';
    tdsr_notice();
    echo '<p>Übernimmt den Bestand der bisherigen Rangliste (Paket aus <code>tools/export_migration.py</code>): alle Events, Kategorien mit Zuordnung, '
        . 'Exporte, Einstellungen (Namens- und Vereinsvarianten, Mitgliedschaften, Standorte, Ausschluss, Logos).</p>';
    if ($n) {
        echo '<p class="tdsr-warn"><strong>Achtung:</strong> Es sind bereits ' . $n . ' Events vorhanden. Die Übernahme ersetzt alle Events, Exporte und Einstellungen.</p>';
    }
    echo '<form method="post" enctype="multipart/form-data" action="' . esc_url(admin_url('admin-post.php')) . '">';
    wp_nonce_field('tdsr_migration');
    echo '<input type="hidden" name="action" value="tdsr_migration"><p><input type="file" name="pkg" accept=".zip" required></p>';
    if ($n) {
        echo '<p><label><input type="checkbox" name="replace" value="1" required> Ja, alle vorhandenen Daten ersetzen</label></p>';
    }
    submit_button('Übernehmen');
    echo '</form></div>';
}

add_action('admin_post_tdsr_migration', function () {
    tdsr_check('tdsr_migration');
    if (tdsr_events() && empty($_POST['replace'])) {
        tdsr_redirect('tdsr-migration', [], [['error', 'Bitte das Ersetzen bestätigen.']]);
    }
    $f = tdsr_uploaded('pkg')[0] ?? null;
    if (!$f || $f['error'] !== UPLOAD_ERR_OK) {
        tdsr_redirect('tdsr-migration', [], [['error', 'Keine Datei oder Upload fehlgeschlagen.']]);
    }
    try {
        $r = tdsr_import_migration($f['tmp']);
    } catch (Throwable $ex) {
        tdsr_redirect('tdsr-migration', [], [['error', 'Übernahme fehlgeschlagen: ' . $ex->getMessage()]]);
    }
    $msgs = [['success', sprintf('Übernommen: %d Events, %d Kategorien, %d Logos.', $r['events'], $r['categories'], $r['logos'])]];
    foreach ($r['warnings'] as $w) {
        $msgs[] = ['warning', $w];
    }
    $msgs[] = tdsr_after_change();
    tdsr_redirect('tdsr', [], $msgs);
});

// ------------------------------------------------------------------ settings

function tdsr_page_settings(): void {
    $mode = tdsr_display_mode();
    echo '<div class="wrap tdsr"><h1>TdS-Rangliste: Einstellungen</h1>';
    tdsr_notice();
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    wp_nonce_field('tdsr_settings');
    echo '<input type="hidden" name="action" value="tdsr_settings"><h2>Anzeige</h2>'
        . '<p>Gilt für jede Seite mit dem Shortcode <code>[tds_rangliste]</code>.</p><fieldset>';
    foreach (TDSR_MODES as $k => $label) {
        printf('<p><label><input type="radio" name="display" value="%s"%s> %s</label></p>', esc_attr($k), checked($mode, $k, false), esc_html($label));
    }
    echo '</fieldset><p class="description">Einzelne Seiten können abweichen: <code>[tds_rangliste anzeige="kompakt"]</code> '
        . '(oder <code>vollbild</code>, <code>theme</code>). In der Kompaktansicht zusätzlich <code>jahr="2025"</code> '
        . 'und <code>rangliste="rapier_open"</code> (seitschwert_open, seitschwert_damen, rapier_open, rapier_damen).</p>';
    submit_button('Speichern');
    echo '</form>';

    $st = get_option('tdsr_update_status', []);
    echo '<h2>Updates</h2><p>Installiert: <strong>' . esc_html(TDSR_VERSION) . '</strong>';
    if (!empty($st['time'])) {
        echo '<br>Zuletzt bei GitHub geprüft: ' . esc_html(wp_date('d.m.Y H:i', (int) $st['time']));
        echo '<br>Ergebnis: ' . ($st['version'] !== '' ? 'neueste Version ' . esc_html($st['version']) . ' (über ' . esc_html($st['source']) . ')' : 'keine Antwort');
        if (!empty($st['errors'])) {
            echo '<br>Fehler: ' . esc_html(implode('; ', $st['errors']));
        }
    } else {
        echo '<br>Noch nicht bei GitHub geprüft.';
    }
    echo '</p><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    wp_nonce_field('tdsr_update_check');
    echo '<input type="hidden" name="action" value="tdsr_update_check">';
    submit_button('Jetzt prüfen', 'secondary');
    echo '</form></div>';
}

add_action('admin_post_tdsr_update_check', function () {
    tdsr_check('tdsr_update_check');
    $rel = tdsr_update_release(true);
    delete_site_transient('update_plugins');   // WordPress asks all update sources again
    wp_update_plugins();
    if (!$rel) {
        $n = ['error', 'GitHub nicht erreichbar, Details unten.'];
    } elseif (version_compare($rel['version'], TDSR_VERSION, '>')) {
        $n = ['success', 'Version ' . $rel['version'] . ' ist verfügbar: unter Plugins aktualisieren.'];
    } else {
        $n = ['success', 'Version ' . TDSR_VERSION . ' ist aktuell.'];
    }
    tdsr_redirect('tdsr-settings', [], [$n]);
});

add_action('admin_post_tdsr_settings', function () {
    tdsr_check('tdsr_settings');
    $m = sanitize_key(wp_unslash($_POST['display'] ?? ''));
    if (isset(TDSR_MODES[$m])) {
        update_option('tdsr_display', $m, false);
    }
    tdsr_redirect('tdsr-settings', [], [['success', 'Einstellungen gespeichert.']]);
});
