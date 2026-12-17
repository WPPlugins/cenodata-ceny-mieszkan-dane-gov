<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Import cennika: z wierszy arkusza robi plan zmian, a z planu — zapis.
 *
 * Trzy zasady, na których to stoi:
 *
 * 1. **Pusta komórka nic nie zmienia.** Zmieniane są wyłącznie te pola, których kolumny są
 *    w pliku i mają wartość. Dzięki temu trzykolumnowy cennik z samymi cenami nie wyczyści
 *    statusów ani powierzchni, a plik eksportu wczytuje się tą samą drogą.
 * 2. **Nic nie zapisuje się przed potwierdzeniem.** Najpierw powstaje plan, który mówi
 *    co do wiersza, co się stanie i dlaczego; zapis jest osobnym krokiem.
 * 3. **Zapis idzie przez {@see Jawnosc_Cen_Zapis_Lokalu}**, czyli tą samą drogą co panel.
 *    Inaczej import zmieniałby ceny, nie zostawiając wpisu w historii — przy obowiązku
 *    z art. 19a to nie jest usterka wygody, tylko brak wymaganych danych.
 *
 * Czego ten import **nie** robi: nie wczytuje pozycji z grup F, G i H (pomieszczenia
 * przynależne, prawa, świadczenia). Plik eksportu powtarza dla nich wiersz lokalu, więc
 * takie wiersze są rozpoznawane i pomijane z podaniem powodu, a nie czytane jako kolejne
 * lokale. Powód jest merytoryczny: skoro pusta komórka nic nie zmienia, to brak wiersza
 * pozycji nie może znaczyć „skasuj pozycję" — a przy wczytywaniu pozycji trzeba by umieć
 * jedno i drugie. To osobne zadanie, nie dopisek do tego.
 */
class Jawnosc_Cen_Import {

	const STAN_NOWY      = 'nowy';
	const STAN_ZMIANA    = 'zmiana';
	const STAN_BEZ_ZMIAN = 'bez-zmian';
	const STAN_ODRZUCONY = 'odrzucony';
	const STAN_POMINIETY = 'pominiety';

	/**
	 * Kolumny, które import rozumie.
	 *
	 * Pól E4 i E6 („data i czas, od których obowiązuje cena") świadomie tu nie ma: wtyczka
	 * wylicza je sama przy zmianie kwoty. Gdyby dało się je wczytać z pliku, dałoby się też
	 * wpisać datę wcześniejszą niż faktyczna zmiana — a to jest dokładnie ta dana, na którą
	 * patrzy się przy sporze o cenę.
	 *
	 * @return array[]
	 */
	public static function kolumny() {
		return [
			'identyfikator' => [
				'etykieta' => 'Identyfikator lokalu',
				'pole'     => null,
				'typ'      => 'tekst',
				'aliasy'   => [ 'identyfikator', 'identyfikator lokalu', 'id', 'id lokalu', 'symbol', 'lokal', 'numer lokalu', 'nr lokalu', 'mieszkanie' ],
				'pole_mapy' => 'lokal_identyfikator',
			],
			'inwestycja' => [
				'etykieta' => 'Inwestycja',
				'pole'     => null,
				'typ'      => 'tekst',
				'aliasy'   => [ 'inwestycja', 'projekt', 'przedsiewziecie', 'etap', 'budynek' ],
			],
			'rodzaj' => [
				'etykieta' => 'Rodzaj nieruchomości',
				'pole'     => 'jawcen_rodzaj_nieruchomosci',
				'typ'      => 'rodzaj',
				'aliasy'   => [ 'rodzaj', 'rodzaj nieruchomosci', 'typ', 'typ nieruchomosci' ],
				'pole_mapy' => 'lokal_rodzaj',
			],
			'powierzchnia' => [
				'etykieta' => 'Powierzchnia',
				'pole'     => 'jawcen_powierzchnia',
				'typ'      => 'kwota',
				'aliasy'   => [ 'powierzchnia', 'powierzchnia uzytkowa', 'metraz', 'pum', 'pu', 'm2', 'powierzchnia m2' ],
			],
			'cena_m2' => [
				'etykieta' => 'Cena za m²',
				'pole'     => 'jawcen_cena_m2',
				'typ'      => 'kwota',
				'aliasy'   => [ 'cena za m2', 'cena m2', 'cena 1 m2', 'cena za metr', 'cena jednostkowa', 'stawka za m2' ],
				'pole_mapy' => 'lokal_cena_m2',
			],
			'cena' => [
				'etykieta' => 'Cena lokalu',
				'pole'     => 'jawcen_cena_lokalu',
				'typ'      => 'kwota',
				'aliasy'   => [ 'cena', 'cena lokalu', 'cena calkowita', 'wartosc', 'cena ofertowa' ],
				'pole_mapy' => 'lokal_cena',
			],
			'status' => [
				'etykieta' => 'Status',
				'pole'     => 'jawcen_status_lokalu',
				'typ'      => 'status',
				'aliasy'   => [ 'status', 'status lokalu', 'dostepnosc', 'stan' ],
			],
			'kondygnacja' => [
				'etykieta' => 'Kondygnacja',
				'pole'     => 'jawcen_kondygnacja',
				'typ'      => 'tekst',
				'aliasy'   => [ 'kondygnacja', 'pietro', 'poziom' ],
			],
			'pokoje' => [
				'etykieta' => 'Liczba pokoi',
				'pole'     => 'jawcen_pokoje',
				'typ'      => 'tekst',
				'aliasy'   => [ 'pokoje', 'liczba pokoi', 'ilosc pokoi', 'pokoi' ],
			],
		];
	}

