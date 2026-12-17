<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- komunikaty wyjątków trafiają do logu, nie do przeglądarki; publicznie zwracany jest neutralny tekst.

/**
 * Wspólna część writerów: przygotowanie katalogu i reguły zapisu wartości, które wynikają
 * ze wzorcowych dokumentów ministerstwa, a nie z konkretnego formatu.
 */
abstract class Jawnosc_Cen_Writer_Base implements Jawnosc_Cen_Writer {

	public function niedostepny_powod() {
		return null;
	}

	/**
	 * @param string $sciezka
	 * @throws RuntimeException
	 */
	protected function przygotuj_katalog( $sciezka ) {
		$katalog = dirname( $sciezka );
		if ( ! file_exists( $katalog ) && ! wp_mkdir_p( $katalog ) ) {
			throw new RuntimeException( 'Nie mogę utworzyć katalogu ' . $katalog );
		}
	}

	/**
	 * @param string $sciezka
	 * @param string $tresc
	 * @return string
	 * @throws RuntimeException
	 */
	protected function zapisz_tresc( $sciezka, $tresc ) {
		$this->przygotuj_katalog( $sciezka );
		// Zapis przez plik tymczasowy — pobierający nigdy nie dostaje połowy pliku.
		if ( ! Jawnosc_Cen_Pliki::zapisz( $sciezka, $tresc ) ) {
			throw new RuntimeException( 'Nie mogę zapisać pliku ' . basename( $sciezka ) );
		}
		return $sciezka;
	}

	/**
	 * Wartość pola przygotowana do zapisu w formacie tabelarycznym (XLSX, CSV).
	 *
	 * Dwie reguły pochodzą wprost ze wzorcowych dokumentów MC:
	 *   - niewypełnione pole warunkowe zapisuje się znakiem „X", a nie pustą komórką;
	 *   - dodatkowe lokalizacje sprzedaży (pole C9) stoją w cudzysłowie, bo w jednej komórce
	 *     mieści się lista lokalizacji rozdzielona przecinkami, a w każdej z nich pola
	 *     rozdzielone dwukropkami.
	 *
	 * @param array $rekord
	 * @param array $pole   pozycja mapy pól
	 * @return array ['typ' => text|amount|coord|datetime, 'wartosc' => mixed]
	 */
	protected function komorka( array $rekord, array $pole ) {
		$wartosc = $rekord[ $pole['slug'] ] ?? null;

		if ( $wartosc === null || $wartosc === '' ) {
			return [ 'typ' => 'text', 'wartosc' => Jawnosc_Cen_Pola::BRAK_WARTOSCI ];
		}
		if ( $pole['slug'] === 'sprzedaz_dodatkowe_lokalizacje' ) {
			return [ 'typ' => 'text', 'wartosc' => $this->w_cudzyslowie( (string) $wartosc ) ];
		}

		switch ( $pole['typ'] ) {
			case 'amount':
				return [ 'typ' => 'amount', 'wartosc' => $wartosc ];
			case 'coord':
				return [ 'typ' => 'coord', 'wartosc' => $wartosc ];
			case 'datetime':
				return [ 'typ' => 'datetime', 'wartosc' => $wartosc ];
			default:
				return [ 'typ' => 'text', 'wartosc' => (string) $wartosc ];
		}
	}

	/**
	 * @param string $wartosc
	 * @return string
	 */
	protected function w_cudzyslowie( $wartosc ) {
		$wartosc = trim( $wartosc );
		if ( $wartosc === '' ) {
			return $wartosc;
		}
		if ( strpos( $wartosc, '"' ) === 0 && substr( $wartosc, -1 ) === '"' ) {
			return $wartosc;
		}
		return '"' . $wartosc . '"';
	}
}
