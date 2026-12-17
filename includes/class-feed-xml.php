<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Plik zasilający portal dane.gov.pl — mechanizm automatycznego dodawania danych (import XML).
 *
 * Źródło specyfikacji: „dane.gov.pl — Instrukcja zasilania XML dla deweloperów", wersja 1.0.6,
 * schemat https://www.dane.gov.pl/static/xml/otwarte_dane_latest.xsd (urn:otwarte-dane:harvester:1.13).
 *
 * Jak to chodzi: wtyczka wystawia pod stałym adresem ten plik z opisem zbioru i listą zasobów —
 * po jednym na każdy dzienny plik z cenami. Adres zgłasza się administratorowi portalu raz,
 * a portal codziennie sam pobiera plik i zabiera z niego nowe zasoby. Bez logowania i bez tokenów.
 *
 * Ten mechanizm jest sprawdzony na działającym wdrożeniu i nie zmienia się razem ze strukturą
 * pliku z cenami — rozporządzenie z 10.11.2026 dotyczy zawartości pliku, nie sposobu zasilania.
 */
class Jawnosc_Cen_Feed_Xml {

	/** Rekomendacja ministerstwa: najwyżej 1000 elementów <resource> w jednym pliku. */
	const MAX_ZASOBOW = 1000;

	/** Ustawiana, gdy pliki dzienne przestały się mieścić w pliku zasilającym. */
	const OPCJA_PRZEKROCZONY_LIMIT = 'jawnosc_cen_limit_zasobow';

	/**
	 * Po przekroczeniu limitu najstarsze pliki dzienne wypadają z pliku zasilającego.
	 *
	 * To nie jest drobiazg: zasób, który zniknie z pliku, portal może przestać pokazywać,
	 * a dotyczy to dni już opublikowanych. Dlatego nie poprzestajemy na wpisie w logu —
	 * zapalamy znacznik, który panel pokazuje jako ostrzeżenie, bo rozwiązanie wymaga
	 * ustalenia z administratorem portalu drugiego źródła danych.
	 *
	 * Log zapisujemy najwyżej raz na dobę: plik zasilający bywa budowany przy każdym pobraniu.
	 *
	 * @param int $pominieto
	 */
	protected static function zglos_przekroczenie_limitu( $pominieto ) {
		update_option( self::OPCJA_PRZEKROCZONY_LIMIT, [
			'pominieto' => (int) $pominieto,
			'czas'      => current_time( 'Y-m-d H:i:s' ),
		], false );

		if ( get_transient( 'jawnosc_cen_limit_zglosz' ) ) {
			return;
		}
		set_transient( 'jawnosc_cen_limit_zglosz', 1, DAY_IN_SECONDS );

		$komunikat = sprintf(
			'Plik zasilający pominął %d najstarszych plików dziennych — ministerstwo rekomenduje '
			. 'najwyżej %d zasobów w jednym pliku. Najstarsze dni przestały być w nim wystawiane. '
			. 'Skontaktuj się z administratorem portalu (kontakt@dane.gov.pl) w sprawie drugiego '
			. 'źródła danych.',
			$pominieto,
			self::MAX_ZASOBOW
		);
		Jawnosc_Cen_Log::zapisz( 'UWAGA: ' . $komunikat );
		Jawnosc_Cen_Generator::wyslij_mail( $komunikat, [], [ $komunikat ] );
	}

	/**
	 * @return array|null dane ostrzeżenia albo null
	 */
	public static function przekroczony_limit() {
		$v = get_option( self::OPCJA_PRZEKROCZONY_LIMIT );
		return is_array( $v ) ? $v : null;
	}

