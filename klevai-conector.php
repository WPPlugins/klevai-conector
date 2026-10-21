<?php
/**
 * Plugin Name: klevAI Conector
 * Description: Connects your WordPress site with klevAI so it can manage SEO, structured data and Google tools for you, with a full change log you can undo.
 * Version: 1.7.0
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: klevAI
 * Author URI: https://landing.klevai.es/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: klevai-conector
 * Domain Path: /languages
 */

if (!defined('ABSPATH')) {
    exit;
}

define('KLEVAI_VERSION', '1.7.0');
define('KLEVAI_ARCHIVO', __FILE__);
define('KLEVAI_APP_ID', '6f1f6c5e-6b2a-4c43-9b5b-2c6a1e7d4f10');

/**
 * Traducción al español incluida en el plugin, para que el cliente lo vea en español aunque
 * wordpress.org aún no tenga la traducción aprobada. Si WordPress ya tiene una traducción
 * oficial descargada, manda la oficial.
 */
add_action('init', 'klevai_cargar_traduccion', 1);
function klevai_cargar_traduccion() {
    $idioma = function_exists('determine_locale') ? determine_locale() : get_locale();
    if (0 !== strpos((string) $idioma, 'es')) {
        return;
    }
    if (file_exists(WP_LANG_DIR . '/plugins/klevai-conector-' . $idioma . '.mo') || file_exists(WP_LANG_DIR . '/plugins/klevai-conector-' . $idioma . '.l10n.php')) {
        return;
    }
    load_textdomain('klevai-conector', __DIR__ . '/languages/klevai-conector-es_ES.mo', $idioma);
}

$klevai_ficheros = glob(__DIR__ . '/includes/*.php');
if ($klevai_ficheros) {
    sort($klevai_ficheros);
    foreach ($klevai_ficheros as $klevai_fichero) {
        require_once $klevai_fichero;
    }
}
unset($klevai_ficheros, $klevai_fichero);
