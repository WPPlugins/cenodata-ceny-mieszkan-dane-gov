<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Dane diagnostyczne do skopiowania — jeden blok tekstu, który klient wkleja w zgłoszeniu
 * na forum wsparcia albo w mailu, kiedy sam prosi o pomoc.
 *
 * Dlaczego to jest w ogóle potrzebne: zgłoszenie „nie działa mi plik" bez stanu instalacji
 * kosztuje trzy wymiany maili na ustalenie wersji, formatu, stanu reguł przepisywania i tego,
 * czy generacja kiedykolwiek się udała. Ten blok odpowiada na wszystkie te pytania naraz.
 *
 * ⚠ Wtyczka nie wysyła tego nigdzie i nie zapisuje. Blok powstaje na ekranie, na żądanie,
 * i wychodzi stąd wyłącznie wtedy, gdy człowiek sam go skopiuje i wklei. Odpytanie czyjegokolwiek
 * serwera w tle łamałoby punkt 7 wytycznych katalogu WordPressa (zakaz kontaktu z zewnętrznym
 * serwerem bez wyraźnej zgody) — i nie ma tu żadnego wywołania HTTP, żeby nie było o czym mówić.
 *
 * ⚠ Czego w bloku celowo NIE MA: NIP-u, adresów z grup A–C, żadnej ceny, żadnej kwoty
 * ze świadczeń i żadnego identyfikatora lokalu. Do rozpoznania awarii wystarczają liczby
 * i stany, a tamto jest własnością klienta. Blok wskazuje natomiast na konkretną witrynę —
 * przez jej publiczne adresy, bez których nie da się sprawdzić pliku zasilającego, oraz
 * przez nazwy plików w logu, bo nazwa pliku dziennego zawiera nazwę dostawcy. To jest
 * zamierzone: ktoś, kto prosi o pomoc, musi powiedzieć, czyja to instalacja.
 *
 * ⚠ Cała klasa jest bez WordPressa: wszystko wchodzi parametrem. Dzięki temu każdy stan bloku
 * da się sprawdzić testem, także taki, którego na żywej instalacji nie wywoła się na żądanie.
 * Wartości z bazy zbiera {@see Jawnosc_Cen_Admin_Page::sekcja_diagnostyki()}.
 */
class Jawnosc_Cen_Diagnostyka {

	/** Wstawiane tam, gdzie wartości nie ma — żeby w bloku nie było pustych dwukropków. */
	const BRAK = 'brak danych';

	/** Ile ostatnich wpisów z logu wchodzi do bloku. Pełny log jest na ekranie Raportowanie. */
	const MAX_LOGU = 10;

