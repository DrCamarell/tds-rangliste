<?php
/*
 * Backend pages for the settings that were YAML files in config/ of the Python version:
 * Personen & Vereine (exclusion, anonymous, name and club variants, memberships, withdrawals), Logos, Prüfbericht.
 * Settings are edited as text, one entry per line; nothing is saved if a line cannot be read.
 */

defined('ABSPATH') || exit;

add_action('admin_menu', function () {
    add_submenu_page('tdsr', 'Personen & Vereine', 'Personen & Vereine', TDSR_CAP, 'tdsr-people', 'tdsr_page_people');
    add_submenu_page('tdsr', 'Vereinslogos', 'Vereinslogos', TDSR_CAP, 'tdsr-logos', 'tdsr_page_logos');
    add_submenu_page('tdsr', 'Prüfbericht', 'Prüfbericht', TDSR_CAP, 'tdsr-report', 'tdsr_page_report');
}, 20);

/** The text fields: id => [label, help, config file, config key, kind]. kind: list | map | multi | runden */
const TDSR_PEOPLE_FIELDS = [
    'anonym' => ['Anonym', 'Erscheinen als „Anonymous“ ohne Verein, ohne Profil, auch als Gegner. Ein Name je Zeile.', 'ausschluss', 'anonym', 'list'],
    'ausschluss' => ['Ausgeschlossen', 'Erscheinen gar nicht in den Ranglisten (als Gegner „Anonymous“). Ein Name je Zeile.', 'ausschluss', 'personen', 'list'],
    'personen' => ['Namensvarianten', 'Andere Schreibweise oder alter Name = Name, unter dem die Person erscheint. Alte Namen erscheinen nirgends auf der Seite.', 'personen', 'varianten', 'map'],
    'vereine' => ['Vereins-Schreibweisen', 'Schreibweise aus der Turniersoftware = Vereinsname, wie er erscheinen soll.', 'vereine', 'varianten', 'map'],
    'alternativ' => ['Weitere Vereinsnamen', 'Vereinsname = weitere Namen (mit ; getrennt), z. B. frühere Namen; nur zur Anzeige auf der Vereinsseite.', 'vereine', 'alternativnamen', 'multi'],
    'doppelt' => ['Doppelte Mitgliedschaft', 'Name = Verein A; Verein B (Person erscheint bei beiden Vereinen).', 'mitgliedschaften', 'doppelt', 'multi'],
    'wie_gemeldet' => ['Verein wie gemeldet', 'Für diese Personen gilt je Event der gemeldete Verein (keine Regel „Neues gilt ab dann“). Ein Name je Zeile.', 'mitgliedschaften', 'wie_gemeldet', 'list'],
    'runden' => ['Weitergekommen, nicht angetreten', 'Event | Rangliste | Name, z. B. „turnier/15 | rapier_open | Vorname Nachname“. Nur vom PO bestätigte Fälle.', 'runden', 'nicht_weiter_angetreten', 'runden'],
];

function tdsr_field_text(string $kind, $value): string {
    $lines = [];
    foreach ((array) $value as $k => $v) {
        $lines[] = match ($kind) {
            'list' => (string) $v,
            'map' => "$k = $v",
            'multi' => "$k = " . implode('; ', (array) $v),
            'runden' => "{$v['event']} | {$v['turnier']} | {$v['name']}",
        };
    }
    return implode("\n", $lines);
}

/** @return array{0: mixed, 1: list<string>} parsed value and the lines that could not be read */
function tdsr_field_parse(string $kind, string $text): array {
    $out = [];
    $bad = [];
    foreach (preg_split('/\R/u', $text) as $line) {
        $line = trim(preg_replace('/\s+/u', ' ', $line));
        if ($line === '') {
            continue;
        }
        if ($kind === 'list') {
            $out[] = $line;
            continue;
        }
        if ($kind === 'runden') {
            $p = array_map('trim', explode('|', $line));
            if (count($p) === 3 && $p[0] !== '' && isset(TDSR_LABELS[$p[1]]) && $p[2] !== '') {
                $out[] = ['event' => $p[0], 'turnier' => $p[1], 'name' => $p[2]];
            } else {
                $bad[] = $line;
            }
            continue;
        }
        $p = array_map('trim', explode('=', $line, 2));
        if (count($p) !== 2 || $p[0] === '' || $p[1] === '') {
            $bad[] = $line;
            continue;
        }
        $out[$p[0]] = $kind === 'map' ? $p[1] : array_values(array_filter(array_map('trim', explode(';', $p[1])), 'strlen'));
    }
    return [$out, $bad];
}

