<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Publiczne adresy dla portalu dane.gov.pl.
 *
 * Plik z cenami:
 *   1) bezpośrednio z uploads — najkrótsza droga, bez PHP,
 *   2) /jawnosc-cen/ceny — działa też wtedy, gdy zmieni się format albo nazwa pliku,
 *   3) /wp-json/jawnosc-cen/v1/ceny — to samo przez REST.
 *
 * Plik zasilający:
 *   /jawnosc-cen/zbior.xml  albo  /wp-json/jawnosc-cen/v1/zbior.xml
 *
 * Harvester portalu ma dostawać odpowiedź 200 bez przekierowań, dlatego:
 *   - żądanie obsługujemy na `template_redirect` z priorytetem 0, czyli przed kanonicznym
 *     przekierowaniem WordPressa (ono wisi na tym samym haku z priorytetem 10),
 *   - dla naszych adresów wyłączamy `redirect_canonical`,
 *   - zdejmujemy stan 404, który WordPress nadaje zapytaniu bez wpisów,
 *   - pilnujemy, żeby reguły adresów naprawdę były zapisane w bazie.
 *
 * Ta ostatnia rzecz jest najważniejsza i nieoczywista. `add_rewrite_rule()` dokłada regułę tylko
 * do zestawu trzymanego w pamięci na czas żądania; WordPress dopasowuje adresy do zestawu
 * zapisanego w opcji `rewrite_rules`, a ten odświeża się dopiero przy przebudowie reguł.
 * Jeżeli wtyczka trafi na stronę bez uruchomienia haka aktywacji — przez skopiowanie plików,
 * migrację, przywrócenie kopii zapasowej albo wgranie przez FTP — to jej adresy odpowiadają 404
 * albo, gdy strona ma podstronę o zbliżonym adresie, przekierowaniem 301 na tę podstronę.
 * Dlatego wtyczka sprawdza przy każdym żądaniu, czy jej reguły są w opcji, i sama je przebudowuje,
 * gdy ich nie ma.
 */
class Jawnosc_Cen_Public_Endpoint {

	const QUERY_VAR = 'jawnosc_cen_plik';
	const REST_NS   = 'jawnosc-cen/v1';

	/** Podbijane, gdy zmieni się zestaw reguł — wymusza jednorazową przebudowę po aktualizacji. */
	const WERSJA_REGUL = '1';

	const OPCJA_WERSJI_REGUL = 'jawnosc_cen_wersja_regul';

	/** Blokada przed przebudową reguł w kółko, gdy coś ją uparcie wywraca. */
	const BLOKADA_PRZEBUDOWY = 'jawnosc_cen_blokada_przebudowy';

	/**
	 * Tryb awaryjny: wtyczka nie może działać, bo brakuje ACF.
	 *
	 * Rejestrujemy mimo to własne adresy i odpowiadamy na nie kodem 503. Bez tego WordPress
	 * potraktowałby je jak literówkę w adresie i przekierował na najbliższą pasującą podstronę —
	 * a wtedy harvester portalu dostałby zamiast pliku zwykłą stronę HTML z kodem 200.
	 * Lepiej, żeby dostał uczciwą odmowę.
	 */
	public static function init_bez_acf() {
		add_action( 'init', [ __CLASS__, 'register_rewrite_rules' ] );
		add_filter( 'query_vars', [ __CLASS__, 'query_var' ] );
		add_filter( 'redirect_canonical', [ __CLASS__, 'bez_kanonicznego' ], 10, 2 );
		add_action( 'template_redirect', [ __CLASS__, 'obsluz_bez_acf' ], 0 );
		add_action( 'rest_api_init', function () {
			foreach ( [ '/ceny', '/zbior.xml', '/zbior.xml.md5', '/status' ] as $sciezka ) {
				register_rest_route( self::REST_NS, $sciezka, [
					'methods'             => 'GET',
					'callback'            => function () {
						self::obsluz_bez_acf( true );
						exit;
					},
					'permission_callback' => '__return_true',
				] );
			}
		} );
	}

