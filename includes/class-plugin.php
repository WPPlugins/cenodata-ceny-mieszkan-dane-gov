<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Spinacz wtyczki: inicjalizacja składników, aktywacja, ścieżki.
 */
class Jawnosc_Cen_Plugin {

	public static function init() {
		// Uprawnienia nie zależą od ACF i rejestrują się przed jego sprawdzeniem. Inaczej
		// instalacja bez ACF zostałaby bez roli, a administrator bez zdolności wtyczki —
		// czyli po doinstalowaniu ACF nikt nie wszedłby do panelu do pierwszego wejścia
		// w ekran, który uprawnienia dokłada.
		Jawnosc_Cen_Uprawnienia::init();

		// Przejścia danych też nie zależą od ACF: wpisy i tak są w bazie,
		// a przeniesienie logu dotyczy katalogu z plikami.
		Jawnosc_Cen_Migracje::init();

		// Panel i dane stoją na darmowym ACF. Bez niego pokazujemy ostrzeżenie i nic nie rejestrujemy.
		if ( ! class_exists( 'ACF' ) ) {
			add_action( 'admin_notices', [ __CLASS__, 'notice_brak_acf' ] );
			// Adresy wtyczki mają wtedy odmawiać kodem 503, a nie przekierowywać
			// portalu na przypadkową podstronę. Szczegóły w Public_Endpoint::init_bez_acf().
			Jawnosc_Cen_Public_Endpoint::init_bez_acf();
			return;
		}

		Jawnosc_Cen_Typy_Tresci::init();
		Jawnosc_Cen_Pola_ACF::init();
		Jawnosc_Cen_Identyfikator::init();
		Jawnosc_Cen_Metabox_Pozycje::init();
		Jawnosc_Cen_Historia_Cen::init();
		Jawnosc_Cen_Metabox_Historia::init();
		Jawnosc_Cen_Cron::init();
		Jawnosc_Cen_Public_Endpoint::init();
		Jawnosc_Cen_Frontend::init();
		Jawnosc_Cen_Strona_Ustawien::init();
		Jawnosc_Cen_Admin_Page::init();
		Jawnosc_Cen_Strona_Importu::init();
		Jawnosc_Cen_Czujka::init();
		Jawnosc_Cen_Braki::init();
	}

	public static function notice_brak_acf() {
		echo '<div class="notice notice-error"><p><strong>Jawność cen mieszkań:</strong> '
			. 'wtyczka wymaga aktywnej wtyczki Advanced Custom Fields (wystarczy darmowa wersja z repozytorium WordPressa). '
			. 'Po jej aktywacji panel i generator ruszą same.</p></div>';
	}

	public static function activate() {
		// To musi iść pierwsze. Na czystej instalacji zapisuje numer wersji danych, więc
		// pierwsze żądanie na `init` nie ma nic do roboty: nie ogląda opcji o nazwach,
		// które mogą być cudze, i nie przechodzi po wpisach. Kolejność jest tu istotna,
		// bo każdy krok poniżej potrafi zapisać coś do logu albo do bazy, a to zaciera
		// obraz „instalacja jest nowa".
		Jawnosc_Cen_Migracje::przy_aktywacji();

		// Potem uprawnienia: bez nich osoba, która właśnie włączyła wtyczkę, nie zobaczyłaby
		// ani menu, ani ekranów, bo typy treści mają teraz własną mapę uprawnień.
		Jawnosc_Cen_Uprawnienia::nadaj();

		$katalog = self::uploads_dir();
		if ( ! file_exists( $katalog ) ) {
			wp_mkdir_p( $katalog );
		}
		self::zadbaj_o_htaccess();
		if ( ! wp_next_scheduled( JAWNOSC_CEN_CRON_HOOK ) ) {
			wp_schedule_event( time() + 300, 'daily', JAWNOSC_CEN_CRON_HOOK );
		}
		Jawnosc_Cen_Typy_Tresci::register();
		Jawnosc_Cen_Public_Endpoint::register_rewrite_rules();
		flush_rewrite_rules();
		Jawnosc_Cen_Log::zapisz( 'Wtyczka aktywowana (wersja ' . JAWNOSC_CEN_VERSION . ').' );
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( JAWNOSC_CEN_CRON_HOOK );
		flush_rewrite_rules();
	}