	/**
	 * Blok tekstu do skopiowania.
	 *
	 * @param array $s {
	 *     @type string $czas              Data i godzina złożenia bloku (z current_time()).
	 *     @type string $wersja_wtyczki
	 *     @type string $wersja_wp
	 *     @type string $wersja_php
	 *     @type bool   $zip               Czy rozszerzenie zip jest dostępne (potrzebne do XLSX).
	 *     @type bool   $acf               Czy ACF jest aktywne.
	 *     @type string $wersja_acf
	 *     @type bool   $multisite
	 *     @type string $permalinki        Struktura bezpośrednich odnośników ('' = proste).
	 *     @type string $format            Wybrany format pliku.
	 *     @type string $plik              Nazwa aktualnego pliku albo ''.
	 *     @type int    $rozmiar           Rozmiar pliku w bajtach.
	 *     @type string $modyfikacja       Data modyfikacji pliku.
	 *     @type array  $ostatnia          Opcja jawnosc_cen_ostatnia_generacja.
	 *     @type int    $plikow_dziennych
	 *     @type array  $czujka            Wynik Jawnosc_Cen_Czujka::biezacy_stan().
	 *     @type array  $braki             Wynik Jawnosc_Cen_Braki::stan().
	 *     @type array  $diagnostyka       Wynik Jawnosc_Cen_Public_Endpoint::diagnostyka().
	 *     @type array  $adresy            Etykieta => adres publiczny.
	 *     @type string $extident
	 *     @type string $zbior_url
	 *     @type int    $inwestycji        Opublikowane inwestycje.
	 *     @type int    $lokali            Opublikowane lokale.
	 *     @type string $najblizsza        Data najbliższej generacji albo ''.
	 *     @type bool   $cron_zalegly      Czy ten termin już minął (WP-Cron stoi).
	 *     @type array  $log               Wpisy z Jawnosc_Cen_Log::ostatnie(); brany jest ogon.
	 * }
	 * @return string
	 */
	public static function raport( array $s ) {
		$linie = [];
		// Opcja po generacji bywa czymkolwiek — to wartość z bazy, a nie z kodu. Raz sprowadzona
		// do tablicy, nie wysypie się przy odczycie klucza niżej.
		$ostatnia = is_array( $s['ostatnia'] ?? null ) ? $s['ostatnia'] : [];

		$linie[] = '=== Jawność cen mieszkań — dane diagnostyczne ===';
		$linie[] = 'Złożone: ' . self::tekst( $s, 'czas' );
		$linie[] = '';

		$linie[] = '[Środowisko]';
		$linie[] = 'Wtyczka: ' . self::tekst( $s, 'wersja_wtyczki' );
		$linie[] = 'WordPress: ' . self::tekst( $s, 'wersja_wp' );
		$linie[] = 'PHP: ' . self::tekst( $s, 'wersja_php' );
		$linie[] = 'Rozszerzenie zip: ' . ( ! empty( $s['zip'] ) ? 'jest' : 'BRAK — format XLSX nie zadziała' );
		$linie[] = 'ACF: ' . ( ! empty( $s['acf'] )
			? 'aktywne' . ( ! empty( $s['wersja_acf'] ) ? ', wersja ' . $s['wersja_acf'] : '' )
			: 'NIE JEST AKTYWNE — wtyczka nic nie rejestruje' );
		$linie[] = 'Multisite: ' . ( ! empty( $s['multisite'] ) ? 'tak' : 'nie' );
		// Pusta struktura odnośników to konkretne ustawienie WordPressa („proste"), a nie brak
		// danych — ale tylko wtedy, gdy wartość w ogóle przyszła. Bez tego rozróżnienia blok
		// twierdziłby „proste" także o instalacji, o której nic nie wiadomo.
		if ( ! array_key_exists( 'permalinki', $s ) ) {
			$linie[] = 'Bezpośrednie odnośniki: ' . self::BRAK;
		} else {
			$linie[] = 'Bezpośrednie odnośniki: ' . ( trim( (string) $s['permalinki'] ) !== ''
				? $s['permalinki']
				: 'proste — adresy przyjazne nie mogą działać' );
		}
		$linie[] = '';

		$linie[] = '[Plik z cenami]';
		$format  = trim( (string) ( $s['format'] ?? '' ) );
		$linie[] = 'Format: ' . ( $format !== '' ? strtoupper( $format ) : self::BRAK );
		$plik    = trim( (string) ( $s['plik'] ?? '' ) );
		$linie[] = 'Aktualny plik: ' . ( $plik !== '' ? $plik : 'jeszcze nie powstał' );
		if ( $plik !== '' ) {
			$linie[] = 'Rozmiar: ' . (int) ( $s['rozmiar'] ?? 0 ) . ' B';
			$linie[] = 'Ostatnia modyfikacja: ' . self::tekst( $s, 'modyfikacja' );
		}
		$linie[] = 'Plików dziennych w katalogu: ' . (int) ( $s['plikow_dziennych'] ?? 0 );
		$linie[] = 'Ostatnia generacja: ' . self::opis_generacji( $ostatnia );
		// Termin w przeszłości to nie drobiazg: WP-Cron odpala się przy ruchu na stronie,
		// więc zaległy termin znaczy, że zadanie stoi — a to najczęstsza przyczyna
		// nieaktualnego pliku w całej wtyczce. Musi być widać wprost, nie przez porównanie dat.
		$linie[] = 'Najbliższa generacja: ' . ( trim( (string) ( $s['najblizsza'] ?? '' ) ) !== ''
			? $s['najblizsza'] . ( ! empty( $s['cron_zalegly'] ) ? ' — TERMIN MINĄŁ, zadanie stoi' : '' )
			: 'NIE ZAPLANOWANA' );
		$linie[] = 'Czujka: ' . self::opis_czujki( (array) ( $s['czujka'] ?? [] ) );
		$linie[] = 'Kompletność: ' . self::opis_brakow( (array) ( $s['braki'] ?? [] ) );
		$linie[] = '';

		$linie[] = '[Adresy publiczne]';
		$linie[] = 'Stan reguł przepisywania: ' . self::opis_adresow( (array) ( $s['diagnostyka'] ?? [] ) );
		foreach ( (array) ( $s['adresy'] ?? [] ) as $etykieta => $adres ) {
			$linie[] = $etykieta . ': ' . $adres;
		}
		$linie[] = 'ExtIdent zbioru: ' . ( trim( (string) ( $s['extident'] ?? '' ) ) !== ''
			? $s['extident']
			: 'nie nadany — portal jeszcze nie pobrał pliku zasilającego' );
		$linie[] = 'Zbiór w portalu: ' . ( trim( (string) ( $s['zbior_url'] ?? '' ) ) !== ''
			? $s['zbior_url']
			: 'nie zgłoszony' );
		$linie[] = '';

		$linie[] = '[Dane w panelu]';
		$linie[] = 'Inwestycji opublikowanych: ' . (int) ( $s['inwestycji'] ?? 0 );
		$linie[] = 'Lokali opublikowanych: ' . (int) ( $s['lokali'] ?? 0 );
		// Liczba z ostatniej generacji, nie z zapytania po meta: ta sama informacja, a nie
		// kosztuje przelecenia wszystkich lokali przy każdym wejściu na ekran.
		$linie[] = 'Lokali poza plikiem przy ostatniej generacji: '
			. (int) ( $ostatnia['poza_plikiem'] ?? 0 );

		// Log zamiast listy błędów: opcja po generacji trzyma same liczby, a nie treść
		// komunikatów. Ogon logu mówi to samo, tylko prawdziwie — i pokazuje też, czy
		// generacja w ogóle próbowała się odpalić.
		$log = array_values( array_filter( (array) ( $s['log'] ?? [] ) ) );
		if ( $log ) {
			$linie[] = '';
			$linie[] = '[Ostatnie wpisy w logu]';
			foreach ( array_slice( $log, -self::MAX_LOGU ) as $wpis ) {
				$linie[] = '- ' . trim( (string) $wpis );
			}
		}

		return implode( "\n", $linie );
	}

