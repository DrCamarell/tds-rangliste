<?php
/*
 * Display. A page (or post) whose content contains [tds_rangliste] is delivered as the ranking page itself, without
 * the theme: page/page.html is a complete document with its own styles (CamarellArts), hash routes (#fechter/...)
 * and ?lang=en, so embedding it in a theme would mix styles. The data is page data computed by build.php.
 */

defined('ABSPATH') || exit;

add_shortcode('tds_rangliste', function () {
    // Only reached where the page is not taken over (e.g. in an excerpt or a widget): link to the page instead.
    $id = get_the_ID();
    return $id ? '<p><a href="' . esc_url(get_permalink($id)) . '">TdS-Rangliste öffnen</a></p>' : '';
});

add_action('template_redirect', function () {
    if (!is_singular()) {
        return;
    }
    $post = get_queried_object();
    if (!$post instanceof WP_Post || !has_shortcode($post->post_content, 'tds_rangliste') || post_password_required($post)) {
        return;
    }
    status_header(200);
    header('Content-Type: text/html; charset=utf-8');
    echo tdsr_page_html();
    exit;
});

function tdsr_page_html(): string {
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
    ]);
}