	/** Kolumny, których wartość trafia do pola lokalu. */
	public static function kolumny_zapisywane() {
		return array_filter( self::kolumny(), static function ( $k ) {
			return ! empty( $k['pole'] );
		} );
	}

	// -------------------- wzór pliku --------------------

	/**
	 * Kolumny wzoru, w kolejności, w jakiej je wypisujemy.
	 *
	 * Wzór i import muszą mówić tym samym językiem: plik pobrany przyciskiem „pobierz dzisiejszy
	 * cennik" ma wczytać się z powrotem bez ani jednego nierozpoznanego nagłówka — na tym stoi
	 * cały obieg pobierz → popraw w Excelu → wczytaj. Dlatego nagłówki i wartości bierzemy
	 * z definicji kolumn wyżej, a nie z osobnej listy wpisanej w ekranie panelu: taka lista
	 * rozjeżdża się po pierwszej zmianie etykiety i **nikt tego nie widzi**, bo alias starej
	 * nazwy dalej działa, więc plik nadal się wczytuje.
	 */
	const KOLUMNY_WZORU = [ 'identyfikator', 'powierzchnia', 'cena_m2', 'cena', 'status', 'kondygnacja', 'pokoje' ];

	/** @return string[] */
	public static function naglowki_wzoru() {
		$kolumny = self::kolumny();
		return array_map( static function ( $klucz ) use ( $kolumny ) {
			return (string) $kolumny[ $klucz ]['etykieta'];
		}, self::KOLUMNY_WZORU );
	}

	/**
	 * Jeden wiersz wzoru, z lokalu w postaci zwracanej przez {@see istniejace_lokale()}.
	 *
	 * @param array $lokal
	 * @return string[]
	 */
	public static function wiersz_wzoru( array $lokal ) {
		$kolumny  = self::kolumny();
		$wartosci = (array) ( $lokal['wartosci'] ?? [] );
		$wiersz   = [];

		foreach ( self::KOLUMNY_WZORU as $klucz ) {
			if ( $klucz === 'identyfikator' ) {
				$id       = (string) ( $lokal['klucze'][0] ?? '' );
				$wiersz[] = $id !== '' ? $id : (string) ( $lokal['tytul'] ?? '' );
				continue;
			}
			$wartosc  = $wartosci[ $klucz ] ?? '';
			$wiersz[] = ( $kolumny[ $klucz ]['typ'] ?? '' ) === 'kwota'
				? self::kwota_wzoru( $wartosc )
				: (string) $wartosc;
		}

		return $wiersz;
	}