function tdsr_page_people(): void {
    $cfg = tdsr_config();
    $kept = get_transient('tdsr_people_' . get_current_user_id()) ?: [];
    delete_transient('tdsr_people_' . get_current_user_id());
    echo '<div class="wrap tdsr"><h1>Personen &amp; Vereine</h1>';
    tdsr_notice();
    echo '<p>Änderungen wirken nach dem Speichern sofort (die Ranglisten werden neu berechnet). '
        . 'Vorschläge für Schreibvarianten stehen im <a href="' . esc_url(tdsr_admin_url('tdsr-report')) . '">Prüfbericht</a>. '
        . 'Namen zusammenführen nur, wenn sicher ist, dass es dieselbe Person ist.</p>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    wp_nonce_field('tdsr_people');
    echo '<input type="hidden" name="action" value="tdsr_people"><table class="form-table"><tbody>';
    foreach (TDSR_PEOPLE_FIELDS as $id => [$label, $help, $file, $key, $kind]) {
        $text = $kept[$id] ?? tdsr_field_text($kind, $cfg[$file][$key] ?? []);
        $rows = max(3, min(20, substr_count($text, "\n") + 2));
        printf('<tr><th><label for="tdsr-%1$s">%2$s</label></th><td><textarea id="tdsr-%1$s" name="f[%1$s]" rows="%3$d" class="large-text code">%4$s</textarea>'
            . '<p class="description">%5$s</p></td></tr>', esc_attr($id), esc_html($label), $rows, esc_textarea($text), esc_html($help));
    }
    echo '</tbody></table>';
    submit_button('Speichern und neu berechnen');
    echo '</form></div>';
}

add_action('admin_post_tdsr_people', function () {
    tdsr_check('tdsr_people');
    $in = wp_unslash((array) ($_POST['f'] ?? []));
    $cfg = tdsr_config();
    $errors = [];
    foreach (TDSR_PEOPLE_FIELDS as $id => [$label, , $file, $key, $kind]) {
        [$val, $bad] = tdsr_field_parse($kind, sanitize_textarea_field($in[$id] ?? ''));
        foreach ($bad as $line) {
            $errors[] = ['error', "$label: Zeile „{$line}“ hat nicht das erwartete Format."];
        }
        $cfg[$file][$key] = $val;
    }
    if ($errors) {
        set_transient('tdsr_people_' . get_current_user_id(), array_map('sanitize_textarea_field', $in), 300);
        tdsr_redirect('tdsr-people', [], array_merge([['error', 'Nichts gespeichert.']], $errors));
    }
    update_option('tdsr_config', $cfg, false);
    tdsr_redirect('tdsr-people', [], [['success', 'Gespeichert.'], tdsr_after_change()]);
});

// ------------------------------------------------------------------ logos

function tdsr_logo_dir(): array {
    $u = wp_upload_dir();
    return [$u['basedir'] . '/tds-rangliste/logos', $u['baseurl'] . '/tds-rangliste/logos'];
}

/** Clubs as shown in the current rankings (for the selection). */
function tdsr_known_clubs(): array {
    $file = wp_upload_dir()['basedir'] . '/tds-rangliste/data.json';
    $d = is_file($file) ? json_decode((string) file_get_contents($file), true) : [];
    $clubs = [];
    foreach ($d['jahre'] ?? [] as $tables) {
        foreach ($tables as $rows) {
            foreach ($rows as $r) {
                foreach (array_merge([$r['verein']], array_column($r['turniere'], 'verein')) as $v) {
                    foreach (explode(' / ', (string) $v) as $c) {
                        if ($c !== '') {
                            $clubs[$c] = true;
                        }
                    }
                }
            }
        }
    }
    $clubs = array_map('strval', array_keys($clubs));
    sort($clubs, SORT_STRING | SORT_FLAG_CASE);
    return $clubs;
}

/** null if the corners are transparent, else a warning. */
function tdsr_logo_background(string $path): ?string {
    if (!function_exists('imagecreatefromstring')) {
        return null;
    }
    $im = @imagecreatefromstring((string) file_get_contents($path));
    if (!$im) {
        return null;
    }
    $w = imagesx($im);
    $h = imagesy($im);
    $opaque = 0;
    foreach ([[0, 0], [$w - 1, 0], [0, $h - 1], [$w - 1, $h - 1]] as [$x, $y]) {
        $c = imagecolorsforindex($im, imagecolorat($im, $x, $y));
        $opaque += (int) ($c['alpha'] === 0);
    }
    imagedestroy($im);
    return $opaque === 4 ? 'Der Hintergrund ist nicht durchsichtig (alle Ecken deckend). Das Logo erscheint dann mit Kachel; besser eine PNG/WebP mit transparentem Hintergrund verwenden.' : null;
}

