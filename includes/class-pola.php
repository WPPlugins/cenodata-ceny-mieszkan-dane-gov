<?php
/**
 * Mapa 48 pól załącznika do rozporządzenia Ministra Cyfryzacji z dnia 10 listopada 2026 r.
 * w sprawie struktury danych zawartych w informacjach dotyczących sprzedaży lokali
 * mieszkalnych i domów jednorodzinnych (Dz.U. 2026 poz. 1489).
 *
 * PLIK GENEROWANY — nie edytować ręcznie.
 * Źródła (pobrane 2026-11-24):
 *   - nazwy i kolejność kolumn: wzorcowy dokument elektroniczny MC w formacie CSV
 *     https://cms.dane.gov.pl/documents/289/ceny-ofertowe-mieszkan-dewelopera-nazwafirmy-YYYY-MM-DD.csv.csv
 *   - nazwy elementów XML / kluczy JSON: wzorcowe dokumenty MC w formatach XML i JSON
 *     https://cms.dane.gov.pl/documents/292/ceny-ofertowe-mieszkan-dewelopera-nazwafirmy-YYYY-MM-DD.xml.xml
 *     https://cms.dane.gov.pl/documents/290/ceny-ofertowe-mieszkan-dewelopera-nazwafirmy-YYYY-MM-DD.json
 *   - wymagalność i typy danych: tekst załącznika do rozporządzenia
 *     https://api.sejm.gov.pl/eli/acts/DU/2026/1489/text.pdf
 *   Strona MC z wzorcami: https://dane.gov.pl/pl/knowledgebase/useful-materials/wzorcowe-dokumenty-elektroniczne-suzace-do-realizacji-obowiazkow-deweloperow-mieszkaniowych-11112026
 *
 * Wygenerowano skryptem narzedzia/gen-map.js — jest w repozytorium projektu, nie w paczce.
 *
 * Klucze pozycji mapy:
 *   id        — oznaczenie pola w załączniku (grupa + numer w grupie), np. "E2"
 *   grupa     — litera grupy A–H
 *   slug      — nasz wewnętrzny klucz w zbudowanym rekordzie
 *   kolumna   — nazwa kolumny w formatach tabelarycznych (XLSX, CSV)
 *   xml       — nazwa elementu XML i klucza JSON
 *   typ       — text | nip | postcode | amount | datetime | coord
 *   wymagane  — true: "wymagane"; false: "warunkowe"
 *   zrodlo    — poziom danych, który dostarcza wartość
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class Jawnosc_Cen_Pola {

	/**
	 * Nazwa elementu głównego w XML — odczytana z wzorcowego dokumentu MC.
	 *
	 * Uwaga: wzorce MC nie mówią tu tego samego co JSON. W XML element główny to
	 * <oferty>, a w JSON klucz najwyższego poziomu to "oferty_sprzedazy". Dlatego są to
	 * dwie stałe, a nie jedna — jedna nazwa dla obu formatów gubiła tę różnicę.
	 */
	const KOLEKCJA_XML = 'oferty';

	/** Klucz najwyższego poziomu w JSON — odczytany z wzorcowego dokumentu MC. */
	const KOLEKCJA_JSON = 'oferty_sprzedazy';

	/** Nazwa elementu jednego rekordu w formacie XML — z wzorca MC. */
	const REKORD = 'oferta_sprzedazy';

	/** Przestrzeń nazw XML użyta we wzorcowym dokumencie MC. */
	const XMLNS = 'urn:otwarte-dane:harvester:1.13';

	/**
	 * Znak, którym w formatach tabelarycznych oznacza się brak wartości.
	 * Wzorcowe dokumenty MC (XLSX, CSV) wpisują w niewypełnione pola warunkowe "X".
	 */
	const BRAK_WARTOSCI = 'X';

	/** Dopuszczalne wartości pola E1 (rodzaj nieruchomości) — zamknięta lista z załącznika. */
	const RODZAJE_NIERUCHOMOSCI = [ 'lokal mieszkalny', 'dom jednorodzinny' ];

	/** Format daty i czasu z załącznika: RRRR-MM-DD GG:MM:SS. */
	const FORMAT_DATY = 'Y-m-d H:i:s';

	/** @var array[]|null */
	protected static $mapa = null;

	/**
	 * Pełna mapa 48 pól, w kolejności z załącznika.
	 *
	 * @return array[]
	 */
	public static function mapa() {
		if ( self::$mapa === null ) {
			self::$mapa = [
				[ 'id' => 'A1', 'grupa' => 'A', 'slug' => 'firma_nazwa', 'typ' => 'text', 'wymagane' => true, 'zrodlo' => 'firma',
				  'kolumna' => 'Firma',
				  'xml' => 'dane_identyfikacyjne_firma_nazwa' ],
				[ 'id' => 'A2', 'grupa' => 'A', 'slug' => 'firma_nip', 'typ' => 'nip', 'wymagane' => true, 'zrodlo' => 'firma',
				  'kolumna' => 'Numer identyfikacji podatkowej (NIP)',
				  'xml' => 'dane_identyfikacyjne_firma_nip' ],
				[ 'id' => 'B1', 'grupa' => 'B', 'slug' => 'siedziba_wojewodztwo', 'typ' => 'text', 'wymagane' => true, 'zrodlo' => 'firma',
				  'kolumna' => 'Województwo adresu siedziby albo głównego miejsca wykonywania działalności gospodarczej',
				  'xml' => 'adres_siedziby_firmy_wojewodztwo' ],
				[ 'id' => 'B2', 'grupa' => 'B', 'slug' => 'siedziba_powiat', 'typ' => 'text', 'wymagane' => true, 'zrodlo' => 'firma',
				  'kolumna' => 'Powiat adresu siedziby albo głównego miejsca wykonywania działalności gospodarczej',
				  'xml' => 'adres_siedziby_firmy_powiat' ],
				[ 'id' => 'B3', 'grupa' => 'B', 'slug' => 'siedziba_gmina', 'typ' => 'text', 'wymagane' => true, 'zrodlo' => 'firma',
				  'kolumna' => 'Gmina adresu siedziby albo głównego miejsca wykonywania działalności gospodarczej',
				  'xml' => 'adres_siedziby_firmy_gmina' ],
				[ 'id' => 'B4', 'grupa' => 'B', 'slug' => 'siedziba_miejscowosc', 'typ' => 'text', 'wymagane' => true, 'zrodlo' => 'firma',
				  'kolumna' => 'Miejscowość adresu siedziby albo głównego miejsca wykonywania działalności gospodarczej',
				  'xml' => 'adres_siedziby_firmy_miejscowosc' ],
				[ 'id' => 'B5', 'grupa' => 'B', 'slug' => 'siedziba_ulica', 'typ' => 'text', 'wymagane' => false, 'zrodlo' => 'firma',
				  'kolumna' => 'Ulica adresu siedziby albo głównego miejsca wykonywania działalności gospodarczej',
				  'xml' => 'adres_siedziby_firmy_ulica' ],
				[ 'id' => 'B6', 'grupa' => 'B', 'slug' => 'siedziba_numer_nieruchomosci', 'typ' => 'text', 'wymagane' => true, 'zrodlo' => 'firma',
				  'kolumna' => 'Numer nieruchomości adresu siedziby albo głównego miejsca wykonywania działalności gospodarczej',
				  'xml' => 'adres_siedziby_firmy_numer_nieruchomosci' ],
				[ 'id' => 'B7', 'grupa' => 'B', 'slug' => 'siedziba_numer_lokalu', 'typ' => 'text', 'wymagane' => false, 'zrodlo' => 'firma',
				  'kolumna' => 'Numer lokalu adresu siedziby albo głównego miejsca wykonywania działalności gospodarczej',
				  'xml' => 'adres_siedziby_firmy_numer_lokalu' ],
				[ 'id' => 'B8', 'grupa' => 'B', 'slug' => 'siedziba_kod_pocztowy', 'typ' => 'postcode', 'wymagane' => true, 'zrodlo' => 'firma',
				  'kolumna' => 'Kod pocztowy adresu siedziby albo głównego miejsca wykonywania działalności gospodarczej',
				  'xml' => 'adres_siedziby_firmy_kod_pocztowy' ],
				[ 'id' => 'C1', 'grupa' => 'C', 'slug' => 'sprzedaz_wojewodztwo', 'typ' => 'text', 'wymagane' => true, 'zrodlo' => 'firma',
				  'kolumna' => 'Województwo adresu lokalu, w którym jest prowadzona sprzedaż',
				  'xml' => 'adres_lokalu_sprzedazy_wojewodztwo' ],
				[ 'id' => 'C2', 'grupa' => 'C', 'slug' => 'sprzedaz_powiat', 'typ' => 'text', 'wymagane' => true, 'zrodlo' => 'firma',
				  'kolumna' => 'Powiat adresu lokalu, w którym jest prowadzona sprzedaż',
				  'xml' => 'adres_lokalu_sprzedazy_powiat' ],
				[ 'id' => 'C3', 'grupa' => 'C', 'slug' => 'sprzedaz_gmina', 'typ' => 'text', 'wymagane' => true, 'zrodlo' => 'firma',
				  'kolumna' => 'Gmina adresu lokalu, w którym jest prowadzona sprzedaż',
				  'xml' => 'adres_lokalu_sprzedazy_gmina' ],
				[ 'id' => 'C4', 'grupa' => 'C', 'slug' => 'sprzedaz_miejscowosc', 'typ' => 'text', 'wymagane' => true, 'zrodlo' => 'firma',
				  'kolumna' => 'Miejscowość adresu lokalu, w którym jest prowadzona sprzedaż',
				  'xml' => 'adres_lokalu_sprzedazy_miejscowosc' ],
				[ 'id' => 'C5', 'grupa' => 'C', 'slug' => 'sprzedaz_ulica', 'typ' => 'text', 'wymagane' => false, 'zrodlo' => 'firma',
				  'kolumna' => 'Ulica adresu lokalu, w którym jest prowadzona sprzedaż',
				  'xml' => 'adres_lokalu_sprzedazy_ulica' ],
				[ 'id' => 'C6', 'grupa' => 'C', 'slug' => 'sprzedaz_numer_nieruchomosci', 'typ' => 'text', 'wymagane' => true, 'zrodlo' => 'firma',
				  'kolumna' => 'Numer nieruchomości adresu lokalu, w którym jest prowadzona sprzedaż',
				  'xml' => 'adres_lokalu_sprzedazy_numer_nieruchomosci' ],
				[ 'id' => 'C7', 'grupa' => 'C', 'slug' => 'sprzedaz_numer_lokalu', 'typ' => 'text', 'wymagane' => false, 'zrodlo' => 'firma',
				  'kolumna' => 'Numer lokalu adresu lokalu, w którym jest prowadzona sprzedaż',
				  'xml' => 'adres_lokalu_sprzedazy_numer_lokalu' ],
				[ 'id' => 'C8', 'grupa' => 'C', 'slug' => 'sprzedaz_kod_pocztowy', 'typ' => 'postcode', 'wymagane' => true, 'zrodlo' => 'firma',
				  'kolumna' => 'Kod pocztowy adresu lokalu, w którym jest prowadzona sprzedaż',
				  'xml' => 'adres_lokalu_sprzedazy_kod_pocztowy' ],
				[ 'id' => 'C9', 'grupa' => 'C', 'slug' => 'sprzedaz_dodatkowe_lokalizacje', 'typ' => 'text', 'wymagane' => false, 'zrodlo' => 'firma',
				  'kolumna' => 'Dodatkowe lokalizacje, w których jest prowadzona sprzedaż',
				  'xml' => 'adres_lokalu_sprzedazy_dodatkowe_lokalizacje' ],
				[ 'id' => 'C10', 'grupa' => 'C', 'slug' => 'sprzedaz_sposob_kontaktu', 'typ' => 'text', 'wymagane' => true, 'zrodlo' => 'firma',
				  'kolumna' => 'Sposób kontaktu nabywcy z podmiotem obowiązanym',
				  'xml' => 'adres_lokalu_sprzedazy_sposob_kontaktu' ],
				[ 'id' => 'D1', 'grupa' => 'D', 'slug' => 'inwestycja_wojewodztwo', 'typ' => 'text', 'wymagane' => true, 'zrodlo' => 'inwestycja',
				  'kolumna' => 'Województwo lokalizacji przedsięwzięcia deweloperskiego lub zadania inwestycyjnego',
				  'xml' => 'lokalizacja_przedsiewziecia_wojewodztwo' ],
				[ 'id' => 'D2', 'grupa' => 'D', 'slug' => 'inwestycja_powiat', 'typ' => 'text', 'wymagane' => true, 'zrodlo' => 'inwestycja',
				  'kolumna' => 'Powiat lokalizacji przedsięwzięcia deweloperskiego lub zadania inwestycyjnego',
				  'xml' => 'lokalizacja_przedsiewziecia_powiat' ],
				[ 'id' => 'D3', 'grupa' => 'D', 'slug' => 'inwestycja_gmina', 'typ' => 'text', 'wymagane' => true, 'zrodlo' => 'inwestycja',
				  'kolumna' => 'Gmina lokalizacji przedsięwzięcia deweloperskiego lub zadania inwestycyjnego',
				  'xml' => 'lokalizacja_przedsiewziecia_gmina' ],
				[ 'id' => 'D4', 'grupa' => 'D', 'slug' => 'inwestycja_miejscowosc', 'typ' => 'text', 'wymagane' => true, 'zrodlo' => 'inwestycja',
				  'kolumna' => 'Miejscowość lokalizacji przedsięwzięcia deweloperskiego lub zadania inwestycyjnego',
				  'xml' => 'lokalizacja_przedsiewziecia_miejscowosc' ],
				[ 'id' => 'D5', 'grupa' => 'D', 'slug' => 'inwestycja_ulica', 'typ' => 'text', 'wymagane' => false, 'zrodlo' => 'inwestycja',
				  'kolumna' => 'Ulica lokalizacji przedsięwzięcia deweloperskiego lub zadania inwestycyjnego',
				  'xml' => 'lokalizacja_przedsiewziecia_ulica' ],
				[ 'id' => 'D6', 'grupa' => 'D', 'slug' => 'inwestycja_numer_nieruchomosci', 'typ' => 'text', 'wymagane' => false, 'zrodlo' => 'inwestycja',
				  'kolumna' => 'Numer nieruchomości lokalizacji przedsięwzięcia deweloperskiego lub zadania inwestycyjnego',
				  'xml' => 'lokalizacja_przedsiewziecia_numer_nieruchomosci' ],
				[ 'id' => 'D7', 'grupa' => 'D', 'slug' => 'inwestycja_kod_pocztowy', 'typ' => 'postcode', 'wymagane' => true, 'zrodlo' => 'inwestycja',
				  'kolumna' => 'Kod pocztowy lokalizacji przedsięwzięcia deweloperskiego lub zadania inwestycyjnego',
				  'xml' => 'lokalizacja_przedsiewziecia_kod_pocztowy' ],
				[ 'id' => 'D8', 'grupa' => 'D', 'slug' => 'inwestycja_dlugosc_geograficzna', 'typ' => 'coord', 'wymagane' => true, 'zrodlo' => 'inwestycja',
				  'kolumna' => 'Długość geograficzna punktu określającego lokalizację przestrzenną przedsięwzięcia deweloperskiego lub zadania inwestycyjnego',
				  'xml' => 'lokalizacja_przedsiewziecia_dlugosc_geograficzna' ],
				[ 'id' => 'D9', 'grupa' => 'D', 'slug' => 'inwestycja_szerokosc_geograficzna', 'typ' => 'coord', 'wymagane' => true, 'zrodlo' => 'inwestycja',
				  'kolumna' => 'Szerokość geograficzna punktu określającego lokalizację przestrzenną przedsięwzięcia deweloperskiego lub zadania inwestycyjnego',
				  'xml' => 'lokalizacja_przedsiewziecia_szerokosc_geograficzna' ],
				[ 'id' => 'E1', 'grupa' => 'E', 'slug' => 'lokal_rodzaj', 'typ' => 'text', 'wymagane' => true, 'zrodlo' => 'lokal',
				  'kolumna' => 'Rodzaj nieruchomości',
				  'xml' => 'dane_lokalu_rodzaj_nieruchomosci' ],
				[ 'id' => 'E2', 'grupa' => 'E', 'slug' => 'lokal_identyfikator', 'typ' => 'text', 'wymagane' => true, 'zrodlo' => 'lokal',
				  'kolumna' => 'Identyfikator lokalu mieszkalnego albo domu jednorodzinnego',
				  'xml' => 'dane_lokalu_identyfikator_lokalu' ],
				[ 'id' => 'E3', 'grupa' => 'E', 'slug' => 'lokal_cena_m2', 'typ' => 'amount', 'wymagane' => true, 'zrodlo' => 'lokal',
				  'kolumna' => 'Cena 1 m2 powierzchni użytkowej lokalu mieszkalnego albo domu jednorodzinnego',
				  'xml' => 'dane_lokalu_cena_m2_powierzchni' ],
				[ 'id' => 'E4', 'grupa' => 'E', 'slug' => 'lokal_cena_m2_od', 'typ' => 'datetime', 'wymagane' => true, 'zrodlo' => 'lokal',
				  'kolumna' => 'Data i czas, od których obowiązuje cena 1 m2 powierzchni użytkowej lokalu mieszkalnego albo domu jednorodzinnego',
				  'xml' => 'dane_lokalu_dataczas_obowiazywania_ceny_m2_powierzchni' ],
				[ 'id' => 'E5', 'grupa' => 'E', 'slug' => 'lokal_cena', 'typ' => 'amount', 'wymagane' => true, 'zrodlo' => 'lokal',
				  'kolumna' => 'Cena lokalu mieszkalnego albo domu jednorodzinnego lub ich części będących przedmiotem umowy',
				  'xml' => 'dane_lokalu_cena_lokalu_lub_czesci' ],
				[ 'id' => 'E6', 'grupa' => 'E', 'slug' => 'lokal_cena_od', 'typ' => 'datetime', 'wymagane' => true, 'zrodlo' => 'lokal',
				  'kolumna' => 'Data i czas, od których obowiązuje cena lokalu mieszkalnego albo domu jednorodzinnego lub ich części',
				  'xml' => 'dane_lokalu_dataczas_obowiazywania_ceny_lokalu_lub_czesci' ],
				[ 'id' => 'F1', 'grupa' => 'F', 'slug' => 'pom_rodzaj', 'typ' => 'text', 'wymagane' => false, 'zrodlo' => 'pomieszczenie',
				  'kolumna' => 'Rodzaj pomieszczenia przynależnego, o którym mowa w art. 2 ust. 4 ustawy z dnia 24 czerwca 1994 r. o własności lokali',
				  'xml' => 'pomieszczenia_przynalezne_rodzaj_pomieszczen' ],
				[ 'id' => 'F2', 'grupa' => 'F', 'slug' => 'pom_identyfikator', 'typ' => 'text', 'wymagane' => false, 'zrodlo' => 'pomieszczenie',
				  'kolumna' => 'Identyfikator pomieszczenia przynależnego, o którym mowa w art. 2 ust. 4 ustawy z dnia 24 czerwca 1994 r. o własności lokali',
				  'xml' => 'pomieszczenia_przynalezne_identyfikator_pomieszczenia' ],
				[ 'id' => 'F3', 'grupa' => 'F', 'slug' => 'pom_cena', 'typ' => 'amount', 'wymagane' => false, 'zrodlo' => 'pomieszczenie',
				  'kolumna' => 'Cena pomieszczenia przynależnego, o którym mowa w art. 2 ust. 4 ustawy z dnia 24 czerwca 1994 r. o własności lokali',
				  'xml' => 'pomieszczenia_przynalezne_wyszczegolnienie_cen' ],
				[ 'id' => 'F4', 'grupa' => 'F', 'slug' => 'pom_cena_od', 'typ' => 'datetime', 'wymagane' => false, 'zrodlo' => 'pomieszczenie',
				  'kolumna' => 'Data i czas, od których obowiązuje cena pomieszczenia przynależnego, o którym mowa w art. 2 ust. 4 ustawy z dnia 24 czerwca 1994 r. o własności lokali',
				  'xml' => 'pomieszczenia_przynalezne_dataczas_obowiazywania_cen' ],
				[ 'id' => 'F5', 'grupa' => 'F', 'slug' => 'pom_lokal_identyfikator', 'typ' => 'text', 'wymagane' => false, 'zrodlo' => 'pomieszczenie',
				  'kolumna' => 'Identyfikator lokalu mieszkalnego albo domu jednorodzinnego dla pomieszczenia przynależnego',
				  'xml' => 'pomieszczenia_przynalezne_identyfikator_powiazanego_lokalu' ],
				[ 'id' => 'G1', 'grupa' => 'G', 'slug' => 'prawo_wyszczegolnienie', 'typ' => 'text', 'wymagane' => false, 'zrodlo' => 'prawo',
				  'kolumna' => 'Wyszczególnienie praw niezbędnych do korzystania z lokalu mieszkalnego albo domu jednorodzinnego',
				  'xml' => 'prawa_niezbedne_wyszczegolnienie_praw' ],
				[ 'id' => 'G2', 'grupa' => 'G', 'slug' => 'prawo_wartosc', 'typ' => 'amount', 'wymagane' => false, 'zrodlo' => 'prawo',
				  'kolumna' => 'Wartość praw niezbędnych do korzystania z lokalu mieszkalnego albo domu jednorodzinnego',
				  'xml' => 'prawa_niezbedne_wartosc_praw' ],
				[ 'id' => 'G3', 'grupa' => 'G', 'slug' => 'prawo_wartosc_od', 'typ' => 'datetime', 'wymagane' => false, 'zrodlo' => 'prawo',
				  'kolumna' => 'Data i czas, od których obowiązuje wartość praw niezbędnych do korzystania z lokalu mieszkalnego albo domu jednorodzinnego',
				  'xml' => 'prawa_niezbedne_dataczas_obowiazywania_praw' ],
				[ 'id' => 'G4', 'grupa' => 'G', 'slug' => 'prawo_lokal_identyfikator', 'typ' => 'text', 'wymagane' => false, 'zrodlo' => 'prawo',
				  'kolumna' => 'Identyfikator lokalu mieszkalnego albo domu jednorodzinnego dla prawa niezbędnego',
				  'xml' => 'prawa_niezbedne_identyfikator_powiazanego_lokalu' ],
				[ 'id' => 'H1', 'grupa' => 'H', 'slug' => 'swiadczenie_rodzaj', 'typ' => 'text', 'wymagane' => false, 'zrodlo' => 'swiadczenie',
				  'kolumna' => 'Wyszczególnienie rodzaju innego świadczenia pieniężnego, które nabywca jest zobowiązany spełnić na rzecz podmiotu obowiązanego w wykonaniu umowy przenoszącej własność',
				  'xml' => 'inne_swiadczenia_pieniezne_wyszczegolnienie_rodzaju_swiadczenia' ],
				[ 'id' => 'H2', 'grupa' => 'H', 'slug' => 'swiadczenie_wartosc', 'typ' => 'amount', 'wymagane' => false, 'zrodlo' => 'swiadczenie',
				  'kolumna' => 'Wartość innego świadczenia pieniężnego, które nabywca jest zobowiązany spełnić na rzecz podmiotu obowiązanego w wykonaniu umowy przenoszącej własność',
				  'xml' => 'inne_swiadczenia_pieniezne_wartosc_innego_swiadczenia' ],
				[ 'id' => 'H3', 'grupa' => 'H', 'slug' => 'swiadczenie_wartosc_od', 'typ' => 'datetime', 'wymagane' => false, 'zrodlo' => 'swiadczenie',
				  'kolumna' => 'Data i czas, od których obowiązuje wartość innego świadczenia pieniężnego, które nabywca jest zobowiązany spełnić na rzecz podmiotu obowiązanego w wykonaniu umowy przenoszącej własność',
				  'xml' => 'inne_swiadczenia_pieniezne_dataczas_obowiazywania_wartosci' ],
				[ 'id' => 'H4', 'grupa' => 'H', 'slug' => 'swiadczenie_lokal_identyfikator', 'typ' => 'text', 'wymagane' => false, 'zrodlo' => 'swiadczenie',
				  'kolumna' => 'Identyfikator lokalu mieszkalnego albo domu jednorodzinnego dla innego świadczenia',
				  'xml' => 'inne_swiadczenia_pieniezne_identyfikator_powiazanego_lokalu' ],
			];
		}
		return self::$mapa;
	}

	/**
	 * Nazwy kolumn w kolejności — nagłówek dla formatów tabelarycznych.
	 *
	 * @return string[]
	 */
	public static function kolumny() {
		return wp_list_pluck( self::mapa(), 'kolumna' );
	}

	/**
	 * Nasze klucze w kolejności z załącznika.
	 *
	 * @return string[]
	 */
	public static function slugi() {
		return wp_list_pluck( self::mapa(), 'slug' );
	}

	/**
	 * Pozycja mapy po naszym kluczu.
	 *
	 * @param string $slug
	 * @return array|null
	 */
	public static function pole( $slug ) {
		foreach ( self::mapa() as $pole ) {
			if ( $pole['slug'] === $slug ) {
				return $pole;
			}
		}
		return null;
	}

	/**
	 * Pozycje mapy należące do jednej grupy A–H.
	 *
	 * @param string $grupa
	 * @return array[]
	 */
	public static function grupa( $grupa ) {
		return array_values( array_filter( self::mapa(), function ( $pole ) use ( $grupa ) {
			return $pole['grupa'] === $grupa;
		} ) );
	}

	/**
	 * Rekord z wszystkimi 48 kluczami ustawionymi na null — szkielet do wypełnienia.
	 *
	 * @return array
	 */
	public static function pusty_rekord() {
		return array_fill_keys( self::slugi(), null );
	}
}