	/**
	 * Kwota tak, jak czyta ją polski Excel: przecinek dziesiętny, dwa miejsca.
	 *
	 * @param float|string|null $wartosc
	 * @return string
	 */
	public static function kwota_wzoru( $wartosc ) {
		if ( $wartosc === null || $wartosc === '' ) {
			return '';
		}
		return str_replace( '.', ',', (string) round( (float) $wartosc, 2 ) );
	}

	// -------------------- nagłówki --------------------

	/**
	 * Dopasowanie nagłówków z pliku do kolumn, które import rozumie.
	 *
	 * Dopasowanie jest **dokładne** po sprowadzeniu do wspólnej postaci (małe litery, bez
	 * ogonków, bez znaków przestankowych). Celowo nie zgadujemy po fragmencie nazwy: „Cena"
	 * i „Cena za m2" różnią się jednym słowem, a pomylenie ich zmienia ceny wszystkich lokali.
	 * Nagłówki, których nie znamy, są wypisane na ekranie — widać, co zostało pominięte.
	 *
	 * @param string[] $naglowki
	 * @return array{mapa: array<int,string>, nierozpoznane: string[], zdublowane: string[]}
	 */
	public static function dopasuj_naglowki( array $naglowki ) {
		$slownik = [];
		foreach ( self::kolumny() as $klucz => $kolumna ) {
			foreach ( (array) $kolumna['aliasy'] as $alias ) {
				$slownik[ self::klucz_naglowka( $alias ) ] = $klucz;
			}
			// Pełna nazwa kolumny z załącznika — dzięki temu plik wyeksportowany przez wtyczkę
			// wczytuje się bez zmieniania czegokolwiek w nagłówkach.
			if ( ! empty( $kolumna['pole_mapy'] ) ) {
				$pole = Jawnosc_Cen_Pola::pole( $kolumna['pole_mapy'] );
				if ( $pole && ! empty( $pole['kolumna'] ) ) {
					$slownik[ self::klucz_naglowka( $pole['kolumna'] ) ] = $klucz;
				}
			}
		}

		// Kolumny załącznika, których import nie rusza: dane firmy, dane inwestycji, pozycje
		// z grup F, G i H. Trzymamy je osobno, bo w pliku eksportu jest ich czterdzieści kilka
		// i wypisane jako „nierozpoznane" wyglądałyby na usterkę, a są normalną częścią pliku.
		$zalacznika = [];
		foreach ( Jawnosc_Cen_Pola::kolumny() as $kolumna ) {
			$zalacznika[ self::klucz_naglowka( $kolumna ) ] = true;
		}

		$mapa           = [];
		$nierozpoznane  = [];
		$poza_zakresem  = [];
		$zdublowane     = [];
		$uzyte          = [];

		foreach ( $naglowki as $index => $naglowek ) {
			$klucz_naglowka = self::klucz_naglowka( $naglowek );
			$klucz          = $slownik[ $klucz_naglowka ] ?? null;
			if ( $klucz === null ) {
				if ( trim( (string) $naglowek ) === '' ) {
					continue;
				}
				if ( isset( $zalacznika[ $klucz_naglowka ] ) ) {
					$poza_zakresem[] = (string) $naglowek;
				} else {
					$nierozpoznane[] = (string) $naglowek;
				}
				continue;
			}
			if ( isset( $uzyte[ $klucz ] ) ) {
				// Plik eksportu ma cztery kolumny „Identyfikator lokalu…" (E2, F5, G4, H4).
				// Bierzemy pierwszą; pozostałe to odwołania pozycji do lokalu, nie druga cena.
				$zdublowane[] = (string) $naglowek;
				continue;
			}
			$uzyte[ $klucz ]  = true;
			$mapa[ (int) $index ] = $klucz;
		}

		return [
			'mapa'          => $mapa,
			'nierozpoznane' => $nierozpoznane,
			'poza_zakresem' => $poza_zakresem,
			'zdublowane'    => $zdublowane,
		];
	}

	/**
	 * @param string $naglowek
	 * @return string
	 */
	public static function klucz_naglowka( $naglowek ) {
		$t = (string) $naglowek;
		$t = str_replace( [ '²', '³', "\xC2\xA0" ], [ '2', '3', ' ' ], $t );
		if ( function_exists( 'remove_accents' ) ) {
			$t = remove_accents( $t );
		}
		$t = strtolower( $t );
		$t = preg_replace( '/[^a-z0-9]+/', ' ', $t );
		return trim( (string) preg_replace( '/\s+/', ' ', $t ) );
	}

