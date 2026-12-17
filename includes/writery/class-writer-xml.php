<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * XML jak we wzorcowym dokumencie ministerstwa:
 *   - element główny <oferty> w przestrzeni nazw urn:otwarte-dane:harvester:1.13,
 *   - jeden <oferta_sprzedazy> na rekord, w środku 48 elementów w kolejności z załącznika,
 *   - kropka jako separator dziesiętny,
 *   - data i czas rozdzielone literą T,
 *   - niewypełnione pole warunkowe jako element pusty z xsi:nil="true".
 */
class Jawnosc_Cen_Writer_Xml extends Jawnosc_Cen_Writer_Base {

	public function klucz() {
		return 'xml';
	}

	public function etykieta() {
		return 'XML';
	}

	public function mime() {
		return 'application/xml; charset=utf-8';
	}

	public function zapisz( array $rekordy, $sciezka ) {
		$out  = '<?xml version="1.0" encoding="utf-8"?>' . "\n";
		$out .= '<' . Jawnosc_Cen_Pola::KOLEKCJA_XML . ' xmlns="' . Jawnosc_Cen_Pola::XMLNS . '"'
			. ' xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">' . "\n";

		foreach ( $rekordy as $rekord ) {
			$out .= '  <' . Jawnosc_Cen_Pola::REKORD . '>' . "\n";
			foreach ( Jawnosc_Cen_Pola::mapa() as $pole ) {
				$out .= '    ' . $this->element( $rekord, $pole ) . "\n";
			}
			$out .= '  </' . Jawnosc_Cen_Pola::REKORD . '>' . "\n";
		}

		$out .= '</' . Jawnosc_Cen_Pola::KOLEKCJA_XML . '>' . "\n";

		return $this->zapisz_tresc( $sciezka, $out );
	}

	/**
	 * @param array $rekord
	 * @param array $pole
	 * @return string
	 */
	protected function element( array $rekord, array $pole ) {
		$wartosc = $rekord[ $pole['slug'] ] ?? null;

		if ( $wartosc === null || $wartosc === '' ) {
			return '<' . $pole['xml'] . ' xsi:nil="true" />';
		}

		switch ( $pole['typ'] ) {
			case 'amount':
				$tekst = is_numeric( $wartosc ) ? number_format( (float) $wartosc, 2, '.', '' ) : (string) $wartosc;
				break;
			case 'coord':
				$tekst = is_numeric( $wartosc ) ? number_format( (float) $wartosc, 6, '.', '' ) : (string) $wartosc;
				break;
			case 'datetime':
				$tekst = self::data_iso( (string) $wartosc );
				break;
			default:
				$tekst = (string) $wartosc;
		}

		return '<' . $pole['xml'] . '>' . self::esc( $tekst ) . '</' . $pole['xml'] . '>';
	}

	/**
	 * „RRRR-MM-DD GG:MM:SS" → „RRRR-MM-DDTGG:MM:SS".
	 *
	 * @param string $wartosc
	 * @return string
	 */
	public static function data_iso( $wartosc ) {
		$wartosc = trim( $wartosc );
		if ( preg_match( '/^(\d{4}-\d{2}-\d{2}) (\d{2}:\d{2}:\d{2})$/', $wartosc, $m ) ) {
			return $m[1] . 'T' . $m[2];
		}
		return $wartosc;
	}

	protected static function esc( $wartosc ) {
		return htmlspecialchars( (string) $wartosc, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
	}
}
