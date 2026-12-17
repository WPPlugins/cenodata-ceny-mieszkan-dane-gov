<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Stałe identyfikatory lokali (pole E2 załącznika).
 *
 * Załącznik: „Identyfikator jest oznaczeniem unikalnym i zachowuje tę samą wartość w procesie
 * oferowania lokalu mieszkalnego albo domu jednorodzinnego w ramach określonego przedsięwzięcia
 * deweloperskiego lub zadania inwestycyjnego."
 *
 * Dlatego identyfikator nie jest zwykłym polem: jest nadawany raz i trzymany w osobnej meta,
 * której edycja pól w panelu nie rusza. Zmiana wymaga świadomego włączenia przełącznika
 * „Pozwól nadpisać identyfikator" i zostaje zapisana w logu.
 */
class Jawnosc_Cen_Identyfikator {

	const META = '_jawnosc_cen_identyfikator';

	public static function init() {
		// Po zapisie pól ACF: nadaj identyfikator, jeżeli go jeszcze nie ma.
		add_action( 'acf/save_post', [ __CLASS__, 'po_zapisie' ], 25 );
	}

	/**
	 * Identyfikator lokalu. Nadaje go, jeżeli jeszcze nie istnieje.
	 *
	 * @param int  $post_id
	 * @param bool $nadaj_jesli_brak
	 * @return string
	 */
	public static function lokalu( $post_id, $nadaj_jesli_brak = false ) {
		$zapisany = (string) get_post_meta( $post_id, self::META, true );
		if ( $zapisany !== '' ) {
			return $zapisany;
		}
		if ( ! $nadaj_jesli_brak ) {
			return '';
		}
		$nowy = self::zaproponuj( $post_id );
		if ( $nowy === '' ) {
			return '';
		}
		update_post_meta( $post_id, self::META, $nowy );
		Jawnosc_Cen_Log::zapisz( sprintf( 'Nadano identyfikator lokalu #%d: %s', $post_id, $nowy ) );
		return $nowy;
	}

	/**
	 * Propozycja identyfikatora: najpierw pole, potem tytuł lokalu.
	 *
	 * @param int $post_id
	 * @return string
	 */
	protected static function zaproponuj( $post_id ) {
		$z_pola = function_exists( 'get_field' ) ? get_field( 'jawcen_identyfikator', $post_id ) : '';
		$podstawa = self::normalizuj( $z_pola );
		if ( $podstawa === '' ) {
			$podstawa = self::normalizuj( get_the_title( $post_id ) );
		}
		if ( $podstawa === '' ) {
			return '';
		}
		return self::prefiks( $post_id ) . $podstawa;
	}

	/**
	 * Prefiks z inwestycji, doklejany tylko w chwili nadawania identyfikatora.
	 *
	 * Kilka inwestycji potrafi numerować lokale tak samo („A1" w każdej). W jednym pliku
	 * identyfikator musi jednak wskazywać jeden lokal, bo odwołują się do niego pola F5, G4 i H4.
	 * Prefiks rozwiązuje to bez zmuszania nikogo do przenumerowania mieszkań.
	 *
	 * @param int $post_id
	 * @return string
	 */
	protected static function prefiks( $post_id ) {
		if ( ! function_exists( 'get_field' ) || ! class_exists( 'Jawnosc_Cen_Typy_Tresci' ) ) {
			return '';
		}
		$inwestycja = Jawnosc_Cen_Typy_Tresci::inwestycja_lokalu( $post_id );
		if ( ! $inwestycja ) {
			return '';
		}
		return self::normalizuj( get_field( 'jawcen_inw_prefiks_identyfikatora', $inwestycja ) );
	}

	/**
	 * Identyfikator ma być jedną linią bez znaków sterujących i bez zdublowanych odstępów.
	 *
	 * @param mixed $wartosc
	 * @return string
	 */
	public static function normalizuj( $wartosc ) {
		if ( ! is_string( $wartosc ) ) {
			return '';
		}
		$wartosc = preg_replace( '/[\x00-\x1F\x7F]/u', '', $wartosc );
		$wartosc = preg_replace( '/\s+/u', ' ', $wartosc );
		return trim( (string) $wartosc );
	}

	public static function po_zapisie( $post_id ) {
		if ( ! is_numeric( $post_id ) || get_post_type( $post_id ) !== Jawnosc_Cen_Typy_Tresci::CPT_LOKAL ) {
			return;
		}

		$obecny   = (string) get_post_meta( $post_id, self::META, true );
		$z_pola   = self::normalizuj( get_field( 'jawcen_identyfikator', $post_id ) );
		$nadpisz  = (bool) get_field( 'jawcen_identyfikator_nadpisz', $post_id );

		if ( $obecny === '' ) {
			$nowy = self::zaproponuj( $post_id );
			if ( $nowy !== '' ) {
				update_post_meta( $post_id, self::META, $nowy );
				update_field( 'jawcen_identyfikator', $nowy, $post_id );
				Jawnosc_Cen_Log::zapisz( sprintf( 'Nadano identyfikator lokalu #%d: %s', $post_id, $nowy ) );
			}
			return;
		}

		if ( $nadpisz && $z_pola !== '' && $z_pola !== $obecny ) {
			update_post_meta( $post_id, self::META, $z_pola );
			Jawnosc_Cen_Log::zapisz( sprintf(
				'UWAGA: nadpisano identyfikator lokalu #%d: %s → %s. Rozporządzenie wymaga stałości identyfikatora w procesie oferowania.',
				$post_id,
				$obecny,
				$z_pola
			) );
			$obecny = $z_pola;
		}

		// Pole w panelu ma pokazywać prawdę, a przełącznik nadpisania wraca do pozycji „Chroń".
		if ( $z_pola !== $obecny ) {
			update_field( 'jawcen_identyfikator', $obecny, $post_id );
		}
		if ( $nadpisz ) {
			update_field( 'jawcen_identyfikator_nadpisz', 0, $post_id );
		}
	}
}
