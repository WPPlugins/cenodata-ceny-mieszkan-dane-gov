<?php
/**
 * Plugin Name:       Cenodata Ceny mieszkań dla dane.gov.pl
 * Description:       Centralny panel inwestycji, lokali, pomieszczeń przynależnych, praw i świadczeń pieniężnych. Codziennie generuje plik z cenami w strukturze załącznika do rozporządzenia Ministra Cyfryzacji z 10.11.2026 (Dz.U. 2026 poz. 1489) i udostępnia go portalowi dane.gov.pl wraz z plikiem zasilającym XML.
 * Plugin URI:        https://asymetria.com.pl/dokumentacja-wtyczki-jawnosc-cen.html
 * Version:           1.4.3
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Asymetria
 * Author URI:        https://asymetria.com.pl/
 * License:           GPL-2.0-or-later
 * Text Domain:       cenodata-ceny-mieszkan-dane-gov
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'JAWNOSC_CEN_VERSION', '1.4.3' );
define( 'JAWNOSC_CEN_FILE', __FILE__ );
define( 'JAWNOSC_CEN_DIR', plugin_dir_path( __FILE__ ) );
define( 'JAWNOSC_CEN_URL', plugin_dir_url( __FILE__ ) );
define( 'JAWNOSC_CEN_SLUG', 'jawnosc-cen' );

/** Podkatalog w uploads, w którym leżą wygenerowane pliki. */
define( 'JAWNOSC_CEN_UPLOADS_SUBDIR', 'jawnosc-cen' );

/** Hook codziennej generacji. */
define( 'JAWNOSC_CEN_CRON_HOOK', 'jawnosc_cen_generacja_dzienna' );

/**
 * Adres autora, pokazywany przy danych diagnostycznych. Musi zgadzać się z nagłówkiem
 * `Author URI` wyżej — trzymany osobno, bo odczyt nagłówków w panelu wymaga doładowania
 * pliku administracyjnego WordPressa tylko po to, żeby wypisać jedną wartość.
 */
define( 'JAWNOSC_CEN_AUTOR_URL', 'https://asymetria.com.pl/' );

/**
 * Adres podstrony z dokumentacją techniczną. Osobno od adresu autora, bo to dwa różne
 * odnośniki: jeden prowadzi po instrukcję, drugi do kontaktu w sprawie płatnej pracy.
 * Musi zgadzać się z nagłówkiem `Plugin URI` wyżej — pilnuje tego test.
 */
define( 'JAWNOSC_CEN_DOKUMENTACJA_URL', 'https://asymetria.com.pl/dokumentacja-wtyczki-jawnosc-cen.html' );

require_once JAWNOSC_CEN_DIR . 'includes/class-pola.php';
require_once JAWNOSC_CEN_DIR . 'includes/class-log.php';
require_once JAWNOSC_CEN_DIR . 'includes/class-migracje.php';
require_once JAWNOSC_CEN_DIR . 'includes/class-uprawnienia.php';
require_once JAWNOSC_CEN_DIR . 'includes/class-pliki.php';
require_once JAWNOSC_CEN_DIR . 'includes/class-plugin.php';
require_once JAWNOSC_CEN_DIR . 'includes/class-typy-tresci.php';
require_once JAWNOSC_CEN_DIR . 'includes/class-pola-acf.php';
require_once JAWNOSC_CEN_DIR . 'includes/class-identyfikator.php';
require_once JAWNOSC_CEN_DIR . 'includes/class-pozycje.php';
require_once JAWNOSC_CEN_DIR . 'includes/class-metabox-pozycje.php';
require_once JAWNOSC_CEN_DIR . 'includes/class-historia-cen.php';
require_once JAWNOSC_CEN_DIR . 'includes/class-metabox-historia.php';
require_once JAWNOSC_CEN_DIR . 'includes/class-zrodlo-danych.php';
require_once JAWNOSC_CEN_DIR . 'includes/class-rekordy.php';
require_once JAWNOSC_CEN_DIR . 'includes/class-walidator.php';
require_once JAWNOSC_CEN_DIR . 'includes/class-xlsx-writer.php';
require_once JAWNOSC_CEN_DIR . 'includes/writery/interface-writer.php';
require_once JAWNOSC_CEN_DIR . 'includes/writery/class-writer-base.php';
require_once JAWNOSC_CEN_DIR . 'includes/writery/class-writer-xlsx.php';
require_once JAWNOSC_CEN_DIR . 'includes/writery/class-writer-csv.php';
require_once JAWNOSC_CEN_DIR . 'includes/writery/class-writer-xml.php';
require_once JAWNOSC_CEN_DIR . 'includes/writery/class-writer-json.php';
require_once JAWNOSC_CEN_DIR . 'includes/class-writery.php';
require_once JAWNOSC_CEN_DIR . 'includes/class-generator.php';
require_once JAWNOSC_CEN_DIR . 'includes/class-cron.php';
require_once JAWNOSC_CEN_DIR . 'includes/class-feed-xml.php';
require_once JAWNOSC_CEN_DIR . 'includes/class-public-endpoint.php';
require_once JAWNOSC_CEN_DIR . 'includes/class-frontend.php';
require_once JAWNOSC_CEN_DIR . 'includes/class-strona-ustawien.php';
require_once JAWNOSC_CEN_DIR . 'includes/class-czujka.php';
require_once JAWNOSC_CEN_DIR . 'includes/class-braki.php';
require_once JAWNOSC_CEN_DIR . 'includes/class-zapis-lokalu.php';
require_once JAWNOSC_CEN_DIR . 'includes/class-arkusz.php';
require_once JAWNOSC_CEN_DIR . 'includes/class-import.php';
require_once JAWNOSC_CEN_DIR . 'includes/class-strona-importu.php';
require_once JAWNOSC_CEN_DIR . 'includes/class-zgloszenie.php';
require_once JAWNOSC_CEN_DIR . 'includes/class-diagnostyka.php';
require_once JAWNOSC_CEN_DIR . 'includes/class-admin-page.php';

register_activation_hook( __FILE__, [ 'Jawnosc_Cen_Plugin', 'activate' ] );
register_deactivation_hook( __FILE__, [ 'Jawnosc_Cen_Plugin', 'deactivate' ] );

add_action( 'plugins_loaded', [ 'Jawnosc_Cen_Plugin', 'init' ] );
