<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Jedna droga zapisu lokalu — dla panelu i dla importu.
 *
 * ⚠ To jest miejsce, w którym najłatwiej po cichu złamać obowiązek z art. 19a.
 * Historia zmian cen i nadawanie stałego identyfikatora (pole E2) wiszą na haku `acf/save_post`,
 * czyli odpalają się tylko wtedy, gdy ktoś kliknie „Aktualizuj" w panelu. Kod, który zapisze
 * ceny prosto do bazy — import, synchronizacja, WP-CLI, cokolwiek — ominie oba mechanizmy:
 * ceny się zmienią, a historia zostanie pusta i nikt tego nie zauważy aż do kontroli.
 *
 * Dlatego ta klasa nie udaje tamtej drogi, tylko woła dokładnie te same metody, które wołają
 * haki ACF, w tej samej kolejności. Zachowanie jest identyczne z konstrukcji, a nie przez
 * podobieństwo kodu — i nie rozjedzie się, gdy któraś z nich się zmieni.
 */
class Jawnosc_Cen_Zapis_Lokalu {

	/**
	 * Zapisuje pola istniejącego lokalu i zostawia po sobie wpis w historii, jeżeli
	 * zmieniła się cena albo status.
	 *
	 * @param int    $post_id
	 * @param array  $pola   nazwa pola ACF => wartość
	 * @param string $zrodlo co wpisać w historii: 'panel' albo 'import'
	 * @return void
	 */
	public static function zapisz( $post_id, array $pola, $zrodlo = 'panel' ) {
		$post_id = (int) $post_id;
		if ( $post_id < 1 ) {
			return;
		}

		Jawnosc_Cen_Historia_Cen::przed_zapisem( $post_id );

		foreach ( $pola as $nazwa => $wartosc ) {
			update_field( $nazwa, $wartosc, $post_id );
		}

		Jawnosc_Cen_Historia_Cen::po_zapisie( $post_id, $zrodlo );
		Jawnosc_Cen_Identyfikator::po_zapisie( $post_id );
	}

	/**
	 * Zakłada nowy lokal w podanej inwestycji i zapisuje jego pola.
	 *
	 * Identyfikator nadaje {@see Jawnosc_Cen_Identyfikator} tak samo jak przy dodaniu lokalu
	 * ręcznie — razem z prefiksem inwestycji, jeżeli jest ustawiony. Import nie wpisuje
	 * identyfikatora wprost do meta, bo wtedy dwie inwestycje mogłyby mieć lokal „A1"
	 * o tej samej wartości pola E2, a do niej odwołują się pola F5, G4 i H4.
	 *
	 * @param int    $inwestycja_id
	 * @param string $tytul
	 * @param array  $pola
	 * @param string $zrodlo
	 * @return int|WP_Error identyfikator wpisu albo błąd
	 */
	public static function utworz( $inwestycja_id, $tytul, array $pola, $zrodlo = 'import' ) {
		$post_id = wp_insert_post( [
			'post_type'   => Jawnosc_Cen_Typy_Tresci::CPT_LOKAL,
			'post_status' => 'publish',
			'post_title'  => $tytul,
		], true );

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		update_post_meta( $post_id, Jawnosc_Cen_Typy_Tresci::META_INWESTYCJA, (int) $inwestycja_id );

		// Pole „identyfikator" uzupełniamy z tytułu, żeby propozycja identyfikatora nie szła
		// okrężną drogą przez nazwę wpisu — wynik jest ten sam, ale widać to w panelu.
		if ( ! isset( $pola['jawcen_identyfikator'] ) || $pola['jawcen_identyfikator'] === '' ) {
			$pola['jawcen_identyfikator'] = $tytul;
		}

		self::zapisz( $post_id, $pola, $zrodlo );

		return (int) $post_id;
	}
}