	/**
	 * @return string treść pliku XML
	 */
	public static function generuj() {
		$firma    = (string) Jawnosc_Cen_Plugin::ustawienie( 'firma_nazwa', 'deweloper' );
		$rok      = current_time( 'Y' );
		$strona   = (string) Jawnosc_Cen_Plugin::ustawienie( 'strona_url', home_url( '/' ) );
		$extident = self::extident_zbioru();

		$xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$xml .= '<p:datasets xmlns:p="' . Jawnosc_Cen_Pola::XMLNS . '">' . "\n";
		$xml .= '  <dataset status="published">' . "\n";
		$xml .= '    <extIdent>' . self::esc( $extident ) . '</extIdent>' . "\n";

		$xml .= '    <title>' . "\n";
		$xml .= '      <polish>' . self::esc( sprintf(
			'Ceny ofertowe mieszkań dewelopera %s w %s r.',
			$firma,
			$rok
		) ) . '</polish>' . "\n";
		$xml .= '      <english>' . self::esc( sprintf(
			'Offer prices of apartments of developer %s in %s.',
			$firma,
			$rok
		) ) . '</english>' . "\n";
		$xml .= '    </title>' . "\n";

		$xml .= '    <description>' . "\n";
		$xml .= '      <polish>' . self::esc( sprintf(
			'Zbiór danych zawiera informacje o cenach ofertowych lokali mieszkalnych i domów jednorodzinnych '
			. 'dewelopera %s, udostępniane zgodnie z art. 19b ust. 1 ustawy z dnia 20 maja 2021 r. o ochronie '
			. 'praw nabywcy lokalu mieszkalnego lub domu jednorodzinnego oraz Deweloperskim Funduszu Gwarancyjnym, '
			. 'w strukturze określonej w rozporządzeniu Ministra Cyfryzacji z dnia 10 listopada 2026 r. '
			. '(Dz.U. 2026 poz. 1489).',
			$firma
		) ) . '</polish>' . "\n";
		$xml .= '      <english>' . self::esc( sprintf(
			'The dataset contains information on offer prices of residential premises and single-family houses '
			. 'of the developer %s, made available in accordance with art. 19b sec. 1 of the Act of 20 May 2021 '
			. 'on the protection of the rights of buyers of residential premises or single-family houses and on '
			. 'the Developers\' Guarantee Fund.',
			$firma
		) ) . '</english>' . "\n";
		$xml .= '    </description>' . "\n";

		$xml .= '    <url>' . self::esc( $strona ) . '</url>' . "\n";
		$xml .= '    <categories>' . "\n";
		$xml .= '      <category>ECON</category>' . "\n";
		$xml .= '    </categories>' . "\n";
		$xml .= '    <conditions>Deweloper</conditions>' . "\n";

		$xml .= '    <resources>' . "\n";
		$xml .= self::zasoby_xml( $firma, $extident );
		$xml .= '    </resources>' . "\n";

		$xml .= '    <tags>' . "\n";
		foreach ( [ 'deweloper', 'ceny mieszkań', 'nieruchomości', 'jawność cen' ] as $tag ) {
			$xml .= '      <tag>' . self::esc( $tag ) . '</tag>' . "\n";
		}
		$xml .= '    </tags>' . "\n";

		$xml .= '    <updateFrequency>daily</updateFrequency>' . "\n";
		$xml .= '    <hasDynamicData>false</hasDynamicData>' . "\n";
		$xml .= '    <hasHighValueData>true</hasHighValueData>' . "\n";
		$xml .= '    <hasHighValueDataFromEuropeanCommissionList>false</hasHighValueDataFromEuropeanCommissionList>' . "\n";
		$xml .= '    <hasResearchData>false</hasResearchData>' . "\n";
		$xml .= '  </dataset>' . "\n";
		$xml .= '</p:datasets>' . "\n";

		return $xml;
	}