	// -------------------- wartości --------------------

	/**
	 * Kwota z komórki arkusza.
	 *
	 * Rozdzielenie separatora dziesiętnego od tysięcznego idzie po tym, który znak stoi dalej:
	 * w „1.234,56" przecinek jest po kropce, więc to on oddziela grosze; w „1,234.56" odwrotnie.
	 * Zgadywanie po ustawieniach serwera dałoby różny wynik dla tego samego pliku na dwóch
	 * witrynach, a pomyłka tysiąckrotnie zmienia cenę.
	 *
	 * @param mixed $wartosc
	 * @return float|null null, gdy to nie jest liczba
	 */
	public static function kwota( $wartosc ) {
		$t = trim( (string) $wartosc );
		if ( $t === '' ) {
			return null;
		}

		$t = str_replace( [ "\xC2\xA0", ' ', "\t" ], '', $t );

		// Modyfikator „u" wymaga poprawnego UTF-8, a komórka może nim nie być: plik w Windows-1250
		// na hoście bez iconv i bez mbstring zostaje nieprzekonwertowany (świadomie — lepiej
		// oddać go bez zmian niż przerwać import). preg_replace zwraca wtedy null.
		//
		// Wynik był i tak odrzucany jako nie-liczba, więc ceny to nie psuło. Powód poprawki jest
		// inny: null szedł dalej do str_replace i strrpos, czyli na każdej takiej komórce
		// zostawiał w logu ostrzeżenie o przekazaniu null, a w PHP 9 będzie to błąd krytyczny.
		$bez_jednostek = preg_replace( '/(zł|zl|pln|m2|m²|szt\.?)/iu', '', $t );
		if ( is_string( $bez_jednostek ) ) {
			$t = $bez_jednostek;
		}

		$t = str_replace( [ '−', '–' ], '-', $t );

		$kropka   = strrpos( $t, '.' );
		$przecinek = strrpos( $t, ',' );

		if ( $kropka !== false && $przecinek !== false ) {
			if ( $przecinek > $kropka ) {
				$t = str_replace( '.', '', $t );
				$t = str_replace( ',', '.', $t );
			} else {
				$t = str_replace( ',', '', $t );
			}
		} elseif ( $przecinek !== false ) {
			$t = str_replace( ',', '.', $t );
		}

		if ( ! preg_match( '/^-?\d+(\.\d+)?$/', $t ) ) {
			return null;
		}
		return (float) $t;
	}

	/**
	 * Status lokalu sprowadzony do jednej z trzech wartości z panelu.
	 *
	 * @param mixed $wartosc
	 * @return string pusty ciąg, gdy wartości nie da się rozpoznać
	 */
	public static function status( $wartosc ) {
		$t = self::klucz_naglowka( $wartosc );
		if ( $t === '' ) {
			return '';
		}
		if ( strpos( $t, 'sprzedan' ) !== false ) {
			return 'sprzedany';
		}
		if ( strpos( $t, 'rezerw' ) !== false ) {
			return 'zarezerwowany';
		}
		if ( strpos( $t, 'sprzedaz' ) !== false || strpos( $t, 'woln' ) !== false
			|| strpos( $t, 'dostep' ) !== false || strpos( $t, 'ofert' ) !== false ) {
			return 'w sprzedaży';
		}
		return '';
	}

	/**
	 * @param mixed $wartosc
	 * @return string pusty ciąg, gdy wartości nie da się rozpoznać
	 */
	public static function rodzaj( $wartosc ) {
		$t = self::klucz_naglowka( $wartosc );
		if ( $t === '' ) {
			return '';
		}
		if ( strpos( $t, 'dom' ) !== false ) {
			return 'dom jednorodzinny';
		}
		if ( strpos( $t, 'lokal' ) !== false || strpos( $t, 'mieszkan' ) !== false ) {
			return 'lokal mieszkalny';
		}
		return '';
	}

	// -------------------- plan --------------------