	/**
	 * @param bool $zawsze true dla tras REST, które same w sobie są nasze
	 */
	public static function obsluz_bez_acf( $zawsze = false ) {
		if ( ! $zawsze && ! get_query_var( self::QUERY_VAR ) ) {
			return;
		}
		if ( isset( $GLOBALS['wp_query'] ) && $GLOBALS['wp_query'] instanceof WP_Query ) {
			$GLOBALS['wp_query']->is_404 = false;
		}
		self::wyczysc_wyjscie();
		status_header( 503 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Retry-After: 3600' );
		echo 'Plik z cenami jest chwilowo niedostepny.';
		exit;
	}

	public static function init() {
		add_action( 'init', [ __CLASS__, 'register_rewrite_rules' ] );
		add_action( 'init', [ __CLASS__, 'zadbaj_o_reguly' ], 20 );
		add_filter( 'query_vars', [ __CLASS__, 'query_var' ] );
		// Priorytet 0 — przed redirect_canonical, które na tym samym haku ma 10.
		add_action( 'template_redirect', [ __CLASS__, 'obsluz' ], 0 );
		add_action( 'rest_api_init', [ __CLASS__, 'register_rest' ] );
		add_filter( 'redirect_canonical', [ __CLASS__, 'bez_kanonicznego' ], 10, 2 );
	}

	/**
	 * Jedno źródło prawdy o regułach: wzorzec → cel. Używane i przy rejestracji,
	 * i przy sprawdzaniu, czy reguły siedzą w bazie.
	 *
	 * @return array<string,string>
	 */
	public static function wzorce() {
		return [
			'^jawnosc-cen/ceny/?$'          => 'index.php?' . self::QUERY_VAR . '=ceny',
			'^jawnosc-cen/zbior\.xml$'      => 'index.php?' . self::QUERY_VAR . '=zbior',
			'^jawnosc-cen/zbior\.xml\.md5$' => 'index.php?' . self::QUERY_VAR . '=md5',
		];
	}

	public static function register_rewrite_rules() {
		foreach ( self::wzorce() as $wzor => $cel ) {
			add_rewrite_rule( $wzor, $cel, 'top' );
		}
	}

	/** Czy witryna ma przyjazne adresy. Przy ustawieniu „proste" żadna reguła nie zadziała. */
	public static function przyjazne_adresy() {
		return (string) get_option( 'permalink_structure' ) !== '';
	}

	/**
	 * Wzorce, których brakuje w zapisanym zestawie reguł.
	 *
	 * @return string[]
	 */
	public static function brakujace_reguly() {
		$zapisane = get_option( 'rewrite_rules' );
		if ( ! is_array( $zapisane ) ) {
			return array_keys( self::wzorce() );
		}
		$brakujace = [];
		foreach ( array_keys( self::wzorce() ) as $wzor ) {
			if ( ! isset( $zapisane[ $wzor ] ) ) {
				$brakujace[] = $wzor;
			}
		}
		return $brakujace;
	}

	/** Czy przyjazne adresy wtyczki naprawdę zadziałają. */
	public static function przyjazne_adresy_dzialaja() {
		return self::przyjazne_adresy() && ! self::brakujace_reguly();
	}

	/**
	 * Przebudowuje reguły, jeżeli ich brakuje albo zmienił się ich zestaw.
	 * Dzięki temu adresy działają także wtedy, gdy hak aktywacji nigdy nie poszedł.
	 */
	public static function zadbaj_o_reguly() {
		// Przy adresach „prostych" przebudowa niczego nie naprawi — panel pokaże adresy REST.
		if ( ! self::przyjazne_adresy() ) {
			return;
		}
		$wersja_ta_sama = get_option( self::OPCJA_WERSJI_REGUL ) === self::WERSJA_REGUL;
		$brakujace      = self::brakujace_reguly();
		if ( $wersja_ta_sama && ! $brakujace ) {
			return;
		}
		// Gdyby coś uparcie wywracało reguły, nie przebudowujemy ich przy każdym żądaniu.
		if ( get_transient( self::BLOKADA_PRZEBUDOWY ) ) {
			return;
		}
		set_transient( self::BLOKADA_PRZEBUDOWY, 1, HOUR_IN_SECONDS );

		// Miękka przebudowa — nie dotyka pliku .htaccess, więc nie potrzebuje praw do zapisu.
		flush_rewrite_rules( false );
		update_option( self::OPCJA_WERSJI_REGUL, self::WERSJA_REGUL, false );

		if ( $brakujace ) {
			Jawnosc_Cen_Log::zapisz( sprintf(
				'Przebudowano reguły adresów — brakowało %d z %d. Najczęstsza przyczyna: wtyczka '
				. 'trafiła na stronę bez uruchomienia haka aktywacji.',
				count( $brakujace ),
				count( self::wzorce() )
			) );
		}
	}

	public static function query_var( $vars ) {
		$vars[] = self::QUERY_VAR;
		return $vars;
	}

	public static function bez_kanonicznego( $redirect_url, $requested_url ) {
		return get_query_var( self::QUERY_VAR ) ? false : $redirect_url;
	}

	public static function obsluz() {
		$co = get_query_var( self::QUERY_VAR );
		if ( ! $co ) {
			return;
		}

		// To żądanie jest nasze, a nie brakująca podstrona. WordPress zdążył już oznaczyć je
		// jako 404, bo zapytanie nie zwróciło żadnego wpisu — zdejmujemy ten stan, żeby
		// harvester portalu dostał 200, a nie nagłówek 404 z treścią pliku.
		if ( isset( $GLOBALS['wp_query'] ) && $GLOBALS['wp_query'] instanceof WP_Query ) {
			$GLOBALS['wp_query']->is_404 = false;
		}

		if ( $co === 'zbior' ) {
			self::wyslij_zbior();
		} elseif ( $co === 'md5' ) {
			self::wyslij_md5();
		} else {
			self::wyslij_plik();
		}
		exit;
	}

	public static function register_rest() {
		register_rest_route( self::REST_NS, '/ceny', [
			'methods'             => 'GET',
			'callback'            => function () {
				self::wyslij_plik();
				exit;
			},
			'permission_callback' => '__return_true',
		] );

		register_rest_route( self::REST_NS, '/zbior.xml', [
			'methods'             => 'GET',
			'callback'            => function () {
				self::wyslij_zbior();
				exit;
			},
			'permission_callback' => '__return_true',
		] );

		register_rest_route( self::REST_NS, '/zbior.xml.md5', [
			'methods'             => 'GET',
			'callback'            => function () {
				self::wyslij_md5();
				exit;
			},
			'permission_callback' => '__return_true',
		] );

		register_rest_route( self::REST_NS, '/status', [
			'methods'             => 'GET',
			'callback'            => [ __CLASS__, 'rest_status' ],
			'permission_callback' => '__return_true',
		] );
	}

	/**
	 * Krótki status bez danych osobowych i bez danych spółki — po to, by dało się monitorować
	 * świeżość pliku z zewnątrz.
	 *
	 * @return array
	 */
	public static function rest_status() {
		$sciezka  = Jawnosc_Cen_Generator::sciezka_aktualnego();
		$istnieje = file_exists( $sciezka );
		$ostatnia = get_option( 'jawnosc_cen_ostatnia_generacja', [] );
		$ostatnia = is_array( $ostatnia ) ? $ostatnia : [];
		$najblizsze = Jawnosc_Cen_Cron::najblizsze();

		// Adres jest publiczny, bo ma służyć do monitorowania świeżości pliku z zewnątrz.
		// Liczby błędów i rekordów pominiętych to już jednak stan wewnętrzny danych dewelopera —
		// anonimowemu pytającemu pokazujemy tylko to, co i tak widać po samym pliku.
		if ( ! current_user_can( Jawnosc_Cen_Uprawnienia::ZDOLNOSC ) ) {
			$ostatnia = array_intersect_key( $ostatnia, array_flip( [ 'czas', 'format', 'rekordow' ] ) );
		}

		return [
			'format'             => Jawnosc_Cen_Writery::wybrany_format(),
			'plik_istnieje'      => $istnieje,
			'plik_rozmiar'       => $istnieje ? filesize( $sciezka ) : 0,
			'plik_zmodyfikowany' => $istnieje ? date_i18n( 'c', filemtime( $sciezka ) ) : null,
			'plik_url'           => self::url_pliku(),
			'zbior_url'          => self::url_zbioru(),
			'adresy'             => self::diagnostyka(),
			'archiwow'           => count( Jawnosc_Cen_Generator::archiwa() ),
			'ostatnia_generacja' => is_array( $ostatnia ) ? $ostatnia : [],
			'najblizsza_generacja' => $najblizsze ? date_i18n( 'c', $najblizsze ) : null,
		];
	}

	/**
	 * Adresy do zgłoszenia portalowi.
	 *
	 * Zwracamy adres przyjazny tylko wtedy, gdy naprawdę zadziała. Gdy witryna ma adresy
	 * „proste" albo reguł nie ma w bazie, zwracamy adres REST — on działa zawsze, bo nie
	 * zależy od reguł przepisywania. Chodzi o to, żeby z panelu nie dało się skopiować
	 * adresu, który odpowie 404 albo przekierowaniem.
	 */
	public static function url_pliku() {
		return self::przyjazne_adresy_dzialaja()
			? home_url( '/jawnosc-cen/ceny' )
			: rest_url( self::REST_NS . '/ceny' );
	}

	public static function url_zbioru() {
		return self::przyjazne_adresy_dzialaja()
			? home_url( '/jawnosc-cen/zbior.xml' )
			: rest_url( self::REST_NS . '/zbior.xml' );
	}

	public static function url_md5() {
		return self::przyjazne_adresy_dzialaja()
			? home_url( '/jawnosc-cen/zbior.xml.md5' )
			: rest_url( self::REST_NS . '/zbior.xml.md5' );
	}

	/** Adresy przyjazne niezależnie od tego, czy działają — do pokazania w panelu jako wariant. */
	public static function url_przyjazny( $co ) {
		$mapa = [
			'ceny'  => '/jawnosc-cen/ceny',
			'zbior' => '/jawnosc-cen/zbior.xml',
			'md5'   => '/jawnosc-cen/zbior.xml.md5',
		];
		return home_url( $mapa[ $co ] ?? '/' );
	}

	/** Adresy REST niezależnie od tego, który wariant jest zalecany. */
	public static function url_rest( $co ) {
		$mapa = [
			'ceny'  => '/ceny',
			'zbior' => '/zbior.xml',
			'md5'   => '/zbior.xml.md5',
		];
		return rest_url( self::REST_NS . ( $mapa[ $co ] ?? '/status' ) );
	}

	/**
	 * Stan adresów do pokazania w panelu i w statusie.
	 *
	 * @return array
	 */
	public static function diagnostyka() {
		$brakujace = self::brakujace_reguly();
		$przyjazne = self::przyjazne_adresy();

		if ( ! $przyjazne ) {
			$stan = 'proste_adresy';
		} elseif ( $brakujace ) {
			$stan = 'brak_regul';
		} else {
			$stan = 'ok';
		}

		return [
			'stan'                => $stan,
			'przyjazne_adresy'    => $przyjazne,
			'regul_brakuje'       => count( $brakujace ),
			'regul_wszystkich'    => count( self::wzorce() ),
			'zalecany_wariant'    => self::przyjazne_adresy_dzialaja() ? 'przyjazny' : 'rest',
		];
	}

	/**
	 * Suma MD5 treści pliku zasilającego.
	 *
	 * Formularz zgłoszeniowy ministerstwa („Dane niezbędne do uruchomienia automatyzacji
	 * procesu udostępniania danych") prosi o „adres URL określający lokalizację pliku XML
	 * oraz pliku MD5". Sama „Instrukcja zasilania XML dla deweloperów" 1.0.6 nie opisuje
	 * jednak formatu tego pliku, więc wystawiamy wartość najprostszą do odczytania:
	 * samą sumę, 32 znaki szesnastkowe, bez nazwy pliku i bez znaku końca linii.
	 * Jeżeli administrator portalu poprosi o zapis w stylu `md5sum` („suma  nazwa"),
	 * zmiana jest w tej jednej metodzie.
	 *
	 * @return string
	 */
	public static function md5_zbioru() {
		return md5( Jawnosc_Cen_Feed_Xml::generuj() );
	}

	public static function url_pliku_bezposredni() {
		return trailingslashit( Jawnosc_Cen_Plugin::uploads_url() )
			. Jawnosc_Cen_Generator::NAZWA_AKTUALNEGO . '.' . Jawnosc_Cen_Writery::wybrany_format();
	}

	// -------------------- wysyłka --------------------

	/**
	 * Czyści bufory wyjścia, zanim wyślemy odpowiedź.
	 *
	 * Wystarczy jeden pusty wiersz albo spacja za zamykającym znacznikiem PHP w cudzej wtyczce
	 * lub w motywie, żeby przed naszą odpowiedzią pojawił się śmieć. Dla pliku zasilającego
	 * to błąd krytyczny — deklaracja XML musi stać na samym początku dokumentu, inaczej parser
	 * portalu odrzuci cały plik. Suma MD5 rośnie wtedy o jeden bajt i przestaje się zgadzać,
	 * a plik XLSX staje się uszkodzony.
	 *
	 * Sprawdzone na prawdziwym hostingu: tamtejsza instalacja dokładała spację przed każdą
	 * odpowiedzią.
	 */
	protected static function wyczysc_wyjscie() {
		while ( ob_get_level() > 0 ) {
			if ( ! @ob_end_clean() ) {
				break;
			}
		}
	}

	protected static function wyslij_zbior() {
		self::wyczysc_wyjscie();
		// Plik zasilający wymienia pliki dzienne, więc nieodświeżony plik z cenami psuje też jego
		// treść. Czujka sama ocenia, czy jest co nadrabiać — tu wołamy ją bezwarunkowo.
		Jawnosc_Cen_Czujka::nadrob();
		try {
			$xml = Jawnosc_Cen_Feed_Xml::generuj();
		} catch ( \Throwable $e ) {
			self::blad( 'Nie udało się zbudować pliku zasilającego: ' . $e->getMessage() );
			return;
		}
		status_header( 200 );
		header( 'Content-Type: application/xml; charset=utf-8' );
		header( 'Cache-Control: public, max-age=600' );
		echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- to jest dokument XML; escapowanie zamieniłoby znaczniki na encje i zepsuło plik. Wartości escapuje generator.
	}

	protected static function wyslij_md5() {
		self::wyczysc_wyjscie();
		// Suma musi odpowiadać plikowi zasilającemu, który wyjdzie z sąsiedniego adresu,
		// więc nadrabiamy tu dokładnie tak samo.
		Jawnosc_Cen_Czujka::nadrob();
		try {
			$suma = self::md5_zbioru();
		} catch ( \Throwable $e ) {
			self::blad( 'Nie udało się policzyć sumy MD5 pliku zasilającego: ' . $e->getMessage() );
			return;
		}
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=us-ascii' );
		header( 'Cache-Control: public, max-age=600' );
		echo $suma; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wynik md5(), zawsze 32 znaki szesnastkowe, odpowiedź typu text/plain
	}

	protected static function wyslij_plik() {
		self::wyczysc_wyjscie();

		// Zanim wyślemy plik, dajemy czujce szansę go odświeżyć. Lepiej odpowiedzieć sekundę
		// później niż podać portalowi ceny sprzed tygodnia jako aktualne.
		Jawnosc_Cen_Czujka::nadrob();

		$format  = Jawnosc_Cen_Writery::wybrany_format();
		$sciezka = Jawnosc_Cen_Generator::sciezka_aktualnego( $format );

		if ( ! file_exists( $sciezka ) ) {
			try {
				Jawnosc_Cen_Generator::generuj( [ 'format' => $format ] );
			} catch ( \Throwable $e ) {
				self::blad( 'Nie udało się wygenerować pliku: ' . $e->getMessage() );
				return;
			}
		}
		if ( ! file_exists( $sciezka ) ) {
			self::blad( 'Plik z cenami jeszcze nie istnieje.' );
			return;
		}

		try {
			$writer = Jawnosc_Cen_Writery::writer( $format );
			$mime   = $writer->mime();
		} catch ( \Throwable $e ) {
			$mime = 'application/octet-stream';
		}

		$nazwa = Jawnosc_Cen_Generator::nazwa_archiwum( current_time( 'Y-m-d' ), $format );

		status_header( 200 );
		header( 'Content-Type: ' . $mime );
		header( 'Content-Disposition: attachment; filename="' . $nazwa . '"' );
		header( 'Content-Length: ' . filesize( $sciezka ) );
		header( 'Cache-Control: public, max-age=3600' );
		header( 'Last-Modified: ' . gmdate( 'D, d M Y H:i:s', filemtime( $sciezka ) ) . ' GMT' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- WP_Filesystem nie ma odpowiednika strumieniowego, a plik bywa kilkumegabajtowy; wczytanie go w całości do pamięci byłoby krokiem wstecz
		readfile( $sciezka );
	}

	/**
	 * Odpowiedź przy niepowodzeniu.
	 *
	 * Treść błędu idzie do logu, a na zewnątrz wychodzi krótki, neutralny komunikat.
	 * Powód: ta odpowiedź jest publiczna, a komunikaty wyjątków potrafią zawierać ścieżki
	 * na dysku serwera. Pełną treść widzi tylko zalogowany administrator.
	 *
	 * Kod 503, nie 500 — plik nie jest uszkodzony, tylko jeszcze go nie ma, a to stan przejściowy.
	 *
	 * @param string $komunikat treść do logu
	 */
	protected static function blad( $komunikat ) {
		self::wyczysc_wyjscie();
		Jawnosc_Cen_Log::zapisz( 'Żądanie publiczne zakończone błędem: ' . $komunikat );

		status_header( 503 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Retry-After: 3600' );

		if ( current_user_can( Jawnosc_Cen_Uprawnienia::ZDOLNOSC ) ) {
			echo esc_html( $komunikat );
			return;
		}
		echo 'Plik z cenami jest chwilowo niedostępny.';
	}
}
