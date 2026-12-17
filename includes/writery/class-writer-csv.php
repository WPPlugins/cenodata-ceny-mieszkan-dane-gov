<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * CSV jak we wzorcowym dokumencie ministerstwa: UTF-8 ze znacznikiem BOM, średnik jako separator
 * pól, przecinek jako separator dziesiętny, końce wierszy CRLF.
 */
class Jawnosc_Cen_Writer_Csv extends Jawnosc_Cen_Writer_Base {

	const SEPARATOR = ';';
	const BOM       = "\xEF\xBB\xBF";
	const KONIEC    = "\r\n";

	public function klucz() {
		return 'csv';
	}

	public function etykieta() {
		return 'CSV (UTF-8, średnik)';
	}

	public function mime() {
		return 'text/csv; charset=utf-8';
	}

	public function zapisz( array $rekordy, $sciezka ) {
		$linie = [ $this->linia( Jawnosc_Cen_Pola::kolumny() ) ];

		foreach ( $rekordy as $rekord ) {
			$wartosci = [];
			foreach ( Jawnosc_Cen_Pola::mapa() as $pole ) {
				$wartosci[] = $this->tekst_komorki( $this->komorka( $rekord, $pole ) );
			}
			$linie[] = $this->linia( $wartosci );
		}

		return $this->zapisz_tresc( $sciezka, self::BOM . implode( self::KONIEC, $linie ) . self::KONIEC );
	}

	/**
	 * Przecinek dziesiętny — tak zapisane są kwoty i współrzędne we wzorcowym CSV.
	 *
	 * @param array $komorka
	 * @return string
	 */
	protected function tekst_komorki( array $komorka ) {
		$wartosc = $komorka['wartosc'];
		switch ( $komorka['typ'] ) {
			case 'amount':
				return is_numeric( $wartosc ) ? number_format( (float) $wartosc, 2, ',', '' ) : (string) $wartosc;
			case 'coord':
				return is_numeric( $wartosc ) ? number_format( (float) $wartosc, 6, ',', '' ) : (string) $wartosc;
			default:
				return (string) $wartosc;
		}
	}

	/**
	 * @param array $wartosci
	 * @return string
	 */
	protected function linia( array $wartosci ) {
		$pola = [];
		foreach ( $wartosci as $wartosc ) {
			$pola[] = $this->pole( (string) $wartosc );
		}
		return implode( self::SEPARATOR, $pola );
	}

	/**
	 * Cytowanie zgodne z RFC 4180: pole w cudzysłowie, gdy zawiera separator, cudzysłów
	 * albo złamanie linii; cudzysłów w środku podwajamy.
	 *
	 * @param string $wartosc
	 * @return string
	 */
	protected function pole( $wartosc ) {
		$wymaga = strpbrk( $wartosc, self::SEPARATOR . "\"\r\n" ) !== false;
		if ( ! $wymaga ) {
			return $wartosc;
		}
		return '"' . str_replace( '"', '""', $wartosc ) . '"';
	}
}