function tdsr_page_logos(): void {
    [$dir, $url] = tdsr_logo_dir();
    $logos = tdsr_config('logos')['logos'] ?? [];
    echo '<div class="wrap tdsr"><h1>Vereinslogos</h1>';
    tdsr_notice();
    echo '<p>Ein Logo erscheint einmal auf der Seite des Vereins, mit dem Hinweis „bereitgestellt von …“. Die Rechte liegen beim Verein: '
        . 'nur mit dessen Einverständnis hochladen, auf Wunsch entfernen.</p>';
    echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th>Verein</th><th>Logo</th><th>Datei</th><th></th></tr></thead><tbody>';
    if (!$logos) {
        echo '<tr><td colspan="4">Noch keine Logos.</td></tr>';
    }
    foreach ($logos as $club => $f) {
        $del = wp_nonce_url(add_query_arg(['action' => 'tdsr_logo_delete', 'club' => rawurlencode($club)], admin_url('admin-post.php')), 'tdsr_logo_delete');
        printf('<tr><td>%s</td><td style="background:repeating-conic-gradient(#ddd 0 25%%,#fff 0 50%%) 0 0/16px 16px">%s</td><td><code>%s</code></td>'
            . '<td><a class="tdsr-del" href="%s" onclick="return confirm(\'Logo von „%s“ entfernen?\')">entfernen</a></td></tr>',
            esc_html($club), is_file("$dir/$f") ? '<img src="' . esc_url("$url/" . rawurlencode($f)) . '" alt="" style="height:44px;width:auto">' : '<span class="tdsr-warn">Datei fehlt</span>',
            esc_html($f), esc_url($del), esc_js($club));
    }
    echo '</tbody></table>';
    echo '<h2>Logo hochladen</h2><form method="post" enctype="multipart/form-data" action="' . esc_url(admin_url('admin-post.php')) . '">';
    wp_nonce_field('tdsr_logo');
    echo '<input type="hidden" name="action" value="tdsr_logo"><table class="form-table"><tbody>'
        . '<tr><th><label for="tdsr-club">Verein</label></th><td><input id="tdsr-club" name="club" class="regular-text" list="tdsr-clubs" required>'
        . '<datalist id="tdsr-clubs">' . implode('', array_map(fn($c) => '<option value="' . esc_attr($c) . '">', tdsr_known_clubs())) . '</datalist>'
        . '<p class="description">Name genau wie in der Rangliste. Ein vorhandenes Logo wird ersetzt.</p></td></tr>'
        . '<tr><th><label for="tdsr-logo">Datei</label></th><td><input id="tdsr-logo" type="file" name="logo" accept=".png,.webp,.jpg,.jpeg" required>'
        . '<p class="description">PNG oder WebP mit durchsichtigem Hintergrund, höchstens 2 MB.</p></td></tr></tbody></table>';
    submit_button('Hochladen');
    echo '</form></div>';
}

add_action('admin_post_tdsr_logo', function () {
    tdsr_check('tdsr_logo');
    $club = sanitize_text_field(wp_unslash($_POST['club'] ?? ''));
    $f = tdsr_uploaded('logo')[0] ?? null;
    if ($club === '' || !$f || $f['error'] !== UPLOAD_ERR_OK) {
        tdsr_redirect('tdsr-logos', [], [['error', 'Verein und Datei angeben.']]);
    }
    $type = wp_check_filetype_and_ext($f['tmp'], $f['name'], ['png' => 'image/png', 'webp' => 'image/webp', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg']);
    if (!$type['ext'] || filesize($f['tmp']) > 2 * MB_IN_BYTES || !@getimagesize($f['tmp'])) {
        tdsr_redirect('tdsr-logos', [], [['error', 'Nur PNG, WebP oder JPG bis 2 MB.']]);
    }
    // file name without spaces and umlauts
    $base = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(remove_accents(strtr($club, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'ae', 'Ö' => 'oe', 'Ü' => 'ue', 'ß' => 'ss'])))), '-') ?: 'logo';
    $name = $base . '.' . $type['ext'];
    [$dir] = tdsr_logo_dir();
    wp_mkdir_p($dir);
    $cfg = tdsr_config();
    $old = $cfg['logos']['logos'][$club] ?? '';
    if ($old !== '' && $old !== $name && is_file("$dir/$old")) {
        unlink("$dir/$old");
    }
    if (!move_uploaded_file($f['tmp'], "$dir/$name")) {
        tdsr_redirect('tdsr-logos', [], [['error', 'Datei konnte nicht gespeichert werden.']]);
    }
    $cfg['logos']['logos'][$club] = $name;
    update_option('tdsr_config', $cfg, false);
    $msgs = [['success', "Logo für „{$club}“ gespeichert ($name)."]];
    if (!in_array($club, tdsr_known_clubs(), true)) {
        $msgs[] = ['warning', "„{$club}“ kommt in den Ranglisten nicht vor; das Logo erscheint erst, wenn der Name genau passt."];
    }
    if ($w = tdsr_logo_background("$dir/$name")) {
        $msgs[] = ['warning', $w];
    }
    $msgs[] = tdsr_after_change();
    tdsr_redirect('tdsr-logos', [], $msgs);
});