	/**
	 * Co się stanie po zatwierdzeniu — wiersz po wierszu, bez zapisywania czegokolwiek.
	 *
	 * @param array  $arkusz     Wynik {@see Jawnosc_Cen_Arkusz::wczytaj()}.
	 * @param array  $istniejace Lista lokali: [ 'post_id', 'klucze' => string[], 'wartosci' => [kolumna => wartość] ].
	 * @param string $inwestycja Nazwa inwestycji wybranej na ekranie importu. Jeżeli plik ma
	 *                           kolumnę „Inwestycja", wiersze z inną nazwą są odrzucane —
	 *                           to jedyna ochrona przed wgraniem cennika nie tego projektu.
	 * @return array
	 */
	public static function plan( array $arkusz, array $istniejace, $inwestycja = '' ) {
		$naglowki  = (array) ( $arkusz['naglowki'] ?? [] );
		$dopasowane = self::dopasuj_naglowki( $naglowki );
		$mapa      = $dopasowane['mapa'];
		$kolumny   = self::kolumny();

		$indeks = self::indeks_istniejacych( $istniejace );

		$wiersze     = [];
		$widziane    = [];
		$podsumowanie = [
			self::STAN_NOWY      => 0,
			self::STAN_ZMIANA    => 0,
			self::STAN_BEZ_ZMIAN => 0,
			self::STAN_ODRZUCONY => 0,
			self::STAN_POMINIETY => 0,
		];

		$ma_identyfikator = in_array( 'identyfikator', $mapa, true );

		foreach ( (array) ( $arkusz['wiersze'] ?? [] ) as $wiersz ) {
			$pozycja = self::wiersz( $wiersz, $mapa, $kolumny, $indeks, $widziane, $ma_identyfikator, $inwestycja );

			if ( $pozycja['stan'] !== self::STAN_ODRZUCONY && $pozycja['identyfikator'] !== '' ) {
				$widziane[ self::klucz_naglowka( $pozycja['identyfikator'] ) ] = [
					'numer'    => $pozycja['numer'],
					'wartosci' => $pozycja['wartosci'],
				];
			}

			$podsumowanie[ $pozycja['stan'] ]++;
			$wiersze[] = $pozycja;
		}

		return [
			'kolumny'       => $mapa,
			'etykiety'      => array_map( static function ( $k ) use ( $kolumny ) {
				return $kolumny[ $k ]['etykieta'];
			}, $mapa ),
			'nierozpoznane' => $dopasowane['nierozpoznane'],
			'poza_zakresem' => $dopasowane['poza_zakresem'],
			'zdublowane'    => $dopasowane['zdublowane'],
			'wiersze'       => $wiersze,
			'podsumowanie'  => $podsumowanie,
			'uwagi'         => (array) ( $arkusz['uwagi'] ?? [] ),
			'format'        => (string) ( $arkusz['format'] ?? '' ),
		];
	}

