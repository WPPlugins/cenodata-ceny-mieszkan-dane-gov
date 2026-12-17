<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * JSON jak we wzorcowym dokumencie ministerstwa:
 *   - obiekt z jednym kluczem „oferty_sprzedazy" i tablicą rekordów,
 *   - 48 kluczy w kolejności z załącznika, nazwy te same co elementy XML,
 *   - kwoty i współrzędne jako liczby JSON, nie napisy,
 *   - data i czas jako napis z literą T,
 *   - niewypełnione pole warunkowe jako null.
 */
class Jawnosc_Cen_Writer_Json extends Jawnosc_Cen_Writer_Base {

	public function klucz() {
		return 'json';
	}

	public function etykieta() {
		return 'JSON';
	}

	public function mime() {
		return 'application/json; charset=utf-8';
	}

	public function zapisz( array $rekordy, $sciezka ) {
		$lista = [];
		foreach ( $rekordy as $rekord ) {
			$lista[] = $this->rekord_json( $rekord );
		}

		// JSON_PRESERVE_ZERO_FRACTION pilnuje, by kwota bez groszy została liczbą dziesiętną
		// („8700.0"), a nie całkowitą („8700") — wzorcowy JSON ministerstwa też trzyma
		// kwoty i współrzędne jako liczby, nie napisy.
		$tresc = wp_json_encode(
			[ Jawnosc_Cen_Pola::KOLEKCJA_JSON => $lista ],
			JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_PRESERVE_ZERO_FRACTION
		);
		if ( $tresc === false ) {
			throw new RuntimeException( 'Nie udało się zakodować danych do JSON.' );
		}

		return $this->zapisz_tresc( $sciezka, $tresc . "\n" );
	}

	/**
	 * @param array $rekord
	 * @return array
	 */
	protected function rekord_json( array $rekord ) {
		$out = [];
		foreach ( Jawnosc_Cen_Pola::mapa() as $pole ) {
			$wartosc = $rekord[ $pole['slug'] ] ?? null;

			if ( $wartosc === null || $wartosc === '' ) {
				$out[ $pole['xml'] ] = null;
				continue;
			}
			switch ( $pole['typ'] ) {
				case 'amount':
					$out[ $pole['xml'] ] = is_numeric( $wartosc ) ? round( (float) $wartosc, 2 ) : (string) $wartosc;
					break;
				case 'coord':
					$out[ $pole['xml'] ] = is_numeric( $wartosc ) ? round( (float) $wartosc, 6 ) : (string) $wartosc;
					break;
				case 'datetime':
					$out[ $pole['xml'] ] = Jawnosc_Cen_Writer_Xml::data_iso( (string) $wartosc );
					break;
				default:
					$out[ $pole['xml'] ] = (string) $wartosc;
			}
		}
		return $out;
	}
}
