<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- komunikaty wyjątków z tego pliku nie są pokazywane odwiedzającym: generator je łapie, zapisuje do logu, a publicznie zwraca neutralny tekst (Jawnosc_Cen_Public_Endpoint::blad()). Escapowanie zaciemniłoby wpis w logu.

/**
 * Rejestr writerów. Jedna mapa pól, kilka formatów wyjścia.
 *
 * Kolejny format dokłada się filtrem:
 *
 *   add_filter( 'jawnosc_cen_writery', function ( $writery ) {
 *       $writery['ods'] = new Moj_Writer_Ods();
 *       return $writery;
 *   } );
 */
class Jawnosc_Cen_Writery {

	const DOMYSLNY = 'xlsx';

	/** @var Jawnosc_Cen_Writer[]|null */
	protected static $writery = null;

	/**
	 * @return Jawnosc_Cen_Writer[] klucz formatu → writer
	 */
	public static function wszystkie() {
		if ( self::$writery === null ) {
			$writery = [];
			foreach ( [
				new Jawnosc_Cen_Writer_Xlsx(),
				new Jawnosc_Cen_Writer_Csv(),
				new Jawnosc_Cen_Writer_Xml(),
				new Jawnosc_Cen_Writer_Json(),
			] as $writer ) {
				$writery[ $writer->klucz() ] = $writer;
			}

			$writery = apply_filters( 'jawnosc_cen_writery', $writery );

			// Odrzucamy wpisy, które nie spełniają kontraktu — filtr jest otwarty na świat.
			self::$writery = array_filter( $writery, function ( $writer ) {
				return $writer instanceof Jawnosc_Cen_Writer;
			} );
		}
		return self::$writery;
	}

	/**
	 * Writer dla danego formatu. Przy nieznanym albo niedostępnym formacie rzuca wyjątek,
	 * żeby nie wygenerować po cichu pliku w innym formacie, niż portal spodziewa się pobrać.
	 *
	 * @param string $klucz
	 * @return Jawnosc_Cen_Writer
	 * @throws RuntimeException
	 */
	public static function writer( $klucz ) {
		$writery = self::wszystkie();
		$klucz   = strtolower( trim( (string) $klucz ) );

		if ( ! isset( $writery[ $klucz ] ) ) {
			throw new RuntimeException( sprintf(
				'Nieznany format pliku „%s". Dostępne: %s.',
				$klucz,
				implode( ', ', array_keys( $writery ) )
			) );
		}

		$powod = $writery[ $klucz ]->niedostepny_powod();
		if ( $powod ) {
			throw new RuntimeException( sprintf( 'Format %s jest niedostępny: %s', $klucz, $powod ) );
		}

		return $writery[ $klucz ];
	}

	/**
	 * Format wybrany w ustawieniach.
	 *
	 * @return string
	 */
	public static function wybrany_format() {
		$klucz = strtolower( (string) Jawnosc_Cen_Plugin::ustawienie( 'format_pliku', self::DOMYSLNY ) );
		return isset( self::wszystkie()[ $klucz ] ) ? $klucz : self::DOMYSLNY;
	}

	/**
	 * Lista formatów do wyświetlenia w panelu: klucz → etykieta z dopiskiem o niedostępności.
	 *
	 * @return array<string,string>
	 */
	public static function etykiety() {
		$out = [];
		foreach ( self::wszystkie() as $klucz => $writer ) {
			$etykieta = $writer->etykieta();
			$powod    = $writer->niedostepny_powod();
			$out[ $klucz ] = $powod ? $etykieta . ' — niedostępny' : $etykieta;
		}
		return $out;
	}
}
