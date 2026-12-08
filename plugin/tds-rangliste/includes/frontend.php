<?php
/*
 * Display of [tds_rangliste]. Two modes, chosen in the backend (TdS-Rangliste → Einstellungen, option tdsr_display):
 *  - "vollbild": the page containing the shortcode is delivered as the ranking page itself, without the theme
 *    (page/page.html is a complete document with its own styles, hash routes and ?lang=en).
 *  - "theme": the shortcode outputs an iframe inside the theme. The framed page (?tdsr_view=1) reports its height and
 *    its route (#…) to the parent page, which resizes the frame and mirrors the route in its own address, so links
 *    to profiles etc. still work. Same origin only.
 */

defined('ABSPATH') || exit;

const TDSR_MODES = [
    'vollbild' => 'Vollbild: die ganze Rangliste-Seite ohne Theme (wie bisher)',
    'theme'    => 'Im Theme: die ganze Rangliste in einem Rahmen zwischen Menü und Fußzeile',
    'kompakt'  => 'Kompakt: nur die Ranglisten als einfache Tabellen im Theme, mit Link zur ausführlichen Ansicht',
];

function tdsr_display_mode(): string {
    $m = get_option('tdsr_display', 'vollbild');
    return isset(TDSR_MODES[$m]) ? $m : 'vollbild';
}

/** Mode of the current page: shortcode attribute anzeige="…" overrides the backend setting. */
function tdsr_page_mode(?WP_Post $post): string {
    if ($post && preg_match('/\[tds_rangliste\b[^\]]*\banzeige=["\']?(\w+)/', $post->post_content, $m) && isset(TDSR_MODES[$m[1]])) {
        return $m[1];
    }
    return tdsr_display_mode();
}

add_shortcode('tds_rangliste', function ($atts) {
    $atts = shortcode_atts(['anzeige' => '', 'jahr' => '', 'rangliste' => '', 'top' => '0', 'jahrwahl' => 'ja'], (array) $atts, 'tds_rangliste');
    $mode = isset(TDSR_MODES[$atts['anzeige']]) ? $atts['anzeige'] : tdsr_display_mode();
    if ($mode === 'kompakt') {
        return tdsr_compact_html($atts['jahr'], $atts['rangliste'], max(0, (int) $atts['top']), $atts['jahrwahl'] !== 'nein');
    }
    if ($mode !== 'theme') {
        // Only reached where the page is not taken over (excerpt, widget): link to the page instead.
        $id = get_the_ID();
        return $id ? '<p><a href="' . esc_url(get_permalink($id)) . '">TdS-Rangliste öffnen</a></p>' : '';
    }
    $src = add_query_arg('tdsr_view', '1', home_url('/'));
    return '<iframe id="tdsr-frame" data-src="' . esc_url($src) . '" title="TdS-Rangliste" '
        . 'style="display:block;width:100%;min-height:600px;border:0;overflow:hidden" scrolling="no"></iframe>'
        . '<script>(function(){var f=document.getElementById("tdsr-frame");if(!f)return;'
        . 'var q=new URLSearchParams(location.search),src=f.dataset.src;'
        . 'if(q.get("lang"))src+="&lang="+encodeURIComponent(q.get("lang"));f.src=src+location.hash;'
        . 'addEventListener("message",function(e){if(e.origin!==location.origin||e.source!==f.contentWindow)return;var d=e.data||{};'
        . 'if(d.tdsr==="height"){f.style.height=d.h+"px";}'
        . 'if(d.tdsr==="hash"&&d.hash!==location.hash){history.replaceState(null,"",location.pathname+location.search+d.hash);'
        . 'if(d.user){var r=f.getBoundingClientRect();if(r.top<0)scrollBy(0,r.top);}}'
        . '});'
        . 'addEventListener("hashchange",function(){f.contentWindow.postMessage({tdsr:"go",hash:location.hash},location.origin);});'
        . '})();</script>';
});

add_action('template_redirect', function () {
    if (isset($_GET['tdsr_view'])) {
        tdsr_send_page(true);
    }
    if (!is_singular()) {
        return;
    }
    $post = get_queried_object();
    if ($post instanceof WP_Post && has_shortcode($post->post_content, 'tds_rangliste') && !post_password_required($post)
            && tdsr_page_mode($post) === 'vollbild') {
        tdsr_send_page(false);
    }
});

function tdsr_send_page(bool $framed): void {
    status_header(200);
    header('Content-Type: text/html; charset=utf-8');
    if ($framed) {
        header('X-Frame-Options: SAMEORIGIN');
        header("Content-Security-Policy: frame-ancestors 'self'");
    }
    echo tdsr_page_html($framed);
    exit;
}

