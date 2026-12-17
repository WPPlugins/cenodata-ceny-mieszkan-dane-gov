<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Budowa rekordów w strukturze załącznika.
 *
 * Wzorcowe dokumenty ministerstwa są płaskie: jeden rekord to jeden wiersz z wszystkimi
 * 48 polami, a grupy A–E powtarzają się w każdym wierszu. Grupy F, G i H jadą w tym samym
 * wierszu co lokal, więc lokal z kilkoma pomieszczeniami przynależnymi daje kilka wierszy:
 * blok E jest w nich identyczny, a bloki F, G i H brane są po kolei, pozycja po pozycji.
 * Gdy któraś z grup ma mniej pozycji niż inna, jej pola w nadwyżkowych wierszach zostają puste.
 * Dokładnie tak wygląda wzorcowy plik MC: lokal A1 ma trzy wiersze (strych, garaż, piwnica),
 * a prawa i świadczenia podane są tylko w pierwszym z nich.
 *
 * Klasa nie sięga do WordPressa — dane dostaje w tablicach, dzięki czemu da się ją testować
 * bez środowiska WP. Zbieraniem danych zajmuje się Jawnosc_Cen_Zrodlo_Danych.
 */
class Jawnosc_Cen_Rekordy {

	/**
	 * @param array $dane {
	 *     @type array $firma       20 wartości grup A, B i C, kluczowanych slugami z mapy pól
	 *     @type array $inwestycje  lista inwestycji: [ 'nazwa', 'dane' => 9 wartości grupy D, 'lokale' => [...] ]
	 * }
	 * @return array{rekordy: array[], konteksty: array[]}
	 */
	public static function zbuduj( array $dane ) {
		$firma      = isset( $dane['firma'] ) ? (array) $dane['firma'] : [];
		$inwestycje = isset( $dane['inwestycje'] ) ? (array) $dane['inwestycje'] : [];

		$rekordy   = [];
		$konteksty = [];

		foreach ( $inwestycje as $inwestycja ) {
			$dane_inwestycji = isset( $inwestycja['dane'] ) ? (array) $inwestycja['dane'] : [];
			$nazwa_inw       = isset( $inwestycja['nazwa'] ) ? (string) $inwestycja['nazwa'] : '';
			$lokale          = isset( $inwestycja['lokale'] ) ? (array) $inwestycja['lokale'] : [];

			foreach ( $lokale as $lokal ) {
				$dane_lokalu   = isset( $lokal['dane'] ) ? (array) $lokal['dane'] : [];
				$pomieszczenia = isset( $lokal['pomieszczenia'] ) ? array_values( (array) $lokal['pomieszczenia'] ) : [];
				$prawa         = isset( $lokal['prawa'] ) ? array_values( (array) $lokal['prawa'] ) : [];
				$swiadczenia   = isset( $lokal['swiadczenia'] ) ? array_values( (array) $lokal['swiadczenia'] ) : [];

				$identyfikator = (string) ( $dane_lokalu['lokal_identyfikator'] ?? '' );

				$ile_wierszy = max(
					1,
					count( $pomieszczenia ),
					count( $prawa ),
					count( $swiadczenia )
				);

				for ( $i = 0; $i < $ile_wierszy; $i++ ) {
					$rekord = Jawnosc_Cen_Pola::pusty_rekord();

					// Grupy A, B, C — dane podmiotu obowiązanego, te same w każdym wierszu.
					foreach ( [ 'A', 'B', 'C' ] as $grupa ) {
						foreach ( Jawnosc_Cen_Pola::grupa( $grupa ) as $pole ) {
							$rekord[ $pole['slug'] ] = self::wartosc( $firma, $pole['slug'] );
						}
					}

					// Grupa D — inwestycja.
					foreach ( Jawnosc_Cen_Pola::grupa( 'D' ) as $pole ) {
						$rekord[ $pole['slug'] ] = self::wartosc( $dane_inwestycji, $pole['slug'] );
					}

					// Grupa E — lokal.
					foreach ( Jawnosc_Cen_Pola::grupa( 'E' ) as $pole ) {
						$rekord[ $pole['slug'] ] = self::wartosc( $dane_lokalu, $pole['slug'] );
					}

					// Grupa F — pomieszczenie przynależne.
					if ( isset( $pomieszczenia[ $i ] ) ) {
						$p = (array) $pomieszczenia[ $i ];
						$rekord['pom_rodzaj']              = self::tekst( $p['nazwa'] ?? null );
						$rekord['pom_identyfikator']       = self::tekst( $p['identyfikator'] ?? null );
						$rekord['pom_cena']                = self::kwota( $p['kwota'] ?? null );
						$rekord['pom_cena_od']             = self::tekst( $p['kwota_od'] ?? null );
						$rekord['pom_lokal_identyfikator'] = $identyfikator !== '' ? $identyfikator : null;
					}

					// Grupa G — prawa niezbędne do korzystania z lokalu.
					if ( isset( $prawa[ $i ] ) ) {
						$g = (array) $prawa[ $i ];
						$rekord['prawo_wyszczegolnienie']    = self::tekst( $g['nazwa'] ?? null );
						$rekord['prawo_wartosc']             = self::kwota( $g['kwota'] ?? null );
						$rekord['prawo_wartosc_od']          = self::tekst( $g['kwota_od'] ?? null );
						$rekord['prawo_lokal_identyfikator'] = $identyfikator !== '' ? $identyfikator : null;
					}

					// Grupa H — inne świadczenia pieniężne.
					if ( isset( $swiadczenia[ $i ] ) ) {
						$h = (array) $swiadczenia[ $i ];
						$rekord['swiadczenie_rodzaj']              = self::tekst( $h['nazwa'] ?? null );
						$rekord['swiadczenie_wartosc']             = self::kwota( $h['kwota'] ?? null );
						$rekord['swiadczenie_wartosc_od']          = self::tekst( $h['kwota_od'] ?? null );
						$rekord['swiadczenie_lokal_identyfikator'] = $identyfikator !== '' ? $identyfikator : null;
					}

					$rekordy[]   = $rekord;
					$konteksty[] = [
						'inwestycja'    => $nazwa_inw,
						'lokal'         => isset( $lokal['tytul'] ) ? (string) $lokal['tytul'] : $identyfikator,
						'identyfikator' => $identyfikator,
						'post_id'       => isset( $lokal['post_id'] ) ? (int) $lokal['post_id'] : 0,
						// Powierzchnia użytkowa nie jest polem załącznika. Walidator sprawdza nią,
						// czy cena lokalu (E5) jest iloczynem ceny za metr (E3) i powierzchni.
						'powierzchnia'  => isset( $lokal['powierzchnia'] ) ? self::na_liczbe( $lokal['powierzchnia'] ) : null,
						'wiersz'        => $i + 1,
						'wierszy'       => $ile_wierszy,
					];
				}
			}
		}

		return [ 'rekordy' => $rekordy, 'konteksty' => $konteksty ];
	}