	/**
	 * Jeden wiersz pliku.
	 *
	 * @param array $wiersz
	 * @param array $mapa
	 * @param array $kolumny
	 * @param array $indeks
	 * @param array $widziane
	 * @param bool   $ma_identyfikator
	 * @param string $inwestycja
	 * @return array
	 */
	protected static function wiersz( array $wiersz, array $mapa, array $kolumny, array $indeks, array $widziane, $ma_identyfikator, $inwestycja = '' ) {
		$numer   = (int) ( $wiersz['numer'] ?? 0 );
		$komorki = (array) ( $wiersz['komorki'] ?? [] );

		$pozycja = [
			'numer'         => $numer,
			'identyfikator' => '',
			'stan'          => self::STAN_ODRZUCONY,
			'post_id'       => 0,
			'wartosci'      => [],
			'zmiany'        => [],
			'uwagi'         => [],
			'powod'         => '',
		];

		if ( ! $ma_identyfikator ) {
			$pozycja['powod'] = 'w pliku nie ma kolumny z identyfikatorem lokalu';
			return $pozycja;
		}

		// --- odczyt komórek ---
		foreach ( $mapa as $index => $klucz ) {
			// Odkażamy w miejscu odczytu, a nie dopiero przy zapisie: plan importu ląduje
			// w transiencie i jest z niego odtwarzany na ekranie podglądu, więc do transienta
			// nie ma po co trafiać surowa treść komórki z cudzego arkusza.
			$surowa = sanitize_text_field( (string) ( $komorki[ $index ] ?? '' ) );
			if ( $surowa === '' ) {
				continue; // pusta komórka niczego nie zmienia
			}

			if ( $klucz === 'identyfikator' ) {
				$pozycja['identyfikator'] = $surowa;
				continue;
			}
			if ( $klucz === 'inwestycja' ) {
				$pozycja['wartosci']['inwestycja'] = $surowa;
				continue;
			}

			switch ( $kolumny[ $klucz ]['typ'] ) {
				case 'kwota':
					$liczba = self::kwota( $surowa );
					if ( $liczba === null ) {
						$pozycja['powod'] = sprintf(
							'kolumna „%s": „%s" to nie jest liczba',
							$kolumny[ $klucz ]['etykieta'],
							$surowa
						);
						return $pozycja;
					}
					// Ujemną kwotę wyłapie też walidator przy generacji, ale wtedy jest już
					// zapisana: widzi ją tabela cen na stronie, a lokal wypada z pliku dla
					// portalu i zostaje po nim samo ostrzeżenie o brakach. Tutaj kosztuje
					// jeden odrzucony wiersz i od razu wiadomo, która komórka jest do poprawy.
					if ( $liczba < 0 ) {
						$pozycja['powod'] = sprintf(
							'kolumna „%s": wartość nie może być ujemna („%s")',
							$kolumny[ $klucz ]['etykieta'],
							$surowa
						);
						return $pozycja;
					}
					$pozycja['wartosci'][ $klucz ] = $liczba;
					break;

				case 'status':
					$status = self::status( $surowa );
					if ( $status === '' ) {
						$pozycja['uwagi'][] = sprintf( 'nieznany status „%s" — pole zostaje bez zmian', $surowa );
						break;
					}
					$pozycja['wartosci'][ $klucz ] = $status;
					break;

				case 'rodzaj':
					$rodzaj = self::rodzaj( $surowa );
					if ( $rodzaj === '' ) {
						$pozycja['uwagi'][] = sprintf( 'nieznany rodzaj „%s" — pole zostaje bez zmian', $surowa );
						break;
					}
					$pozycja['wartosci'][ $klucz ] = $rodzaj;
					break;

				default:
					$pozycja['wartosci'][ $klucz ] = $surowa;
			}
		}

		if ( $pozycja['identyfikator'] === '' ) {
			$pozycja['powod'] = 'pusty identyfikator lokalu';
			return $pozycja;
		}

		// Cennik nie tej inwestycji co wybrana — lepiej odrzucić wiersz, niż zmienić ceny
		// lokali o tych samych oznaczeniach w innym projekcie.
		$z_pliku = (string) ( $pozycja['wartosci']['inwestycja'] ?? '' );
		if ( $z_pliku !== '' && $inwestycja !== ''
			&& self::klucz_naglowka( $z_pliku ) !== self::klucz_naglowka( $inwestycja ) ) {
			$pozycja['powod'] = sprintf( 'wiersz dotyczy innej inwestycji („%s")', $z_pliku );
			return $pozycja;
		}

		// --- ten sam lokal drugi raz w pliku ---
		$klucz_id = self::klucz_naglowka( $pozycja['identyfikator'] );
		if ( isset( $widziane[ $klucz_id ] ) ) {
			if ( $widziane[ $klucz_id ]['wartosci'] == $pozycja['wartosci'] ) { // phpcs:ignore WordPress.PHP.StrictComparisons.LooseComparison -- porównujemy wartości, nie typy: „12" z CSV i 12.0 z XLSX to ta sama cena
				$pozycja['stan']  = self::STAN_POMINIETY;
				$pozycja['powod'] = sprintf(
					'ten sam lokal co w wierszu %d — w pliku eksportu tak wyglądają pozycje przynależne',
					$widziane[ $klucz_id ]['numer']
				);
				return $pozycja;
			}
			$pozycja['powod'] = sprintf(
				'identyfikator powtarza się z wiersza %d, ale z innymi danymi',
				$widziane[ $klucz_id ]['numer']
			);
			return $pozycja;
		}

		// --- dopasowanie do lokalu w bazie ---
		$trafienia = $indeks[ $klucz_id ] ?? [];
		if ( count( $trafienia ) > 1 ) {
			$pozycja['powod'] = 'ten identyfikator pasuje do więcej niż jednego lokalu w panelu';
			return $pozycja;
		}

		$do_zapisu = array_diff_key( $pozycja['wartosci'], [ 'inwestycja' => true ] );

		if ( ! $trafienia ) {
			$pozycja['stan'] = self::STAN_NOWY;
			return $pozycja;
		}

		$lokal              = $trafienia[0];
		$pozycja['post_id'] = (int) $lokal['post_id'];

		foreach ( $do_zapisu as $klucz => $nowa ) {
			$stara = $lokal['wartosci'][ $klucz ] ?? null;
			if ( ! self::rozni_sie( $stara, $nowa ) ) {
				continue;
			}
			$pozycja['zmiany'][ $klucz ] = [ $stara, $nowa ];
		}

		$pozycja['stan'] = $pozycja['zmiany'] ? self::STAN_ZMIANA : self::STAN_BEZ_ZMIAN;
		return $pozycja;
	}