	/**
	 * Po jednym <resource> na każdy plik dzienny. Gdy nie ma jeszcze żadnego archiwum,
	 * wystawiamy plik „aktualny" pod dzisiejszą datą, żeby plik zasilający nigdy nie był pusty.
	 *
	 * @param string $firma
	 * @param string $extident_zbioru
	 * @return string
	 */
	protected static function zasoby_xml( $firma, $extident_zbioru ) {
		$url_katalogu = trailingslashit( Jawnosc_Cen_Plugin::uploads_url() );
		$archiwa      = Jawnosc_Cen_Generator::archiwa();

		if ( empty( $archiwa ) ) {
			$aktualny = Jawnosc_Cen_Generator::sciezka_aktualnego();
			if ( file_exists( $aktualny ) ) {
				$archiwa = [ current_time( 'Y-m-d' ) => $aktualny ];
			}
		}

		if ( count( $archiwa ) > self::MAX_ZASOBOW ) {
			$pominieto = count( $archiwa ) - self::MAX_ZASOBOW;
			$archiwa   = array_slice( $archiwa, -1 * self::MAX_ZASOBOW, null, true );
			self::zglos_przekroczenie_limitu( $pominieto );
		} else {
			delete_option( self::OPCJA_PRZEKROCZONY_LIMIT );
		}

		$prefiks = substr( preg_replace( '/[^a-z0-9]/i', '', $extident_zbioru ), 0, 20 );

		$out = '';
		foreach ( $archiwa as $data => $sciezka ) {
			$extident = substr( $prefiks . '_' . str_replace( '-', '', $data ), 0, 36 );
			$url      = $url_katalogu . rawurlencode( basename( $sciezka ) );

			$out .= '      <resource status="published">' . "\n";
			$out .= '        <extIdent>' . self::esc( $extident ) . '</extIdent>' . "\n";
			$out .= '        <url>' . self::esc( $url ) . '</url>' . "\n";
			$out .= '        <title>' . "\n";
			$out .= '          <polish>' . self::esc( sprintf(
				'Ceny ofertowe mieszkań dewelopera %s %s',
				$firma,
				$data
			) ) . '</polish>' . "\n";
			$out .= '          <english>' . self::esc( sprintf(
				'Offer prices of apartments of developer %s %s',
				$firma,
				$data
			) ) . '</english>' . "\n";
			$out .= '        </title>' . "\n";
			$out .= '        <description>' . "\n";
			$out .= '          <polish>' . self::esc( sprintf(
				'Zestawienie cen ofertowych lokali mieszkalnych i domów jednorodzinnych dewelopera %s '
				. 'na dzień %s, w strukturze określonej w rozporządzeniu Ministra Cyfryzacji z dnia '
				. '10 listopada 2026 r. (Dz.U. 2026 poz. 1489).',
				$firma,
				$data
			) ) . '</polish>' . "\n";
			$out .= '          <english>' . self::esc( sprintf(
				'Offer prices of residential premises and single-family houses of the developer %s as at %s.',
				$firma,
				$data
			) ) . '</english>' . "\n";
			$out .= '        </description>' . "\n";
			$out .= '        <availability>local</availability>' . "\n";
			$out .= '        <dataDate>' . self::esc( $data ) . '</dataDate>' . "\n";
			$out .= '        <specialSigns>' . "\n";
			$out .= '          <specialSign>X</specialSign>' . "\n";
			$out .= '        </specialSigns>' . "\n";
			$out .= '        <hasDynamicData>false</hasDynamicData>' . "\n";
			$out .= '        <hasHighValueData>true</hasHighValueData>' . "\n";
			$out .= '        <hasHighValueDataFromEuropeanCommissionList>false</hasHighValueDataFromEuropeanCommissionList>' . "\n";
			$out .= '        <hasResearchData>false</hasResearchData>' . "\n";
			$out .= '        <containsProtectedData>false</containsProtectedData>' . "\n";
			$out .= '      </resource>' . "\n";
		}
		return $out;
	}

	/**
	 * Stały 36-znakowy identyfikator zbioru. Nadawany raz; po pierwszym imporcie przez portal
	 * nie wolno go zmieniać, bo portal rozpoznaje po nim zbiór.
	 *
	 * @return string
	 */
	public static function extident_zbioru() {
		$zapisany = (string) Jawnosc_Cen_Plugin::ustawienie( 'zbior_extident', '' );
		if ( strlen( $zapisany ) === 36 ) {
			return $zapisany;
		}
		$nowy = self::guid();
		if ( function_exists( 'update_field' ) ) {
			update_field( 'zbior_extident', $nowy, Jawnosc_Cen_Plugin::MAGAZYN_USTAWIEN );
		}
		Jawnosc_Cen_Log::zapisz( 'Nadano extIdent zbioru: ' . $nowy . '. Od tej pory nie wolno go zmieniać.' );
		return $nowy;
	}

	/**
	 * @return string 36 znaków
	 */
	protected static function guid() {
		$bajty    = function_exists( 'random_bytes' ) ? random_bytes( 16 ) : openssl_random_pseudo_bytes( 16 );
		$bajty[6] = chr( ( ord( $bajty[6] ) & 0x0f ) | 0x40 );
		$bajty[8] = chr( ( ord( $bajty[8] ) & 0x3f ) | 0x80 );
		return vsprintf( '%s%s-%s-%s-%s-%s%s%s', str_split( bin2hex( $bajty ), 4 ) );
	}

	protected static function esc( $wartosc ) {
		return htmlspecialchars( (string) $wartosc, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
	}
}