	/**
	 * Czy blok opisuje instalację, w której coś na pewno nie działa.
	 *
	 * Używane na ekranie, żeby napisać wprost „tu jest co naprawiać", zamiast zostawiać
	 * klienta z blokiem tekstu i pytaniem, czy to już awaria.
	 *
	 * @param array $s Ten sam zestaw co w raport().
	 * @return array<int, string> Krótkie opisy problemów; pusta tablica, gdy nic nie wykryto.
	 */
	public static function problemy( array $s ) {
		$out = [];

		if ( empty( $s['acf'] ) ) {
			$out[] = 'ACF nie jest aktywne';
		}
		if ( empty( $s['zip'] ) && strtolower( (string) ( $s['format'] ?? '' ) ) === 'xlsx' ) {
			$out[] = 'wybrany format XLSX, a rozszerzenie zip jest niedostępne';
		}
		if ( trim( (string) ( $s['plik'] ?? '' ) ) === '' ) {
			$out[] = 'plik z cenami jeszcze nie powstał';
		}
		if ( trim( (string) ( $s['najblizsza'] ?? '' ) ) === '' ) {
			$out[] = 'dzienne zadanie nie jest zaplanowane';
		} elseif ( ! empty( $s['cron_zalegly'] ) ) {
			$out[] = 'termin dziennego zadania minął, czyli WP-Cron nie odpala';
		}
		if ( ! empty( $s['czujka']['nieodswiezony'] ) ) {
			$out[] = 'plik jest nieaktualny';
		}
		if ( ! empty( $s['braki']['niekompletny'] ) ) {
			$out[] = 'plik jest niekompletny';
		}
		$stan = (string) ( $s['diagnostyka']['stan'] ?? '' );
		if ( $stan !== '' && $stan !== 'ok' ) {
			$out[] = 'adresy publiczne wymagają uwagi';
		}

		return $out;
	}