	/**
	 * Lokale po kluczach, pod którymi można je znaleźć: stały identyfikator (pole E2),
	 * zawartość pola „identyfikator" i tytuł wpisu.
	 *
	 * Trzy klucze, a nie sam identyfikator, z konkretnego powodu: przy pierwszym imporcie
	 * nowy lokal dostaje identyfikator z prefiksem inwestycji, więc plik z „A1" przestałby
	 * pasować do lokalu zapisanego jako „OP1-A1" i każdy kolejny import zakładałby duplikaty.
	 *
	 * @param array $istniejace
	 * @return array<string, array[]>
	 */
	protected static function indeks_istniejacych( array $istniejace ) {
		$indeks = [];
		foreach ( $istniejace as $lokal ) {
			foreach ( (array) ( $lokal['klucze'] ?? [] ) as $klucz ) {
				$k = self::klucz_naglowka( $klucz );
				if ( $k === '' ) {
					continue;
				}
				if ( ! isset( $indeks[ $k ] ) ) {
					$indeks[ $k ] = [];
				}
				// Ten sam lokal pod kilkoma kluczami to nie jest dwuznaczność.
				foreach ( $indeks[ $k ] as $juz ) {
					if ( (int) $juz['post_id'] === (int) $lokal['post_id'] ) {
						continue 2;
					}
				}
				$indeks[ $k ][] = $lokal;
			}
		}
		return $indeks;
	}

	/**
	 * @param mixed $stara
	 * @param mixed $nowa
	 * @return bool
	 */
	protected static function rozni_sie( $stara, $nowa ) {
		if ( is_float( $nowa ) || is_int( $nowa ) ) {
			if ( $stara === null || $stara === '' ) {
				return true;
			}
			// Grosz to najmniejsza różnica, która ma znaczenie w pliku dla portalu.
			return abs( (float) $stara - (float) $nowa ) > 0.0049;
		}
		return trim( (string) $stara ) !== trim( (string) $nowa );
	}

	// -------------------- odczyt stanu i zapis (WordPress) --------------------

