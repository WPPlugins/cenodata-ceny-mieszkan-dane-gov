<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Codzienna generacja pliku.
 *
 * WP-Cron odpala się przy ruchu na stronie, więc przy wymaganiu „codziennie, także w weekendy
 * i święta, niezależnie od ruchu" trzeba dodać zadanie w panelu hostingu, które co jakiś czas
 * wywołuje wp-cron.php. Instrukcja jest w dokumentacji technicznej — w repozytorium projektu
 * (`dokumentacja/instrukcja-techniczna.md`) i na stronie autora; w paczce jej nie ma.
 */
class Jawnosc_Cen_Cron {

	public static function init() {
		add_action( JAWNOSC_CEN_CRON_HOOK, [ __CLASS__, 'uruchom' ] );
	}

	public static function uruchom() {
		try {
			Jawnosc_Cen_Generator::generuj( [ 'powiadom' => true ] );
		} catch ( \Throwable $e ) {
			Jawnosc_Cen_Log::zapisz( 'BŁĄD codziennej generacji: ' . $e->getMessage() );
			Jawnosc_Cen_Generator::wyslij_mail(
				'Codzienna generacja pliku z cenami nie powiodła się. Portal dane.gov.pl pobierze '
				. 'ostatni poprawny plik, a jeżeli błąd się powtórzy, dane przestaną być aktualne.',
				[ $e->getMessage() ],
				[]
			);
		}
	}

	/**
	 * Najbliższe zaplanowane uruchomienie (znacznik czasu) albo null.
	 *
	 * @return int|null
	 */
	public static function najblizsze() {
		$next = wp_next_scheduled( JAWNOSC_CEN_CRON_HOOK );
		return $next ? (int) $next : null;
	}
}
