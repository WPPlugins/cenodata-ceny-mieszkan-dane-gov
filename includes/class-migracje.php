<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Przejścia danych między wersjami wtyczki.
 *
 * Wtyczka trzyma stan w kilku miejscach, które przeżywają aktualizację plików: wpisy
 * własnych typów treści, uprawnienia ról, pliki w katalogu wysyłek. Gdy zmienia się coś,
 * od czego te dane zależą — nazwa typu treści, nazwa pliku — sama podmiana plików nie
 * wystarcza. Bez przejścia istniejące inwestycje i lokale nie zniknęłyby z bazy, ale
 * przestałyby być widoczne w panelu, bo WordPress szuka ich po starej nazwie typu.
 *
 * Każde przejście wykonuje się raz, numer ostatniego wykonanego siedzi w opcji.
 */
class Jawnosc_Cen_Migracje {

	/** Numer najnowszego przejścia. Podbicie uruchamia wszystko powyżej zapisanego numeru. */
	const WERSJA = 4;

	/** Przedrostek kluczy definicji pol ACF — po nim poznajemy wlasne dane w `wp_options`. */
	const PRZEDROSTEK_KLUCZA = 'f_jc_';

	const OPCJA = 'jawnosc_cen_wersja_danych';

	public static function init() {
		// `init`, nie `admin_init`, i to jest różnica między poprawną aktualizacją a dobą
		// z pustym plikiem. Dzienną generację odpala WP-Cron przy ruchu na stronie, bez
		// panelu — gdyby przejście czekało na wejście do panelu, pierwsza generacja po
		// aktualizacji policzyłaby zero lokali, bo szukałaby ich pod nową nazwą typu,
		// a w bazie stałaby jeszcze stara. Plik wyszedłby pusty i portal by go pobrał.
		//
		// Kosztem jest odczyt jednej opcji (autoload) na żądanie. Po wykonaniu przejścia
		// funkcja wychodzi w pierwszej linii.
		add_action( 'init', [ __CLASS__, 'uruchom' ], 1 );
	}

	public static function uruchom() {
		$byla = get_option( self::OPCJA, false );

		if ( $byla === false ) {
			// Brak numeru wersji danych znaczy jedno z dwojga: albo wtyczka stoi tu pierwszy
			// raz, albo jest to instalacja sprzed 1.4.0, ktora numeru jeszcze nie zapisywala.
			// Rozstrzyga to obecnosc naszych wlasnych sladow w bazie. Na nowej instalacji nie
			// ma czego przenosic, a przejscia pracuja na nazwach w rodzaju `options_firma_nazwa`,
			// ktore moga nalezec do kogos innego — wiec nie wolno ich wtedy ruszac.
			if ( ! self::byla_wczesniejsza_instalacja() ) {
				// Stary plik logu przenosimy tak czy inaczej. Instalacja sprzed 1.4.0, ktora
				// nie zdazyla nic zapisac, nie ma w bazie zadnego sladu, a plik logu moze
				// miec. Kosztuje to jedno `file_exists`, nie zapytanie do bazy.
				Jawnosc_Cen_Log::przenies_stary();
				update_option( self::OPCJA, self::WERSJA, false );
				return;
			}
			$byla = 0;
		}

		$byla = (int) $byla;
		if ( $byla >= self::WERSJA ) {
			return;
		}

		if ( $byla < 1 ) {
			// 1.4.0: log dostal losowy przyrostek w nazwie, stary plik przenosimy.
			Jawnosc_Cen_Log::przenies_stary();
		}

		if ( $byla < 2 ) {
			// 1.4.0: typy tresci dostaly dluzszy przedrostek (`jc_` → `jawcen_`).
			self::przemianuj_typy();
		}

		if ( $byla < 3 ) {
			// 1.4.0: ustawienia przeniesione z domyslnego magazynu ACF (`options_*`)
			// do wlasnego (`jawnosc_cen_ustawienia_*`).
			self::przenies_ustawienia();
		}

		if ( $byla < 4 ) {
			// 1.4.0: pola wpisow dostaly przedrostek, wiec klucze meta trzeba przepisac.
			self::przemianuj_pola_wpisow();
		}

		update_option( self::OPCJA, self::WERSJA, false );
	}

