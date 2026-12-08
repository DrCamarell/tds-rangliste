<?php
/*
 * Updates from GitHub releases (https://github.com/DrCamarell/tds-rangliste/releases).
 * The plugin header has "Update URI: https://github.com/DrCamarell/tds-rangliste", so WordPress does not ask wordpress.org
 * but the filter update_plugins_github.com below. A release needs a tag like v0.1.3 and the asset tds-rangliste-0.1.3.zip
 * (from tools/build_zip.py). Only the public GitHub API is called (no token, nothing personal is sent).
 */

defined('ABSPATH') || exit;

const TDSR_GITHUB_REPO = 'DrCamarell/tds-rangliste';

/** Latest release as ['version', 'package', 'url', 'notes', 'date'] or null. Cached 6 h (failures 1 h). */
function tdsr_update_release(bool $force = false): ?array {
    $pre = apply_filters('tdsr_update_pre_release', null);   // tests
    if ($pre !== null) {
        return $pre ?: null;
    }
    // "Erneut prüfen" (update-core.php?force-check=1) always asks GitHub
    $force = $force || (is_admin() && !empty($_GET['force-check']) && current_user_can('update_plugins'));
    $cached = $force ? false : get_site_transient('tdsr_update_release');
    if ($cached !== false) {
        return $cached ?: null;
    }
    $errors = [];
    $rel = tdsr_update_from_api($errors) ?? tdsr_update_from_web($errors);
    update_option('tdsr_update_status', ['time' => time(), 'version' => $rel['version'] ?? '',
        'source' => $rel['source'] ?? '', 'errors' => $errors], false);
    set_site_transient('tdsr_update_release', $rel ?: [], $rel ? 6 * HOUR_IN_SECONDS : 15 * MINUTE_IN_SECONDS);
    return $rel;
}

function tdsr_update_http_error($res): string {
    return is_wp_error($res) ? $res->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code($res);
}

/** GitHub API (with release notes). Unauthenticated: 60 requests per hour per IP, shared hosts can hit that. */
function tdsr_update_from_api(array &$errors): ?array {
    $res = wp_remote_get('https://api.github.com/repos/' . TDSR_GITHUB_REPO . '/releases/latest', [
        'timeout' => 10,
        'headers' => ['Accept' => 'application/vnd.github+json', 'User-Agent' => 'tds-rangliste/' . TDSR_VERSION],
    ]);
    if (is_wp_error($res) || wp_remote_retrieve_response_code($res) !== 200) {
        $errors[] = 'API: ' . tdsr_update_http_error($res);
        return null;
    }
    $j = json_decode(wp_remote_retrieve_body($res), true);
    $ver = ltrim((string) ($j['tag_name'] ?? ''), 'vV');
    $pkg = '';
    foreach ((array) ($j['assets'] ?? []) as $a) {
        if (preg_match('/^tds-rangliste-[\w.\-]+\.zip$/', (string) ($a['name'] ?? ''))) {
            $pkg = (string) $a['browser_download_url'];
            break;
        }
    }
    if (!preg_match('/^\d+\.\d+(\.\d+)?$/', $ver) || !str_starts_with($pkg, 'https://github.com/' . TDSR_GITHUB_REPO . '/')) {
        $errors[] = 'API: unerwartete Antwort';
        return null;
    }
    return ['version' => $ver, 'package' => $pkg, 'url' => (string) ($j['html_url'] ?? ''),
            'notes' => (string) ($j['body'] ?? ''), 'date' => (string) ($j['published_at'] ?? ''), 'source' => 'API'];
}

/** Fallback without API limit: github.com/.../releases/latest redirects to .../releases/tag/vX.Y.Z. */
function tdsr_update_from_web(array &$errors): ?array {
    $base = 'https://github.com/' . TDSR_GITHUB_REPO . '/releases';
    $res = wp_remote_head($base . '/latest', ['timeout' => 10, 'redirection' => 0,
        'headers' => ['User-Agent' => 'tds-rangliste/' . TDSR_VERSION]]);
    $loc = is_wp_error($res) ? '' : (string) wp_remote_retrieve_header($res, 'location');
    if (!preg_match('~/releases/tag/v?(\d+\.\d+(?:\.\d+)?)$~', $loc, $m)) {
        $errors[] = 'Web: ' . tdsr_update_http_error($res) . ($loc !== '' ? ' → ' . $loc : '');
        return null;
    }
    $ver = $m[1];
    return ['version' => $ver, 'package' => "$base/download/v$ver/tds-rangliste-$ver.zip", 'url' => "$base/tag/v$ver",
            'notes' => '', 'date' => '', 'source' => 'Web'];
}

/** WordPress update check for plugins with Update URI on github.com. */
add_filter('update_plugins_github.com', function ($update, $plugin_data, $plugin_file) {
    if ($plugin_file !== plugin_basename(TDSR_DIR . '/tds-rangliste.php')) {
        return $update;
    }
    $rel = tdsr_update_release();
    if (!$rel) {
        return $update;
    }
    return [
        'slug'         => 'tds-rangliste',
        'version'      => $rel['version'],   // WordPress offers the update only if this is higher than the installed version
        'url'          => $rel['url'],
        'package'      => $rel['package'],
        'requires_php' => '8.1',
    ];
}, 10, 3);

/** "Details ansehen" in the plugin list: version and release notes. */
add_filter('plugins_api', function ($res, $action, $args) {
    if ($action !== 'plugin_information' || ($args->slug ?? '') !== 'tds-rangliste') {
        return $res;
    }
    $rel = tdsr_update_release();
    if (!$rel) {
        return $res;
    }
    return (object) [
        'name' => 'TdS-Rangliste', 'slug' => 'tds-rangliste', 'version' => $rel['version'],
        'author' => 'Schildwache Potsdam e.V.', 'homepage' => $rel['url'], 'download_link' => $rel['package'],
        'requires_php' => '8.1', 'last_updated' => $rel['date'],
        'sections' => ['changelog' => '<h4>' . esc_html($rel['version']) . '</h4>' . wpautop(esc_html($rel['notes'] !== '' ? $rel['notes'] : 'Keine Hinweise.'))],
    ];
}, 10, 3);

/** After an update of this plugin: forget the cached release. */
add_action('upgrader_process_complete', function ($upgrader, $opts) {
    if (($opts['type'] ?? '') === 'plugin') {
        delete_site_transient('tdsr_update_release');
    }
}, 10, 2);