	/**
	 * Wartość pola przepuszczona przez konwersję właściwą dla jego typu z mapy.
	 *
	 * @param array  $zrodlo
	 * @param string $slug
	 * @return string|float|null
	 */
	protected static function wartosc( array $zrodlo, $slug ) {
		$pole = Jawnosc_Cen_Pola::pole( $slug );
		$raw  = $zrodlo[ $slug ] ?? null;

		if ( ! $pole ) {
			return self::tekst( $raw );
		}
		switch ( $pole['typ'] ) {
			case 'amount':
				return self::kwota( $raw );
			case 'coord':
				return self::wspolrzedna( $raw );
			default:
				return self::tekst( $raw );
		}
	}

	/**
	 * @param mixed $v
	 * @return string|null
	 */
	public static function tekst( $v ) {
		if ( $v === null || $v === false ) {
			return null;
		}
		if ( is_array( $v ) ) {
			return null;
		}
		// Wartości tekstowe jadą do jednej komórki arkusza albo do jednego pola CSV,
		// więc znaki sterujące i złamania linii zwijamy do pojedynczych odstępów.
		$v = preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', (string) $v );
		$v = preg_replace( '/\s+/u', ' ', (string) $v );
		$v = trim( (string) $v );
		return $v === '' ? null : $v;
	}

	/**
	 * Kwota: dwa miejsca po przecinku. Zwracamy float — separator dziesiętny dokłada writer
	 * zgodnie z wymaganiami formatu pliku.
	 *
	 * @param mixed $v
	 * @return float|null
	 */
	public static function kwota( $v ) {
		$liczba = self::na_liczbe( $v );
		return $liczba === null ? null : round( $liczba, 2 );
	}

	/**
	 * Współrzędna WGS-84: sześć miejsc po przecinku.
	 *
	 * @param mixed $v
	 * @return float|null
	 */
	public static function wspolrzedna( $v ) {
		$liczba = self::na_liczbe( $v );
		return $liczba === null ? null : round( $liczba, 6 );
	}

	/**
	 * @param mixed $v
	 * @return float|null
	 */
	public static function na_liczbe( $v ) {
		if ( $v === null || $v === false || $v === '' || is_array( $v ) ) {
			return null;
		}
		$v = str_replace( [ ' ', ' ', "\xC2\xA0" ], '', (string) $v );
		$v = str_replace( ',', '.', $v );
		return is_numeric( $v ) ? (float) $v : null;
	}
}