	// -------------------- drobne --------------------

	/**
	 * @param array  $s
	 * @param string $klucz
	 * @return string
	 */
	protected static function tekst( array $s, $klucz ) {
		$v = trim( (string) ( $s[ $klucz ] ?? '' ) );
		return $v !== '' ? $v : self::BRAK;
	}

	/**
	 * @param mixed $ostatnia Opcja jawnosc_cen_ostatnia_generacja.
	 * @return string
	 */
	protected static function opis_generacji( $ostatnia ) {
		if ( ! is_array( $ostatnia ) || empty( $ostatnia['czas'] ) ) {
			return 'nigdy';
		}
		return sprintf(
			'%s — %d rekord(ów), %d pominiętych, %d błędów, %d uwag',
			$ostatnia['czas'],
			(int) ( $ostatnia['rekordow'] ?? 0 ),
			(int) ( $ostatnia['pominietych'] ?? 0 ),
			(int) ( $ostatnia['bledow'] ?? 0 ),
			(int) ( $ostatnia['ostrzezen'] ?? 0 )
		);
	}

	/**
	 * Czujka ma własne nazwy pól — `nieodswiezony`, `wiek_godzin`, `powod`. Nie sprowadzam ich
	 * do wspólnego kształtu z brakami, bo to są dwie różne rzeczy: czujka mówi o wieku pliku,
	 * braki o jego treści, i w zgłoszeniu trzeba je rozróżnić.
	 *
	 * @param array $stan Wynik Jawnosc_Cen_Czujka::biezacy_stan().
	 * @return string
	 */
	protected static function opis_czujki( array $stan ) {
		if ( empty( $stan ) ) {
			return self::BRAK;
		}
		$wiek = isset( $stan['wiek_godzin'] ) && $stan['wiek_godzin'] !== null
			? ' (wiek pliku: ' . (int) $stan['wiek_godzin'] . ' godz.)'
			: '';
		if ( empty( $stan['nieodswiezony'] ) ) {
			return 'plik odświeżany na czas' . $wiek;
		}
		$powod = trim( (string) ( $stan['powod'] ?? '' ) );
		return 'PLIK NIEAKTUALNY' . ( $powod !== '' ? ' — ' . $powod : '' ) . $wiek;
	}

	/**
	 * @param array $stan Wynik Jawnosc_Cen_Braki::stan().
	 * @return string
	 */
	protected static function opis_brakow( array $stan ) {
		if ( empty( $stan ) ) {
			return self::BRAK;
		}
		if ( empty( $stan['niekompletny'] ) ) {
			return 'wszystkie lokale w pliku';
		}
		$opis = trim( (string) ( $stan['opis'] ?? '' ) );
		return 'PLIK NIEKOMPLETNY' . ( $opis !== '' ? ' — ' . $opis : '' );
	}

	/**
	 * @param array $d Wynik Jawnosc_Cen_Public_Endpoint::diagnostyka().
	 * @return string
	 */
	protected static function opis_adresow( array $d ) {
		$stan = (string) ( $d['stan'] ?? '' );
		if ( $stan === 'ok' ) {
			return 'wszystkie ' . (int) ( $d['regul_wszystkich'] ?? 0 ) . ' reguły zapisane';
		}
		if ( $stan === 'proste_adresy' ) {
			return 'bezpośrednie odnośniki ustawione na „proste" — zgłaszaj adresy REST';
		}
		if ( $stan === '' ) {
			return self::BRAK;
		}
		return sprintf(
			'brakuje %d z %d reguł (zalecany wariant: %s)',
			(int) ( $d['regul_brakuje'] ?? 0 ),
			(int) ( $d['regul_wszystkich'] ?? 0 ),
			(string) ( $d['zalecany_wariant'] ?? '?' )
		);
	}
}