	/**
	 * Zapisanie numeru wersji danych przy aktywacji na czystej instalacji.
	 *
	 * Dzieki temu pierwsze zadanie na `init` nie ma nic do roboty: nie oglada opcji
	 * o nazwach, ktore moga byc cudze, i nie przechodzi po wpisach.
	 */
	public static function przy_aktywacji() {
		if ( get_option( self::OPCJA, false ) !== false ) {
			return;
		}
		if ( self::byla_wczesniejsza_instalacja() ) {
			return;
		}
		update_option( self::OPCJA, self::WERSJA, false );
	}

	/**
	 * Czy w bazie sa slady wczesniejszej instalacji TEJ wtyczki.
	 *
	 * Kazdy sprawdzany slad musi byc nasz w sposob niewatpliwy. Nazwa pola ustawien sama
	 * z siebie nasza nie jest — `options_firma_nazwa` moze zalozyc kazda wtyczka z wlasna
	 * strona ustawien — dlatego przy ustawieniach patrzymy na odwolanie ACF, ktore trzyma
	 * klucz definicji pola, a nasze klucze maja wlasny przedrostek.
	 *
	 * Sladem nie jest przyrostek nazwy logu. Zaklada go pierwszy zapis do logu, a ten
	 * potrafi wypasc w tym samym zadaniu, w ktorym wtyczka staje tu pierwszy raz: sama
	 * aktywacja zapisuje do logu zalozenie `.htaccess` i nadanie uprawnien. Instalacja
	 * wygladala wtedy na starsza niz jest i pierwsze zadanie przechodzilo po opcjach,
	 * ktorych w bazie nie bylo. Slad musi mowic o danych, nie o tym, ze kod sie wykonal.
	 *
	 * @return bool
	 */
	protected static function byla_wczesniejsza_instalacja() {
		if ( get_option( 'jawnosc_cen_ostatnia_generacja', false ) !== false ) {
			return true;
		}

		foreach ( self::pola_ustawien() as $pole ) {
			if ( self::nasze_pole_ustawien( $pole ) ) {
				return true;
			}
		}

		$typy = [
			'jc_inwestycja',
			'jc_lokal',
			Jawnosc_Cen_Typy_Tresci::CPT_INWESTYCJA,
			Jawnosc_Cen_Typy_Tresci::CPT_LOKAL,
		];
		foreach ( $typy as $typ ) {
			if ( self::wpisy_typu( $typ, 1 ) !== [] ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Czy opcja `options_<pole>` pochodzi z naszej definicji pol.
	 *
	 * ACF zapisuje obok wartosci odwolanie `_options_<pole>` z kluczem definicji. Nasze
	 * klucze zaczynaja sie od `f_jc_`, wiec po tym poznajemy wlasne dane.
	 *
	 * @param string $pole
	 * @return bool
	 */
	protected static function nasze_pole_ustawien( $pole ) {
		$odwolanie = get_option( '_options_' . $pole, false );
		return is_string( $odwolanie ) && strpos( $odwolanie, self::PRZEDROSTEK_KLUCZA ) === 0;
	}

	/**
	 * Identyfikatory wpisow danego typu, bez zapytan wprost do bazy.
	 *
	 * @param string $typ
	 * @param int    $ile -1 oznacza wszystkie.
	 * @return int[]
	 */
	protected static function wpisy_typu( $typ, $ile = -1 ) {
		$wpisy = get_posts( [
			'post_type'        => $typ,
			'post_status'      => 'any',
			'numberposts'      => $ile,
			'fields'      => 'ids',
		] );

		$id = [];
		foreach ( (array) $wpisy as $wpis ) {
			if ( is_object( $wpis ) && isset( $wpis->ID ) ) {
				$id[] = (int) $wpis->ID;
			} elseif ( is_numeric( $wpis ) ) {
				$id[] = (int) $wpis;
			}
		}

		return $id;
	}

	/**
	 * Przepisanie `post_type` istniejących wpisów na nowe nazwy.
	 *
	 * Idzie przez `set_post_type()`, a nie `wp_update_post()`: tamta droga przepuszcza wpis
	 * przez pełną walidację i zaczepy, które przy starym, już niezarejestrowanym typie
	 * zachowują się różnie. `set_post_type()` zmienia sam typ i czyści pamięć podręczną.
	 *
	 * @return int Liczba przepisanych wpisów.
	 */
	protected static function przemianuj_typy() {
		$pary = [
			'jc_inwestycja' => Jawnosc_Cen_Typy_Tresci::CPT_INWESTYCJA,
			'jc_lokal'      => Jawnosc_Cen_Typy_Tresci::CPT_LOKAL,
		];

		$zmienionych = 0;
		foreach ( $pary as $stary => $nowy ) {
			if ( $stary === $nowy ) {
				continue;
			}
			// Zapytania wprost do bazy tu nie ma celowo: `set_post_type()` robi to samo przez
			// WordPressa, czysci pamiec podreczna wpisu i dziala na kazdym silniku bazy —
			// a zlaczenie w SQL-u pisanym recznie niekoniecznie.
			foreach ( self::wpisy_typu( $stary ) as $id ) {
				if ( function_exists( 'set_post_type' ) && set_post_type( $id, $nowy ) ) {
					$zmienionych++;
				}
			}
		}

		if ( $zmienionych > 0 ) {
			// Wpisy sa w pamieci podrecznej pod starym typem; bez czyszczenia panel
			// pokazywalby stan sprzed przepisania do konca tego zadania.
			if ( function_exists( 'wp_cache_flush' ) ) {
				wp_cache_flush();
			}
			Jawnosc_Cen_Log::zapisz( sprintf( 'Aktualizacja: przeniesiono %d wpisow na nowe nazwy typow tresci.', $zmienionych ) );
		}

		return $zmienionych;
	}

	/**
	 * Nazwy pól ustawień w wersji 1.3.2 — lista zamrożona celowo.
	 *
	 * Przejście opisuje stan z przeszłości, więc nie może pytać o nazwy bieżącej definicji
	 * pól: gdy ta się zmieni, przejście i tak ma przenieść to, co leży w bazie.
	 *
	 * @return string[]
	 */
	protected static function pola_ustawien() {
		return [
			'firma_nazwa',
			'firma_nip',
			'siedziba_wojewodztwo',
			'siedziba_powiat',
			'siedziba_gmina',
			'siedziba_miejscowosc',
			'siedziba_ulica',
			'siedziba_numer_nieruchomosci',
			'siedziba_numer_lokalu',
			'siedziba_kod_pocztowy',
			'sprzedaz_wojewodztwo',
			'sprzedaz_powiat',
			'sprzedaz_gmina',
			'sprzedaz_miejscowosc',
			'sprzedaz_ulica',
			'sprzedaz_numer_nieruchomosci',
			'sprzedaz_numer_lokalu',
			'sprzedaz_kod_pocztowy',
			'sprzedaz_dodatkowe_lokalizacje',
			'sprzedaz_sposob_kontaktu',
			'format_pliku',
			'email_powiadomien',
			'przerwij_przy_bledach',
			'strona_url',
			'zbior_url',
			'zbior_extident',
			'tabela_na_stronie',
		];
	}

	/**
	 * Przeniesienie ustawień pod własny przedrostek.
	 *
	 * ACF trzyma wartość pola i jej odwołanie do definicji w dwóch opcjach: `options_nazwa`
	 * i `_options_nazwa`. Obie muszą trafić pod nową nazwę, inaczej pole straci typ i ekran
	 * ustawień pokaże je jako zwykły tekst.
	 *
	 * @return int Liczba przeniesionych wartości.
	 */
	protected static function przenies_ustawienia() {
		$magazyn = Jawnosc_Cen_Plugin::MAGAZYN_USTAWIEN;
		$ile     = 0;

		foreach ( self::pola_ustawien() as $pole ) {
			// Nazwa pola nie dowodzi niczego: pod `options_firma_nazwa` moze lezec wartosc
			// cudzej wtyczki. Ruszamy tylko to, co ACF opisuje kluczem z naszej definicji.
			if ( ! self::nasze_pole_ustawien( $pole ) ) {
				continue;
			}

			$pary = [
				[ 'options_' . $pole, $magazyn . '_' . $pole ],
				[ '_options_' . $pole, '_' . $magazyn . '_' . $pole ],
			];
			foreach ( $pary as $para ) {
				list( $stara, $nowa ) = $para;
				$wartosc = get_option( $stara, null );
				if ( $wartosc === null ) {
					continue;
				}
				if ( get_option( $nowa, null ) === null ) {
					update_option( $nowa, $wartosc, false );
					$ile++;
				}
				delete_option( $stara );
			}
		}

		if ( $ile > 0 ) {
			Jawnosc_Cen_Log::zapisz( sprintf( 'Aktualizacja: przeniesiono %d wartosci ustawien pod wlasny przedrostek.', $ile ) );
		}

		return $ile;
	}

	/**
	 * Nazwy pól wpisów w wersji 1.3.2 — lista zamrożona, tak jak przy ustawieniach.
	 *
	 * @return string[]
	 */
	protected static function pola_wpisow() {
		return [
			'inw_wojewodztwo', 'inw_powiat', 'inw_gmina', 'inw_miejscowosc', 'inw_ulica',
			'inw_numer_nieruchomosci', 'inw_kod_pocztowy', 'inw_dlugosc_geograficzna',
			'inw_szerokosc_geograficzna', 'inw_prospekt', 'inw_prefiks_identyfikatora',
			'inw_rodzaj_domyslny', 'inw_raportuj',
			'rodzaj_nieruchomosci', 'identyfikator', 'identyfikator_nadpisz', 'kondygnacja',
			'pokoje', 'karta_lokalu', 'powierzchnia', 'cena_m2', 'cena_lokalu', 'cena_m2_od',
			'cena_lokalu_od', 'status_lokalu', 'raportuj',
		];
	}

	/**
	 * Przepisanie kluczy meta pól wpisów pod nowe, przedrostkowane nazwy.
	 *
	 * ACF trzyma każde pole w dwóch wierszach meta: wartość pod nazwą pola i odwołanie do
	 * definicji pod nazwą z podkreśleniem z przodu. Przepisujemy oba i tylko przy wpisach
	 * naszych typów treści — klucz w rodzaju `pokoje` może przy cudzym wpisie znaczyć
	 * cokolwiek i nie jest nasz.
	 *
	 * @return int Liczba przepisanych wierszy.
	 */
	protected static function przemianuj_pola_wpisow() {
		$mapa = [];
		foreach ( self::pola_wpisow() as $pole ) {
			$mapa[ $pole ]       = 'jawcen_' . $pole;
			$mapa[ '_' . $pole ] = '_jawcen_' . $pole;
		}

		$ile = 0;
		$typy = [ Jawnosc_Cen_Typy_Tresci::CPT_INWESTYCJA, Jawnosc_Cen_Typy_Tresci::CPT_LOKAL ];

		foreach ( $typy as $typ ) {
			foreach ( self::wpisy_typu( $typ ) as $id ) {
				foreach ( $mapa as $stary => $nowy ) {
					$wartosc = get_post_meta( $id, $stary, true );
					if ( $wartosc === '' || $wartosc === null ) {
						continue;
					}
					if ( get_post_meta( $id, $nowy, true ) === '' ) {
						update_post_meta( $id, $nowy, $wartosc );
					}
					delete_post_meta( $id, $stary );
					$ile++;
				}
			}
		}

		if ( $ile > 0 ) {
			Jawnosc_Cen_Log::zapisz( sprintf( 'Aktualizacja: przepisano %d wartosci pol wpisow na nowe nazwy.', $ile ) );
		}

		return $ile;
	}
}