	/**
	 * Treść pliku .htaccess dla katalogu z plikami.
	 *
	 * Katalog ma być czytelny dla harvestera portalu, ale bez listowania zawartości,
	 * a pliki tymczasowe z trwającego zapisu nie mają prawa wyjść na zewnątrz.
	 *
	 * @return string
	 */
	protected static function tresc_htaccess() {
		return "Options -Indexes\n"
			. "<FilesMatch \"\\.(xlsx|csv|xml|json)$\">\n"
			. "Require all granted\n"
			. "</FilesMatch>\n"
			// Plik tymczasowy z trwającego zapisu i log nie mają prawa wyjść na zewnątrz.
			// Log wymieniałby adres e-mail do powiadomień i nazwy lokali z błędami.
			. "<FilesMatch \"\\.(tmp|txt|log)$\">\n"
			. "Require all denied\n"
			. "</FilesMatch>\n";
	}

	/**
	 * Zakłada .htaccess, a istniejący uzupełnia, gdy pochodzi ze starszej wersji wtyczki.
	 *
	 * Hak aktywacji nie odpala się przy aktualizacji plików, więc bez tego instalacje
	 * założone wcześniej zostałyby bez blokady plików tymczasowych.
	 */
	public static function zadbaj_o_htaccess() {
		$sciezka = trailingslashit( self::uploads_dir() ) . '.htaccess';

		if ( ! file_exists( $sciezka ) ) {
			@file_put_contents( $sciezka, self::tresc_htaccess() );
			return;
		}

		$obecna = (string) @file_get_contents( $sciezka );
		if ( strpos( $obecna, 'tmp|txt|log' ) !== false ) {
			return; // już aktualny
		}
		// Nadpisujemy tylko plik, który sami założyliśmy — cudzych reguł nie ruszamy.
		if ( strpos( $obecna, 'Options -Indexes' ) === false ) {
			return;
		}
		if ( @file_put_contents( $sciezka, self::tresc_htaccess() ) !== false ) {
			Jawnosc_Cen_Log::zapisz( 'Uzupełniono .htaccess o blokadę plików tymczasowych.' );
		}
	}

	/** Absolutna ścieżka katalogu z plikami. */
	public static function uploads_dir() {
		$upload = wp_upload_dir();
		return trailingslashit( $upload['basedir'] ) . JAWNOSC_CEN_UPLOADS_SUBDIR;
	}

	/** Publiczny URL katalogu z plikami. */
	public static function uploads_url() {
		$upload = wp_upload_dir();
		return trailingslashit( $upload['baseurl'] ) . JAWNOSC_CEN_UPLOADS_SUBDIR;
	}

	/**
	 * Wartość z zakładki ustawień (ACF Options), z wartością domyślną.
	 *
	 * @param string $nazwa
	 * @param mixed  $domyslna
	 * @return mixed
	 */
	/**
	 * Gdzie ACF trzyma ustawienia wtyczki.
	 *
	 * Domyślne 'option' znaczy u ACF nazwy w `wp_options` w rodzaju `options_firma_nazwa`
	 * czy `options_format_pliku` — nazwy bez żadnego przedrostka, w przestrzeni wspólnej dla
	 * całej witryny. Druga wtyczka z własną stroną ustawień i polem o tej samej nazwie
	 * nadpisałaby nam wartość. Własny identyfikator magazynu daje `jawnosc_cen_ustawienia_*`
	 * i problem znika; nazwy samych pól zostają czytelne.
	 */
	const MAGAZYN_USTAWIEN = 'jawnosc_cen_ustawienia';

	public static function ustawienie( $nazwa, $domyslna = '' ) {
		if ( ! function_exists( 'get_field' ) ) {
			return $domyslna;
		}
		$v = get_field( $nazwa, self::MAGAZYN_USTAWIEN );
		if ( is_string( $v ) ) {
			$v = trim( $v );
		}
		if ( $v === null || $v === '' || $v === false ) {
			return $domyslna;
		}
		return $v;
	}
}