/** Script for the framed page: report height and route to the parent, follow its back/forward navigation. */
const TDSR_FRAME_JS = <<<'JS'
<script>(function(){if(window.parent===window)return;var p=window.parent,o=location.origin,user=false;
function post(m){p.postMessage(m,o);}
function h(){post({tdsr:"height",h:Math.ceil(document.documentElement.getBoundingClientRect().height)});}
function route(){post({tdsr:"hash",hash:location.hash,user:user});user=false;}
["pushState","replaceState"].forEach(function(n){var f=history[n];history[n]=function(){var r=f.apply(this,arguments);route();return r;};});
addEventListener("hashchange",route);
addEventListener("click",function(){user=true;},true);
addEventListener("message",function(e){if(e.origin!==o)return;var d=e.data||{};if(d.tdsr==="go"&&d.hash!==location.hash)location.hash=d.hash;});
addEventListener("DOMContentLoaded",function(){new ResizeObserver(h).observe(document.body);h();route();});})();</script>
<style>html,body{overflow:hidden}</style>
JS;

function tdsr_page_html(bool $framed = false): string {
    $file = wp_upload_dir()['basedir'] . '/tds-rangliste/data.json';
    if (!is_file($file)) {
        tdsr_rebuild();
    }
    $data = (string) file_get_contents($file);
    $base = TDSR_URL . 'page/';
    $html = (string) file_get_contents(TDSR_DIR . '/page/page.html');
    return strtr($html, [
        '/*I18N*/' => (string) file_get_contents(TDSR_DIR . '/page/i18n_en.js'),
        '/*DATA*/null' => str_replace('</', '<\/', $data),
        'href="assets/' => 'href="' . $base . 'assets/',
        'src="assets/' => 'src="' . $base . 'assets/',
        'href="shared/' => 'href="' . $base . 'shared/',
        '</head>' => ($framed ? TDSR_FRAME_JS : '') . '</head>',
    ]);
}

// ------------------------------------------------------------------ compact view

function tdsr_page_data(): array {
    $file = wp_upload_dir()['basedir'] . '/tds-rangliste/data.json';
    if (!is_file($file)) {
        tdsr_rebuild();
    }
    return json_decode((string) file_get_contents($file), true) ?: [];
}

/**
 * The four rankings of one year as plain tables in the theme. Year from ?tdsr_jahr= or the attribute jahr, else the
 * current season; rangliste="rapier_open" etc. shows only that ranking. English on ?lang=en or on an English
 * Polylang page. top="5": short form, only places 1-5 with rank, name, club and score, tables side by side.
 * jahrwahl="nein": no year links and ?tdsr_jahr= is ignored, so several years can sit on one page.
 */
