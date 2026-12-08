<?php
/*
 * Uploaded export files are kept in wp-content/uploads/tds-rangliste/raw-<random>/ so the ranking can be recomputed
 * at any time. The folder is not meant to be public: random name (also against servers that ignore .htaccess),
 * .htaccess "deny all" and an empty index.php. File names in the database are relative to this folder.
 */

defined('ABSPATH') || exit;

function tdsr_raw_dir(): string {
    $token = get_option('tdsr_raw_token');
    if (!$token) {
        $token = wp_generate_password(24, false);
        update_option('tdsr_raw_token', $token, false);
    }
    $base = wp_upload_dir()['basedir'] . '/tds-rangliste';
    $dir = $base . '/raw-' . $token;
    if (!is_dir($dir)) {
        wp_mkdir_p($dir);
    }
    if (!file_exists("$dir/.htaccess")) {
        file_put_contents("$dir/.htaccess", "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
    }
    foreach ([$base, $dir] as $d) {   // $base also holds the public logos/ folder
        if (!file_exists("$d/index.php")) {
            file_put_contents("$d/index.php", "<?php // Silence is golden.\n");
        }
    }
    return $dir;
}

function tdsr_raw_path(string $rel): string {
    return tdsr_raw_dir() . '/' . $rel;
}

/** Store a file under raw/<event-id>/<name>; returns the relative path. */
function tdsr_store_raw(string $src, int $event_id, string $name, bool $move = false): string {
    $rel = 'e' . $event_id . '/' . sanitize_file_name($name);
    $dst = tdsr_raw_path($rel);
    wp_mkdir_p(dirname($dst));
    $ok = $move ? move_uploaded_file($src, $dst) || rename($src, $dst) : copy($src, $dst);
    if (!$ok) {
        throw new RuntimeException('Datei konnte nicht gespeichert werden');
    }
    return $rel;
}

function tdsr_delete_raw(string $rel): void {
    if ($rel !== '' && !str_contains($rel, '..')) {
        $p = tdsr_raw_path($rel);
        if (is_file($p)) {
            unlink($p);
        }
    }
}
