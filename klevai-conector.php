<?php
/**
 * Plugin Name: klevAI Conector
 * Description: Connects your WordPress site with klevAI so it can manage SEO, structured data and Google tools for you, with a full change log you can undo.
 * Version: 1.3.0
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: klevAI
 * Author URI: https://landing.klevai.es/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: klevai-conector
 */

if (!defined('ABSPATH')) {
    exit;
}

define('KLEVAI_VERSION', '1.3.0');
define('KLEVAI_ARCHIVO', __FILE__);
define('KLEVAI_APP_ID', '6f1f6c5e-6b2a-4c43-9b5b-2c6a1e7d4f10');

$klevai_ficheros = glob(__DIR__ . '/includes/*.php');
if ($klevai_ficheros) {
    sort($klevai_ficheros);
    foreach ($klevai_ficheros as $klevai_fichero) {
        require_once $klevai_fichero;
    }
}
unset($klevai_ficheros, $klevai_fichero);
