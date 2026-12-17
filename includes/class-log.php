<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Log pliku tekstowego w katalogu z plikami. Panel pokazuje ostatnie wpisy.
 */
class Jawnosc_Cen_Log {

	/** Nazwa sprzed wersji 1.4.0. Zostaje wyłącznie po to, żeby stary plik przenieść. */
	const STARA_NAZWA = 'log.txt';

	/** Opcja z losowym przyrostkiem nazwy pliku logu. */
	const OPCJA_PRZYROSTKA = 'jawnosc_cen_przyrostek_logu';

	/** Po przekroczeniu tego rozmiaru log jest obcinany do połowy. */
	const MAX_BAJTOW = 1048576;

	/**
	 * Nazwa pliku logu: stały człon i losowy przyrostek nadany raz przy pierwszym zapisie.
	 *
	 * Katalog z plikami ma regułę blokującą odczyt, ale nie każdy serwer ją honoruje —
	 * serwery bez obsługi .htaccess wystawiłyby log pod przewidywalnym adresem. Przyrostek
	 * sprawia, że adresu nie da się zgadnąć, więc zabezpieczenia są dwa, niezależne od siebie.
	 *
	 * @return string
	 */
	public static function nazwa_pliku() {
		$przyrostek = (string) get_option( self::OPCJA_PRZYROSTKA, '' );
		if ( ! preg_match( '/^[a-f0-9]{12}$/', $przyrostek ) ) {
			$przyrostek = self::nowy_przyrostek();
			update_option( self::OPCJA_PRZYROSTKA, $przyrostek, false );
		}
		return 'log-' . $przyrostek . '.txt';
	}

	/**
	 * Dwanaście znaków szesnastkowych. Bez źródła losowości z systemu bierzemy to, co jest —
	 * log nie jest tajemnicą państwową, chodzi o to, żeby adresu nie dało się wpisać z palca.
	 *
	 * @return string
	 */
	protected static function nowy_przyrostek() {
		try {
			return bin2hex( random_bytes( 6 ) );
		} catch ( Throwable $e ) {
			return substr( md5( uniqid( 'jc', true ) ), 0, 12 );
		}
	}

	public static function sciezka() {
		return trailingslashit( Jawnosc_Cen_Plugin::uploads_dir() ) . self::nazwa_pliku();
	}

	/**
	 * Przeniesienie logu sprzed 1.4.0 pod nową nazwę. Wywoływane przy aktualizacji;
	 * gdy starego pliku nie ma, nie robi nic.
	 */
	public static function przenies_stary() {
		$katalog = trailingslashit( Jawnosc_Cen_Plugin::uploads_dir() );
		$stary   = $katalog . self::STARA_NAZWA;
		if ( ! file_exists( $stary ) ) {
			return false;
		}
		// Treść dopisujemy do nowego pliku i kasujemy stary. Bez rename() i unlink(),
		// bo katalog wtyczek ma dla nich własne funkcje, a wytyczne katalogu tego pilnują.
		$tresc = (string) @file_get_contents( $stary );
		if ( $tresc !== '' ) {
			@file_put_contents( $katalog . self::nazwa_pliku(), $tresc, FILE_APPEND );
		}
		Jawnosc_Cen_Pliki::usun( $stary );

		return true;
	}

	/**
	 * @param string $wiadomosc
	 */
	public static function zapisz( $wiadomosc ) {
		$sciezka = self::sciezka();
		$katalog = dirname( $sciezka );
		if ( ! file_exists( $katalog ) ) {
			wp_mkdir_p( $katalog );
		}
		self::przytnij( $sciezka );
		$linia = '[' . current_time( 'Y-m-d H:i:s' ) . '] ' . $wiadomosc . "\n";
		@file_put_contents( $sciezka, $linia, FILE_APPEND );
	}

	/**
	 * Ostatnie $ile linii logu, od najnowszej.
	 *
	 * @param int $ile
	 * @return string[]
	 */
	public static function ostatnie( $ile = 30 ) {
		$sciezka = self::sciezka();
		if ( ! file_exists( $sciezka ) ) {
			return [];
		}
		$linie = @file( $sciezka, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );
		if ( ! is_array( $linie ) ) {
			return [];
		}
		$linie = array_slice( $linie, -1 * max( 1, (int) $ile ) );
		return array_reverse( $linie );
	}

	protected static function przytnij( $sciezka ) {
		if ( ! file_exists( $sciezka ) || filesize( $sciezka ) < self::MAX_BAJTOW ) {
			return;
		}
		$tresc = @file_get_contents( $sciezka );
		if ( $tresc === false ) {
			return;
		}
		$tresc = substr( $tresc, (int) ( strlen( $tresc ) / 2 ) );
		$pozycja = strpos( $tresc, "\n" );
		if ( $pozycja !== false ) {
			$tresc = substr( $tresc, $pozycja + 1 );
		}
		@file_put_contents( $sciezka, $tresc );
	}
}