function tdsr_compact_html(string $year = '', string $only = '', int $top = 0, bool $choose = true): string {
    $d = tdsr_page_data();
    $en = ($_GET['lang'] ?? '') === 'en' || (function_exists('pll_current_language') && pll_current_language() === 'en');
    $t = fn($de, $e) => esc_html($en ? $e : $de);
    $years = array_values(array_filter(array_map('strval', array_keys($d['jahre'] ?? [])), fn($y) => $y !== 'ewig'));   // JSON keys "2025" become ints
    rsort($years);
    if (!$years) {
        return '<p>' . $t('Noch keine Ergebnisse.', 'No results yet.') . '</p>';
    }
    $req = $choose ? sanitize_text_field(wp_unslash($_GET['tdsr_jahr'] ?? '')) : '';
    $year = in_array($req, $years, true) ? $req : (in_array($year, $years, true) ? $year : $years[0]);
    $labels_en = ['seitschwert_open' => 'Sidesword Open', 'seitschwert_damen' => 'Sidesword Women+',
        'rapier_open' => 'Rapier Open', 'rapier_damen' => 'Rapier Women+'];
    $out = '<div class="tdsr-kompakt"><style>'
        . '.tdsr-kompakt .tdsr-years a{margin-right:.6em}.tdsr-kompakt .tdsr-years a.on{font-weight:700;text-decoration:none;border-bottom:3px solid #faaf40}'
        . '.tdsr-kompakt .tdsr-wrap{overflow-x:auto;margin:0 0 1.5em}.tdsr-kompakt table{width:100%;border-collapse:collapse;font-size:.95em}'
        . '.tdsr-kompakt th,.tdsr-kompakt td{padding:.3em .5em;border-bottom:1px solid rgba(128,128,128,.3);text-align:left;white-space:nowrap}'
        . '.tdsr-kompakt th{border-bottom:2px solid #faaf40}.tdsr-kompakt .n{text-align:right}.tdsr-kompakt td.v{white-space:normal}'
        . '.tdsr-kompakt .tdsr-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:0 1.5em}'
        . '@media(max-width:700px){.tdsr-kompakt .tdsr-grid{grid-template-columns:1fr}}'
        . '.tdsr-kompakt .tdsr-grid h3{font-size:1.1em;margin:.5em 0 .3em}'
        . '.tdsr-kompakt .tdsr-grid td,.tdsr-kompakt .tdsr-grid th{white-space:normal}.tdsr-kompakt .tdsr-grid .n{white-space:nowrap;width:1%}'
        . '.tdsr-kompakt .tdsr-grid td.s{font-weight:700}'
        . '</style>';
    if ($choose) {
        $out .= '<p class="tdsr-years">' . $t('Jahr:', 'Year:') . ' ';
        foreach ($years as $y) {
            $out .= '<a class="' . ($y === $year ? 'on' : '') . '" href="' . esc_url(add_query_arg('tdsr_jahr', $y)) . '">' . esc_html($y) . '</a>';
        }
        $out .= '</p>';
    }
    if ($top) {
        $out .= '<div class="tdsr-grid">';
    }
    // medals before places 1-3 (shared places get the same medal)
    $rank = fn($p) => ([1 => '🥇 ', 2 => '🥈 ', 3 => '🥉 '][$p] ?? '') . $p;
    foreach (TDSR_LABELS as $key => $label) {
        if (($only !== '' && $only !== $key) || empty($d['jahre'][$year][$key])) {
            continue;
        }
        $rows = array_filter($d['jahre'][$year][$key], fn($r) => $r['platz'] !== null && (!$top || $r['platz'] <= $top));
        if ($top) {
            $out .= '<div><h3>' . esc_html(($en ? $labels_en[$key] : $label) . ' ' . $year) . '</h3><div class="tdsr-wrap"><table><thead><tr>'
                . '<th class="n">' . $t('Platz', 'Rank') . '</th><th>Name</th><th>' . $t('Verein', 'Club') . '</th><th class="n">Score</th></tr></thead><tbody>';
            foreach ($rows as $r) {
                $out .= sprintf('<tr><td class="n">%s</td><td>%s</td><td class="v">%s</td><td class="n s">%s</td></tr>', $rank($r['platz']),
                    esc_html($r['name']), esc_html($r['verein']), esc_html($en ? str_replace(',', '.', (string) $r['score']) : (string) $r['score']));
            }
            $out .= '</tbody></table></div></div>';
            continue;
        }
        $out .= '<h3>' . esc_html(($en ? $labels_en[$key] : $label) . ' ' . $year) . '</h3><div class="tdsr-wrap"><table><thead><tr>'
            . '<th class="n">' . $t('Platz', 'Rank') . '</th><th>Name</th><th>' . $t('Verein', 'Club') . '</th>'
            . '<th class="n" title="' . $t('Summe Unbeschadet % der besten 3 Turniere', 'Sum of unharmed % of the best 3 tournaments') . '">Score</th>'
            . '<th class="n">' . $t('Σ Punkte %', 'Σ Points %') . '</th><th class="n">' . $t('Σ 3-Punkte %', 'Σ 3-point %') . '</th>'
            . '<th class="n">' . $t('Turniere', 'Tournaments') . '</th><th class="n">' . $t('Gefechte', 'Fights') . '</th></tr></thead><tbody>';
        foreach ($rows as $r) {
            $num = fn($v) => $en ? str_replace(',', '.', (string) $v) : (string) $v;
            $out .= sprintf('<tr><td class="n">%s</td><td>%s</td><td class="v">%s</td><td class="n">%s</td><td class="n">%s</td><td class="n">%s</td><td class="n">%d</td><td class="n">%d</td></tr>',
                $rank($r['platz']), esc_html($r['name']), esc_html($r['verein']), esc_html($num($r['score'])), esc_html($num($r['sp'])),
                esc_html($num($r['sh'])), $r['gew'], $r['gefechte']);
        }
        $out .= '</tbody></table></div>';
    }
    $full = add_query_arg(array_filter(['tdsr_view' => '1', 'lang' => $en ? 'en' : null]), home_url('/')) . '#' . rawurlencode($year);
    if ($top) {
        return $out . '</div><p><a href="' . esc_url($full) . '">' . $t('Vollständige Rangliste ', 'Full ranking ') . esc_html($year) . ' →</a></p></div>';
    }
    $out .= '<p>' . $t('Score = Summe der Unbeschadet-Quoten der besten 3 Turniere mit mindestens 4 Gefechten. ', 'Score = sum of the unharmed rates of the best 3 tournaments with at least 4 fights. ')
        . '<a href="' . esc_url($full) . '">' . $t('Ausführliche Ansicht mit Profilen, Events und ewiger Liste →', 'Full view with profiles, events and all-time list →') . '</a></p>';
    $out .= '<p><small>' . $t('Stand: ', 'As of: ') . esc_html($d['stand'] ?? '') . '</small></p></div>';
    return $out;
}