add_action('admin_post_tdsr_logo_delete', function () {
    tdsr_check('tdsr_logo_delete');
    $club = rawurldecode(wp_unslash($_GET['club'] ?? ''));
    $cfg = tdsr_config();
    $f = $cfg['logos']['logos'][$club] ?? null;
    if ($f === null) {
        tdsr_redirect('tdsr-logos', [], [['error', 'Logo nicht gefunden.']]);
    }
    [$dir] = tdsr_logo_dir();
    if (is_file("$dir/$f") && !in_array($f, array_diff_key($cfg['logos']['logos'], [$club => 1]), true)) {
        unlink("$dir/$f");
    }
    unset($cfg['logos']['logos'][$club]);
    update_option('tdsr_config', $cfg, false);
    tdsr_redirect('tdsr-logos', [], [['success', "Logo von „{$club}“ entfernt."], tdsr_after_change()]);
});

// ------------------------------------------------------------------ report

const TDSR_REPORT_NOTES = [
    'Gegenprobe Blatt „Ranking“' => 'Verglichen werden die Rohwerte der Poolrunde (nur sie deckt das Blatt ab). Abweichungen bei Unbeschadet kommen vor, wenn die alte App Gänge gegen später entfernte Personen mitzählt. Gewertet wird das Blatt „Bouts“ (T9).',
    'Unvollständige Gefechte' => 'Weniger Gänge als in dieser Runde üblich. Gewertet wie gespeichert.',
    'Karten (nur Anzeige, T8)' => 'gelb|rot|schwarz, je Event einmal gezählt.',
    'Mögliche Schreibvarianten (Personen)' => 'Wenn dieselbe Person: unter „Personen & Vereine“ als Namensvariante eintragen.',
    'Mögliche Schreibvarianten (Vereine)' => 'Wenn derselbe Verein: unter „Personen & Vereine“ als Vereins-Schreibweise eintragen.',
];

function tdsr_page_report(): void {
    $rep = get_option('tdsr_report', []);
    $built = get_option('tdsr_built');
    echo '<div class="wrap tdsr"><h1>Prüfbericht</h1>';
    if ($built) {
        printf('<p>Stand %s: %d Events, %d Kategorien, %d Gänge.</p>', esc_html(date_i18n('d.m.Y H:i', strtotime($built['time']))),
            $built['events'], $built['categories'], $built['bouts']);
    }
    echo '<p>Auffälligkeiten in den Daten. Alte Ergebnisse werden nicht korrigiert, sondern gewertet wie gespeichert (T9).</p>';
    $order = ['Fehlende Daten', 'Datum', 'Gegenprobe Blatt „Ranking“', 'Ungültige Punkte', '0:0-Gänge (wie gespeichert; bis 29.11.2026 für beide unbeschadet)',
        'Unvollständige Gefechte', 'Unvollständige Pools', 'Karten (nur Anzeige, T8)', 'Zusammengeführt über HEMA-Ratings-ID',
        'Mögliche Schreibvarianten (Personen)', 'Mögliche Schreibvarianten (Vereine)', 'Vereine automatisch angeglichen'];
    foreach (array_unique(array_merge($order, array_keys($rep))) as $sec) {
        $items = array_values(array_unique($rep[$sec] ?? []));
        printf('<details%s style="margin:.6em 0"><summary><strong>%s</strong> (%d)</summary>', $sec === 'Fehlende Daten' && $items ? ' open' : '', esc_html($sec), count($items));
        if (isset(TDSR_REPORT_NOTES[$sec])) {
            echo '<p class="description">' . esc_html(TDSR_REPORT_NOTES[$sec]) . '</p>';
        }
        echo $items ? '<ul style="list-style:disc;margin-left:2em">' . implode('', array_map(fn($x) => '<li>' . esc_html($x) . '</li>', $items)) . '</ul>' : '<p>keine</p>';
        echo '</details>';
    }
    echo '</div>';
}
