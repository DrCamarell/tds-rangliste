<?php
/**
 * Plugin Name: TdS-Rangliste
 * Description: Jahresranglisten der Torneo-di-Spada-Liga: Ergebnisse aus der Turniersoftware importieren, Wertung rechnen, Rangliste per Shortcode anzeigen.
 * Version: 0.1.3
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * Author: Schildwache Potsdam e.V.
 * Text Domain: tds-rangliste
 * License: GPL-3.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 * Update URI: https://github.com/DrCamarell/tds-rangliste
 */

defined('ABSPATH') || exit;

const TDSR_VERSION = '0.1.3';
const TDSR_CAP = 'tdsr_manage';
define('TDSR_DIR', __DIR__);
define('TDSR_URL', plugin_dir_url(__FILE__));

require_once TDSR_DIR . '/includes/db.php';
require_once TDSR_DIR . '/includes/xlsx.php';
require_once TDSR_DIR . '/includes/storage.php';
require_once TDSR_DIR . '/includes/import.php';
require_once TDSR_DIR . '/includes/build.php';
require_once TDSR_DIR . '/includes/frontend.php';
require_once TDSR_DIR . '/includes/updater.php';
if (is_admin()) {
    require_once TDSR_DIR . '/includes/admin.php';
    require_once TDSR_DIR . '/includes/admin_config.php';
    require_once TDSR_DIR . '/includes/ddhf.php';
}

register_activation_hook(__FILE__, function () {
    tdsr_install_schema();
    tdsr_raw_dir();   // creates the protected data folder
    $role = get_role('administrator');
    if ($role) {
        $role->add_cap(TDSR_CAP);
    }
});

add_action('plugins_loaded', function () {
    if (get_option('tdsr_db_version') !== TDSR_VERSION) {
        tdsr_install_schema();
    }
});