	/**
	 * Lokale danej inwestycji w postaci, której oczekuje {@see self::plan()}.
	 *
	 * @param int $inwestycja_id
	 * @return array[]
	 */
	public static function istniejace_lokale( $inwestycja_id ) {
		$posty = get_posts( [
			'post_type'      => Jawnosc_Cen_Typy_Tresci::CPT_LOKAL,
			'posts_per_page' => -1,
			'post_status'    => [ 'publish', 'draft', 'pending' ],
			'orderby'        => 'title',
			'order'          => 'ASC',
			// Zapytanie po meta jest tu nieuniknione: przypisanie lokalu do inwestycji siedzi
			// w polu ACF, czyli w postmeta. Taksonomia, którą podpowiada analizator, zmieniłaby
			// model danych wtyczki i to, co klient widzi w panelu. Zapytanie idzie tylko
			// w panelu, raz na import, po jednym kluczu i liczbie — nie na froncie w pętli.
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- relacja lokal→inwestycja jest polem ACF; zapytanie wyłącznie w panelu
			'meta_query'     => [ [
				'key'   => Jawnosc_Cen_Typy_Tresci::META_INWESTYCJA,
				'value' => (int) $inwestycja_id,
			] ],
		] );

		$out = [];
		foreach ( $posty as $post ) {
			$out[] = [
				'post_id'  => (int) $post->ID,
				'tytul'    => (string) $post->post_title,
				'klucze'   => [
					(string) get_post_meta( $post->ID, Jawnosc_Cen_Identyfikator::META, true ),
					(string) get_field( 'jawcen_identyfikator', $post->ID ),
					(string) $post->post_title,
				],
				'wartosci' => [
					'rodzaj'       => (string) get_field( 'jawcen_rodzaj_nieruchomosci', $post->ID ),
					'powierzchnia' => Jawnosc_Cen_Rekordy::na_liczbe( get_field( 'jawcen_powierzchnia', $post->ID ) ),
					'cena_m2'      => Jawnosc_Cen_Rekordy::na_liczbe( get_field( 'jawcen_cena_m2', $post->ID ) ),
					'cena'         => Jawnosc_Cen_Rekordy::na_liczbe( get_field( 'jawcen_cena_lokalu', $post->ID ) ),
					'status'       => (string) get_field( 'jawcen_status_lokalu', $post->ID ),
					'kondygnacja'  => (string) get_field( 'jawcen_kondygnacja', $post->ID ),
					'pokoje'       => (string) get_field( 'jawcen_pokoje', $post->ID ),
				],
			];
		}
		return $out;
	}

	/**
	 * Zapis planu. Dotykane są tylko wiersze oznaczone jako nowy lokal albo zmiana.
	 *
	 * @param array $plan
	 * @param int   $inwestycja_id
	 * @return array{zapisane: int, utworzone: int, bledy: string[]}
	 */
	public static function zastosuj( array $plan, $inwestycja_id ) {
		$kolumny   = self::kolumny();
		$zapisane  = 0;
		$utworzone = 0;
		$bledy     = [];

		foreach ( (array) ( $plan['wiersze'] ?? [] ) as $wiersz ) {
			$stan = (string) ( $wiersz['stan'] ?? '' );

			if ( $stan === self::STAN_ZMIANA ) {
				$pola = [];
				foreach ( (array) $wiersz['zmiany'] as $klucz => $para ) {
					if ( empty( $kolumny[ $klucz ]['pole'] ) ) {
						continue;
					}
					$pola[ $kolumny[ $klucz ]['pole'] ] = $para[1];
				}
				if ( $pola ) {
					Jawnosc_Cen_Zapis_Lokalu::zapisz( (int) $wiersz['post_id'], $pola, 'import' );
					$zapisane++;
				}
				continue;
			}

			if ( $stan !== self::STAN_NOWY ) {
				continue;
			}

			$pola = [];
			foreach ( (array) $wiersz['wartosci'] as $klucz => $wartosc ) {
				if ( empty( $kolumny[ $klucz ]['pole'] ) ) {
					continue;
				}
				$pola[ $kolumny[ $klucz ]['pole'] ] = $wartosc;
			}

			$wynik = Jawnosc_Cen_Zapis_Lokalu::utworz(
				(int) $inwestycja_id,
				(string) $wiersz['identyfikator'],
				$pola,
				'import'
			);

			if ( is_wp_error( $wynik ) ) {
				$bledy[] = sprintf(
					'wiersz %d (%s): %s',
					(int) $wiersz['numer'],
					(string) $wiersz['identyfikator'],
					$wynik->get_error_message()
				);
				continue;
			}
			$utworzone++;
		}

		Jawnosc_Cen_Log::zapisz( sprintf(
			'Import cennika: zmieniono %d lokal(i), dodano %d, błędów %d.',
			$zapisane,
			$utworzone,
			count( $bledy )
		) );

		return [ 'zapisane' => $zapisane, 'utworzone' => $utworzone, 'bledy' => $bledy ];
	}
}
