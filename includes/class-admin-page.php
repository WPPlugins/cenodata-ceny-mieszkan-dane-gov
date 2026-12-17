<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Strona „Raportowanie": status pliku, adresy dla portalu, wynik walidacji, log
 * i dwa przyciski — „Sprawdź dane" (bez zapisu) oraz „Wygeneruj teraz" (awaryjne
 * ręczne raportowanie).
 */
class Jawnosc_Cen_Admin_Page {

	const SLUG  = 'jawnosc-cen-raportowanie';
	const NONCE = 'jawnosc_cen_akcja';

	/** Numer kolejnego pola kopiowalnego — identyfikatory muszą być na stronie jednoznaczne. */
	protected static $licznik_pol = 0;

	public static function init() {
		add_action( 'admin_menu', [ __CLASS__, 'menu' ] );
		add_action( 'admin_post_jawnosc_cen_generuj', [ __CLASS__, 'akcja_generuj' ] );
		add_action( 'admin_post_jawnosc_cen_sprawdz', [ __CLASS__, 'akcja_sprawdz' ] );
	}

	public static function menu() {
		add_submenu_page(
			'edit.php?post_type=' . Jawnosc_Cen_Typy_Tresci::CPT_INWESTYCJA,
			'Raportowanie do dane.gov.pl',
			'Raportowanie',
			Jawnosc_Cen_Uprawnienia::ZDOLNOSC,
			self::SLUG,
			[ __CLASS__, 'render' ]
		);
	}

	public static function url_strony() {
		return admin_url( 'edit.php?post_type=' . Jawnosc_Cen_Typy_Tresci::CPT_INWESTYCJA . '&page=' . self::SLUG );
	}

	// -------------------- akcje --------------------

	public static function akcja_generuj() {
		if ( ! current_user_can( Jawnosc_Cen_Uprawnienia::ZDOLNOSC ) ) {
			wp_die( 'Brak uprawnień.' );
		}
		check_admin_referer( self::NONCE );

		try {
			$wynik = Jawnosc_Cen_Generator::generuj( [ 'powiadom' => false ] );
			set_transient( 'jawnosc_cen_komunikat', [
				'typ'   => $wynik['bledy'] ? 'warning' : 'success',
				'tresc' => sprintf(
					'Wygenerowano plik %s: %d rekord(ów)%s.',
					basename( $wynik['sciezka'] ),
					$wynik['rekordow'],
					$wynik['pominietych'] > 0
						? sprintf( ', pominięto %d z powodu błędów', $wynik['pominietych'] )
						: ''
				),
				'bledy'       => $wynik['bledy'],
				'ostrzezenia' => $wynik['ostrzezenia'],
			], 120 );
		} catch ( \Throwable $e ) {
			set_transient( 'jawnosc_cen_komunikat', [
				'typ'   => 'error',
				'tresc' => 'Generacja nie powiodła się: ' . $e->getMessage(),
			], 120 );
		}

		wp_safe_redirect( self::url_strony() );
		exit;
	}

	public static function akcja_sprawdz() {
		if ( ! current_user_can( Jawnosc_Cen_Uprawnienia::ZDOLNOSC ) ) {
			wp_die( 'Brak uprawnień.' );
		}
		check_admin_referer( self::NONCE );

		$zbudowane = Jawnosc_Cen_Rekordy::zbuduj( Jawnosc_Cen_Zrodlo_Danych::zbierz() );
		$walidacja = Jawnosc_Cen_Walidator::sprawdz( $zbudowane['rekordy'], $zbudowane['konteksty'] );

		$splasz = function ( array $per_rekord ) use ( $zbudowane ) {
			$out = [];
			foreach ( $per_rekord as $index => $komunikaty ) {
				$opis = Jawnosc_Cen_Walidator::opis_kontekstu( $zbudowane['konteksty'][ $index ] ?? [] );
				foreach ( $komunikaty as $komunikat ) {
					$out[] = $opis . ': ' . $komunikat;
				}
			}
			return $out;
		};

		$bledy       = array_merge( $walidacja['globalne_bledy'], $splasz( $walidacja['bledy'] ) );
		$ostrzezenia = array_merge( $walidacja['globalne_ostrzezenia'], $splasz( $walidacja['ostrzezenia'] ) );

		set_transient( 'jawnosc_cen_komunikat', [
			'typ'   => $bledy ? 'error' : ( $ostrzezenia ? 'warning' : 'success' ),
			'tresc' => sprintf(
				'Sprawdzono %d rekord(ów) bez zapisywania pliku: %d błąd(ów), %d uwag(i).',
				count( $zbudowane['rekordy'] ),
				count( $bledy ),
				count( $ostrzezenia )
			),
			'bledy'       => $bledy,
			'ostrzezenia' => $ostrzezenia,
		], 120 );

		wp_safe_redirect( self::url_strony() );
		exit;
	}

	// -------------------- widok --------------------

	public static function render() {
		if ( ! current_user_can( Jawnosc_Cen_Uprawnienia::ZDOLNOSC ) ) {
			return;
		}

		$format     = Jawnosc_Cen_Writery::wybrany_format();
		$sciezka    = Jawnosc_Cen_Generator::sciezka_aktualnego( $format );
		$istnieje   = file_exists( $sciezka );
		$archiwa    = Jawnosc_Cen_Generator::archiwa();
		$najblizsze = Jawnosc_Cen_Cron::najblizsze();
		$ostatnia   = get_option( 'jawnosc_cen_ostatnia_generacja', [] );

		echo '<div class="wrap">';
		echo '<h1>Raportowanie do dane.gov.pl</h1>';

		self::komunikat();

		$limit = Jawnosc_Cen_Feed_Xml::przekroczony_limit();
		if ( $limit ) {
			printf(
				'<div class="notice notice-warning"><p><strong>Plików dziennych jest więcej, '
				. 'niż mieści plik zasilający.</strong> Najstarsze %d z nich przestało być w nim '
				. 'wystawiane (stan na %s). Ministerstwo rekomenduje najwyżej %d zasobów w jednym '
				. 'pliku. Napisz na <code>kontakt@dane.gov.pl</code> w sprawie drugiego źródła danych — '
				. 'dni, które wypadły, portal może przestać pokazywać.</p></div>',
				(int) $limit['pominieto'],
				esc_html( $limit['czas'] ),
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- stała klasowa typu int, wstawiana przez %d
				Jawnosc_Cen_Feed_Xml::MAX_ZASOBOW
			);
		}

		// --- Przyciski ---
		echo '<p>';
		self::przycisk( 'jawnosc_cen_generuj', 'Wygeneruj teraz', 'primary' );
		echo ' ';
		self::przycisk( 'jawnosc_cen_sprawdz', 'Sprawdź dane bez zapisu', 'secondary' );
		echo '</p>';

		// --- Status pliku ---
		echo '<h2>Plik z cenami</h2>';
		echo '<table class="widefat striped" style="max-width:900px"><tbody>';
		self::wiersz( 'Format', strtoupper( $format ) );
		self::wiersz( 'Plik', $istnieje ? basename( $sciezka ) : 'jeszcze nie powstał' );
		if ( $istnieje ) {
			self::wiersz( 'Rozmiar', size_format( filesize( $sciezka ) ) );
			self::wiersz( 'Ostatnia modyfikacja', date_i18n( 'Y-m-d H:i:s', filemtime( $sciezka ) ) );
		}
		if ( is_array( $ostatnia ) && ! empty( $ostatnia['czas'] ) ) {
			self::wiersz( 'Ostatnia generacja', sprintf(
				'%s — %d rekord(ów), %d pominiętych, %d błędów, %d uwag',
				$ostatnia['czas'],
				(int) ( $ostatnia['rekordow'] ?? 0 ),
				(int) ( $ostatnia['pominietych'] ?? 0 ),
				(int) ( $ostatnia['bledow'] ?? 0 ),
				(int) ( $ostatnia['ostrzezen'] ?? 0 )
			) );
		}
		self::wiersz( 'Plików dziennych w katalogu', (string) count( $archiwa ) );
		self::wiersz(
			'Najbliższa generacja (WP-Cron)',
			$najblizsze ? date_i18n( 'Y-m-d H:i:s', $najblizsze ) : 'nie zaplanowana'
		);
		echo '</tbody></table>';

		echo '<p class="description" style="max-width:900px">WP-Cron odpala się przy ruchu na stronie. '
			. 'Żeby plik powstawał codziennie także bez odwiedzin, dodaj w panelu hostingu zadanie cron '
			. 'wywołujące <code>' . esc_html( home_url( '/wp-cron.php?doing_wp_cron' ) ) . '</code> — '
			. 'na przykład co 30 minut. Jak to ustawić u konkretnego operatora — '
			. '<a href="' . esc_url( JAWNOSC_CEN_DOKUMENTACJA_URL ) . '" target="_blank" rel="noopener">'
			. 'dokumentacja techniczna</a>.</p>';

		// --- Adresy dla portalu ---
		echo '<h2>Adresy do zgłoszenia w portalu</h2>';
		self::stan_adresow();
		echo '<table class="widefat striped" style="max-width:900px"><tbody>';
		self::wiersz_url( 'Plik zasilający (ten adres zgłaszasz portalowi)', Jawnosc_Cen_Public_Endpoint::url_zbioru() );
		self::wiersz_url( 'Suma MD5 pliku zasilającego', Jawnosc_Cen_Public_Endpoint::url_md5() );
		self::wiersz_url( 'Plik z cenami — przez wtyczkę', Jawnosc_Cen_Public_Endpoint::url_pliku() );
		self::wiersz_url( 'Plik z cenami — bezpośrednio', Jawnosc_Cen_Public_Endpoint::url_pliku_bezposredni() );
		self::wiersz_url( 'Status w formacie JSON', rest_url( Jawnosc_Cen_Public_Endpoint::REST_NS . '/status' ) );
		$zbior = Jawnosc_Cen_Plugin::ustawienie( 'zbior_url', '' );
		if ( $zbior ) {
			self::wiersz_url( 'Zbiór na dane.gov.pl', $zbior );
		}
		self::wiersz( 'ExtIdent zbioru', Jawnosc_Cen_Plugin::ustawienie( 'zbior_extident', 'zostanie nadany przy pierwszym pobraniu pliku zasilającego' ) );
		echo '</tbody></table>';

		// Drugi wariant adresów — ten, którego panel nie zaleca. Pokazany, żeby było jasne,
		// że istnieje, i żeby dało się go zgłosić, gdyby pierwszy przestał działać.
		$wariant = Jawnosc_Cen_Public_Endpoint::diagnostyka()['zalecany_wariant'];
		$drugi   = $wariant === 'przyjazny' ? 'rest' : 'przyjazny';
		echo '<details style="max-width:900px;margin-top:8px"><summary style="cursor:pointer">'
			. esc_html( $drugi === 'rest'
				? 'Te same adresy przez REST — wariant zapasowy'
				: 'Te same adresy w wersji skróconej — zadziałają po naprawieniu reguł' )
			. '</summary><table class="widefat striped" style="margin-top:8px"><tbody>';
		foreach ( [ 'zbior' => 'Plik zasilający', 'md5' => 'Suma MD5', 'ceny' => 'Plik z cenami' ] as $co => $etykieta ) {
			self::wiersz_url(
				$etykieta,
				$drugi === 'rest'
					? Jawnosc_Cen_Public_Endpoint::url_rest( $co )
					: Jawnosc_Cen_Public_Endpoint::url_przyjazny( $co )
			);
		}
		echo '</tbody></table></details>';

		// --- Zgłoszenie do portalu ---
		self::sekcja_zgloszenia( $istnieje, $ostatnia, $najblizsze );

		// --- Pliki dzienne ---
		if ( $archiwa ) {
			echo '<h2>Pliki dzienne (ostatnie 14)</h2>';
			echo '<table class="widefat striped" style="max-width:900px"><thead><tr>'
				. '<th>Data</th><th>Plik</th><th>Rozmiar</th></tr></thead><tbody>';
			foreach ( array_slice( array_reverse( $archiwa, true ), 0, 14, true ) as $data => $plik ) {
				printf(
					'<tr><td>%s</td><td><code>%s</code></td><td>%s</td></tr>',
					esc_html( $data ),
					esc_html( basename( $plik ) ),
					esc_html( file_exists( $plik ) ? size_format( filesize( $plik ) ) : '—' )
				);
			}
			echo '</tbody></table>';
		}

		// --- Log ---
		$log = Jawnosc_Cen_Log::ostatnie( 30 );
		echo '<h2>Log (ostatnie 30 wpisów)</h2>';
		if ( empty( $log ) ) {
			echo '<p><em>Log jest pusty.</em></p>';
		} else {
			echo '<pre style="max-width:900px;overflow:auto;background:#fff;border:1px solid #ccd0d4;padding:12px">';
			echo esc_html( implode( "\n", $log ) );
			echo '</pre>';
		}

		// --- Dane diagnostyczne ---
		self::sekcja_diagnostyki( $format, $sciezka, $istnieje, $archiwa, $najblizsze, $ostatnia, $log );

		// --- Pomoc i wdrożenie ---
		self::sekcja_kontaktu();

		echo '</div>';

		self::skrypt_kopiowania();
	}

	/**
	 * Sekcja „Dane diagnostyczne": jeden blok tekstu do skopiowania w zgłoszeniu o pomoc.
	 *
	 * Istnieje po to, żeby zgłoszenie „nie działa" przychodziło od razu ze stanem instalacji,
	 * zamiast kosztować trzy wymiany maili na ustalenie wersji, formatu i stanu reguł.
	 *
	 * ⚠ Nic nie wysyła i nic nie zapisuje — blok powstaje tutaj, na żądanie, i wychodzi stąd
	 * tylko wtedy, gdy człowiek sam go skopiuje. Co w nim jest, a czego nie,
	 * opisuje {@see Jawnosc_Cen_Diagnostyka}.
	 *
	 * @param string $format
	 * @param string $sciezka
	 * @param bool   $istnieje
	 * @param array  $archiwa
	 * @param mixed  $najblizsze
	 * @param mixed  $ostatnia
	 * @param array  $log
	 */
	protected static function sekcja_diagnostyki( $format, $sciezka, $istnieje, $archiwa, $najblizsze, $ostatnia, $log ) {
		$inwestycje = wp_count_posts( Jawnosc_Cen_Typy_Tresci::CPT_INWESTYCJA );
		$lokale     = wp_count_posts( Jawnosc_Cen_Typy_Tresci::CPT_LOKAL );

		$stan = [
			'czas'             => current_time( 'Y-m-d H:i:s' ),
			'wersja_wtyczki'   => JAWNOSC_CEN_VERSION,
			'wersja_wp'        => get_bloginfo( 'version' ),
			'wersja_php'       => PHP_VERSION,
			'zip'              => class_exists( 'ZipArchive' ),
			'acf'              => class_exists( 'ACF' ),
			'wersja_acf'       => defined( 'ACF_VERSION' ) ? ACF_VERSION : '',
			'multisite'        => is_multisite(),
			'permalinki'       => (string) get_option( 'permalink_structure', '' ),
			'format'           => $format,
			'plik'             => $istnieje ? basename( $sciezka ) : '',
			'rozmiar'          => $istnieje ? (int) filesize( $sciezka ) : 0,
			'modyfikacja'      => $istnieje ? date_i18n( 'Y-m-d H:i:s', filemtime( $sciezka ) ) : '',
			'ostatnia'         => is_array( $ostatnia ) ? $ostatnia : [],
			'plikow_dziennych' => count( (array) $archiwa ),
			'czujka'           => Jawnosc_Cen_Czujka::biezacy_stan(),
			'braki'            => Jawnosc_Cen_Braki::stan( $ostatnia ),
			'diagnostyka'      => Jawnosc_Cen_Public_Endpoint::diagnostyka(),
			'adresy'           => [
				'Plik zasilający' => Jawnosc_Cen_Public_Endpoint::url_zbioru(),
				'Suma MD5'        => Jawnosc_Cen_Public_Endpoint::url_md5(),
				'Plik z cenami'   => Jawnosc_Cen_Public_Endpoint::url_pliku(),
			],
			'extident'         => (string) Jawnosc_Cen_Plugin::ustawienie( 'zbior_extident', '' ),
			'zbior_url'        => (string) Jawnosc_Cen_Plugin::ustawienie( 'zbior_url', '' ),
			'inwestycji'       => (int) ( $inwestycje->publish ?? 0 ),
			'lokali'           => (int) ( $lokale->publish ?? 0 ),
			'najblizsza'       => $najblizsze ? date_i18n( 'Y-m-d H:i:s', $najblizsze ) : '',
			'cron_zalegly'     => $najblizsze && $najblizsze < time(),
			'log'              => (array) $log,
		];

		$raport   = Jawnosc_Cen_Diagnostyka::raport( $stan );
		$problemy = Jawnosc_Cen_Diagnostyka::problemy( $stan );
		$id       = 'jc-diagnostyka';

		echo '<h2>Dane diagnostyczne</h2>';
		echo '<p class="description" style="max-width:900px">Zgłaszasz, że coś nie działa? '
			. 'Skopiuj ten blok i wklej go w zgłoszeniu — jest w nim wersja wtyczki, WordPressa '
			. 'i PHP, stan pliku, harmonogramu i adresów publicznych oraz ogon logu. '
			. '<strong>Nie ma w nim żadnej ceny, kwoty, NIP-u ani adresu z danych spółki.</strong> '
			. 'Wtyczka nic nie wysyła sama — ten blok kopiujesz i wysyłasz Ty, tam gdzie chcesz.</p>';

		if ( $problemy ) {
			printf(
				'<div class="notice notice-warning inline" style="max-width:900px"><p>'
				. '<strong>Wtyczka widzi tu co najmniej tyle do naprawy:</strong> %s. '
				. 'Wyżej na tej stronie jest przy każdej z tych rzeczy napisane, czym ją naprawić.</p></div>',
				esc_html( implode( ', ', $problemy ) )
			);
		}

		// Etykieta, nie samo sąsiedztwo nagłówka: pole bez etykiety czytnik ekranu zapowiada
		// jako „pole tekstowe" i nic więcej. Tak samo jest zrobione pole z treścią maila wyżej.
		printf(
			'<p style="margin-bottom:4px"><label for="%s"><strong>Blok do skopiowania</strong></label></p>',
			esc_attr( $id )
		);
		printf(
			'<textarea id="%s" rows="24" readonly spellcheck="false" onfocus="this.select()" '
			. 'style="width:100%%;max-width:900px;font-family:Consolas,Menlo,monospace;font-size:12px">%s</textarea>',
			esc_attr( $id ),
			esc_textarea( $raport )
		);
		printf(
			'<p><button type="button" class="button jc-kopiuj" data-cel="%s">'
			. 'Skopiuj dane diagnostyczne</button></p>',
			esc_attr( $id )
		);
	}

	/**
	 * Sekcja „Pomoc i wdrożenie": gdzie pytać o samą wtyczkę, a co jest pracą płatną.
	 *
	 * Osobny blok, nie zdanie w opisie pod blokiem diagnostycznym: tam zlewało się z resztą
	 * drobnego druku i nikt go nie czytał. Punkt 11 wytycznych katalogu dopuszcza odnośnik
	 * do własnej strony na własnym ekranie wtyczki.
	 */
	protected static function sekcja_kontaktu() {
		$forum = 'https://wordpress.org/support/plugin/'
			. basename( untrailingslashit( JAWNOSC_CEN_DIR ) ) . '/';

		echo '<h2>Pomoc i wdrożenie</h2>';
		echo '<div class="card" style="max-width:900px;padding:4px 20px 16px">';
		echo '<p><strong>Pytania o samą wtyczkę</strong> — błąd, pole, którego nie widać, '
			. 'wątpliwość, czy plik jest już kompletny — idą na forum wsparcia.</p>';
		echo '<p>Czego forum nie obejmuje: wdrożenia na istniejącej stronie, przeniesienia '
			. 'cennika z arkusza albo z innego systemu, dopasowania tabeli z cenami do szablonu, '
			. 'ustawienia codziennego zasilania na hostingu bez działającego crona i pilnowania, '
			. 'żeby plik wychodził poprawny także po zmianach w ofercie. To praca płatna.</p>';
		printf(
			'<p style="margin-bottom:0">'
			. '<a class="button button-primary" href="%s" target="_blank" rel="noopener">'
			. 'Napisz w sprawie wdrożenia</a> '
			. '<a class="button" href="%s" target="_blank" rel="noopener">Forum wsparcia</a>'
			. '</p>',
			esc_url( JAWNOSC_CEN_AUTOR_URL ),
			esc_url( $forum )
		);
		echo '</div>';
	}

	/**
	 * Mówi wprost, czy adresy wtyczki działają, i czym to naprawić.
	 * Zastępuje „sprawdź po instalacji" — panel sprawdza to sam, przy każdym wejściu.
	 */
	protected static function stan_adresow() {
		$d = Jawnosc_Cen_Public_Endpoint::diagnostyka();

		if ( $d['stan'] === 'ok' ) {
			printf(
				'<div class="notice notice-success inline" style="max-width:900px"><p>'
				. '<strong>Adresy przyjazne działają</strong> — wszystkie %d reguły są zapisane. '
				. 'Poniższe adresy odpowiadają kodem 200 bez przekierowania, czyli tak, jak oczekuje '
				. 'harvester portalu.</p></div>',
				(int) $d['regul_wszystkich']
			);
			return;
		}

		if ( $d['stan'] === 'proste_adresy' ) {
			echo '<div class="notice notice-warning inline" style="max-width:900px"><p>'
				. '<strong>Witryna ma bezpośrednie odnośniki ustawione na „proste".</strong> '
				. 'Przy tym ustawieniu adresy w stylu <code>/jawnosc-cen/zbior.xml</code> nie mogą działać '
				. 'w żadnej wtyczce. Nie szkodzi: poniżej pokazane są adresy REST, które działają zawsze, '
				. 'bo nie zależą od reguł przepisywania. <strong>Zgłoś portalowi właśnie je.</strong> '
				. 'Jeżeli wolisz krótsze adresy, zmień ustawienie w Ustawienia → Bezpośrednie odnośniki '
				. 'na dowolne inne niż „proste" — wtyczka sama dopisze swoje reguły.</p></div>';
			return;
		}

		printf(
			'<div class="notice notice-warning inline" style="max-width:900px"><p>'
			. '<strong>Brakuje %d z %d reguł adresów</strong> — wtyczka właśnie je przebudowała. '
			. 'Odśwież tę stronę; komunikat powinien zniknąć. Gdyby został, otwórz '
			. 'Ustawienia → Bezpośrednie odnośniki i kliknij „Zapisz zmiany" (bez żadnej zmiany). '
			. 'Do tego czasu zgłaszaj portalowi adresy REST, pokazane niżej jako wariant — '
			. 'one działają niezależnie od reguł.</p></div>',
			(int) $d['regul_brakuje'],
			(int) $d['regul_wszystkich']
		);
	}

	protected static function komunikat() {
		$k = get_transient( 'jawnosc_cen_komunikat' );
		if ( ! is_array( $k ) ) {
			return;
		}
		delete_transient( 'jawnosc_cen_komunikat' );

		printf(
			'<div class="notice notice-%s"><p><strong>%s</strong></p>',
			esc_attr( $k['typ'] ?? 'info' ),
			esc_html( $k['tresc'] ?? '' )
		);
		foreach ( [ 'bledy' => 'Błędy', 'ostrzezenia' => 'Uwagi' ] as $klucz => $etykieta ) {
			$lista = $k[ $klucz ] ?? [];
			if ( empty( $lista ) ) {
				continue;
			}
			printf( '<p><strong>%s:</strong></p><ul style="list-style:disc;margin-left:24px">', esc_html( $etykieta ) );
			foreach ( array_slice( $lista, 0, 40 ) as $komunikat ) {
				echo '<li>' . esc_html( $komunikat ) . '</li>';
			}
			if ( count( $lista ) > 40 ) {
				printf( '<li>… i jeszcze %d — pełna lista w logu.</li>', count( $lista ) - 40 );
			}
			echo '</ul>';
		}
		echo '</div>';
	}

	// -------------------- zgłoszenie do portalu --------------------

	/**
	 * Sekcja „Zgłoszenie do portalu": lista warunków i gotowy mail.
	 *
	 * Zgłoszenie wysyła się raz i jest to jedyny krok obowiązku wykonywany przez człowieka.
	 * Panel zbiera tu stan z czterech miejsc (ustawienia, ostatnia generacja, czujka,
	 * diagnostyka adresów) i oddaje do {@see Jawnosc_Cen_Zgloszenie}, które samo nie sięga
	 * do bazy — dzięki temu każdy stan tej listy da się sprawdzić testem.
	 *
	 * @param bool  $istnieje   Czy aktualny plik z cenami leży w katalogu.
	 * @param mixed $ostatnia   Opcja jawnosc_cen_ostatnia_generacja.
	 * @param mixed $najblizsze Znacznik czasu najbliższej generacji albo false.
	 */
	protected static function sekcja_zgloszenia( $istnieje, $ostatnia, $najblizsze ) {
		$firma = (string) Jawnosc_Cen_Plugin::ustawienie( 'firma_nazwa', '' );
		$zbior = (string) Jawnosc_Cen_Plugin::ustawienie( 'zbior_url', '' );

		$warunki = Jawnosc_Cen_Zgloszenie::warunki( [
			'firma'            => $firma,
			'nip'              => (string) Jawnosc_Cen_Plugin::ustawienie( 'firma_nip', '' ),
			'plik_istnieje'    => $istnieje,
			'rekordow'         => (int) ( is_array( $ostatnia ) ? ( $ostatnia['rekordow'] ?? 0 ) : 0 ),
			'braki'            => Jawnosc_Cen_Braki::stan( $ostatnia ),
			'czujka'           => Jawnosc_Cen_Czujka::biezacy_stan(),
			'diagnostyka'      => Jawnosc_Cen_Public_Endpoint::diagnostyka(),
			'cron_zaplanowany' => (bool) $najblizsze,
			'zgloszone'        => $zbior !== '',
		] );

		// Osoba zgłaszająca i adresy edytorów to dane, których wtyczka nie przechowuje:
		// zgłoszenie idzie raz, więc trzymanie ich w ustawieniach byłoby zbieraniem danych
		// osobowych na zapas. Podpowiadamy to, co WordPress już wie, a treść jest do poprawienia.
		$uzytkownik = wp_get_current_user();
		$mail       = Jawnosc_Cen_Zgloszenie::mail( [
			'dostawca'   => $firma,
			'osoba'      => $uzytkownik ? $uzytkownik->display_name : '',
			'edytorzy'   => (string) Jawnosc_Cen_Plugin::ustawienie( 'email_powiadomien', get_option( 'admin_email' ) ),
			'url_zbioru' => Jawnosc_Cen_Public_Endpoint::url_zbioru(),
			'url_md5'    => Jawnosc_Cen_Public_Endpoint::url_md5(),
		] );

		echo '<h2>Zgłoszenie do portalu</h2>';
		echo '<p class="description" style="max-width:900px">Portal nie włączy źródła danych sam — '
			. 'trzeba raz napisać do administratora i podać adresy. Niżej jest lista warunków '
			. 'i gotowy mail. <strong>Wtyczka nic nie wysyła</strong>: kopiujesz treść i wysyłasz '
			. 'ze swojej skrzynki.</p>';

		// --- Warunki ---
		echo '<table class="widefat striped" style="max-width:900px"><tbody>';
		foreach ( $warunki as $p ) {
			self::wiersz_warunku( $p );
		}
		echo '</tbody></table>';

		$blokady = Jawnosc_Cen_Zgloszenie::blokady( $warunki );
		if ( $blokady ) {
			printf(
				'<div class="notice notice-error inline" style="max-width:900px"><p>'
				. '<strong>Jeszcze nie zgłaszaj.</strong> Najpierw popraw: %s. '
				. 'Zgłoszony adres, pod którym nie ma kompletnego pliku, administrator portalu '
				. 'zobaczy jako puste albo wadliwe źródło.</p></div>',
				esc_html( implode( ', ', $blokady ) )
			);
		} else {
			echo '<div class="notice notice-success inline" style="max-width:900px"><p>'
				. '<strong>Wszystko, co wtyczka może sprawdzić, jest w porządku.</strong> '
				. 'Zostaje profil dostawcy w portalu i uprawnienia edytora — to po Twojej stronie.</p></div>';
		}

		// --- Mail ---
		echo '<table class="widefat striped" style="max-width:900px;margin-top:12px"><tbody>';
		self::wiersz_pole( 'Do', Jawnosc_Cen_Zgloszenie::ADRES_PORTALU );
		self::wiersz_pole( 'Temat', $mail['temat'] );
		echo '</tbody></table>';

		$id_tresci = 'jc-zgloszenie-tresc';
		printf(
			'<p style="margin-bottom:4px"><label for="%s"><strong>Treść</strong></label></p>',
			esc_attr( $id_tresci )
		);
		printf(
			'<textarea id="%s" rows="20" spellcheck="false" '
			. 'style="width:100%%;max-width:900px;font-family:Consolas,Menlo,monospace;font-size:12px">%s</textarea>',
			esc_attr( $id_tresci ),
			esc_textarea( $mail['tresc'] )
		);
		printf(
			'<p><button type="button" class="button button-primary jc-kopiuj" data-cel="%s">'
			. 'Skopiuj treść maila</button> <span class="description">Treść możesz tu poprawić '
			. 'przed skopiowaniem — wtyczka jej nie zapisuje.</span></p>',
			esc_attr( $id_tresci )
		);

		if ( Jawnosc_Cen_Zgloszenie::wymaga_uzupelnienia( $mail['tresc'] ) ) {
			printf(
				'<div class="notice notice-warning inline" style="max-width:900px"><p>'
				. '<strong>W treści zostały miejsca do uzupełnienia.</strong> Poszukaj '
				. '<code>%s</code> — wtyczka nie zna nazwy dostawcy z profilu w portalu ani '
				. 'adresów osób z uprawnieniami edytora.</p></div>',
				esc_html( Jawnosc_Cen_Zgloszenie::DO_UZUPELNIENIA )
			);
		}

		echo '<p class="description" style="max-width:900px">Po wysłaniu administrator portalu '
			. 'włącza źródło danych — dopiero potem importy idą raz dziennie. ExtIdent zbioru '
			. 'pojawi się wyżej przy pierwszym pobraniu pliku zasilającego. Jeżeli od zgłoszenia '
			. 'nic się nie pobrało, dopytaj pod tym samym adresem.</p>';
	}

	/**
	 * @param array $p Pozycja z Jawnosc_Cen_Zgloszenie::warunki().
	 */
	protected static function wiersz_warunku( array $p ) {
		$znaki = [
			Jawnosc_Cen_Zgloszenie::OK     => [ '&#10003;', '#007017' ],
			Jawnosc_Cen_Zgloszenie::UWAGA  => [ '!', '#996800' ],
			Jawnosc_Cen_Zgloszenie::BLAD   => [ '&#10007;', '#b32d2e' ],
			Jawnosc_Cen_Zgloszenie::RECZNY => [ '&#9679;', '#646970' ],
		];
		$stan = (string) ( $p['stan'] ?? '' );
		$znak = isset( $znaki[ $stan ] ) ? $znaki[ $stan ] : [ '&#9679;', '#646970' ];

		printf(
			'<tr><td style="width:32px;text-align:center;font-size:16px;font-weight:700;color:%s">%s</td>'
			. '<td><strong>%s</strong> — %s%s</td></tr>',
			esc_attr( $znak[1] ),
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- encja HTML ze stałej tablicy wyżej
			$znak[0],
			esc_html( (string) ( $p['tytul'] ?? '' ) ),
			esc_html( (string) ( $p['opis'] ?? '' ) ),
			! empty( $p['rada'] )
				? '<br><span class="description">' . esc_html( (string) $p['rada'] ) . '</span>'
				: ''
		);
	}

	/**
	 * Skrypt kopiowania — jedyny JavaScript wtyczki, i tylko na tym ekranie panelu.
	 *
	 * Bez niego wszystko działa: adresy i treść maila leżą w polach, które zaznaczają się
	 * całe jednym kliknięciem. Przycisk jest skrótem, nie warunkiem.
	 */
	protected static function skrypt_kopiowania() {
		wp_register_script( 'jawnosc-cen-kopiowanie', false, [], JAWNOSC_CEN_VERSION, true );
		wp_enqueue_script( 'jawnosc-cen-kopiowanie' );
		wp_add_inline_script( 'jawnosc-cen-kopiowanie', self::js_kopiowania() );
	}

	/**
	 * Treść skryptu kopiowania. Osobno od kolejkowania, żeby test mógł ją sprawdzić
	 * bez uruchamiania WordPressa.
	 *
	 * @return string
	 */
	public static function js_kopiowania() {
		return <<<'JS'
document.addEventListener( 'click', function ( e ) {
	var przycisk = e.target && e.target.closest ? e.target.closest( '.jc-kopiuj' ) : null;
	if ( ! przycisk ) { return; }
	var pole = document.getElementById( przycisk.getAttribute( 'data-cel' ) );
	if ( ! pole ) { return; }
	var potwierdz = function () {
		var byl = przycisk.textContent;
		przycisk.textContent = 'Skopiowano';
		setTimeout( function () { przycisk.textContent = byl; }, 1500 );
	};
	var recznie = function () {
		pole.focus();
		pole.select();
		try { if ( document.execCommand( 'copy' ) ) { potwierdz(); } } catch ( err ) {}
	};
	if ( navigator.clipboard && navigator.clipboard.writeText ) {
		navigator.clipboard.writeText( pole.value ).then( potwierdz, recznie );
	} else {
		recznie();
	}
} );
JS;
	}

	// -------------------- drobne --------------------

	protected static function przycisk( $akcja, $etykieta, $klasa ) {
		printf(
			'<form method="post" action="%s" style="display:inline">%s'
			. '<input type="hidden" name="action" value="%s">'
			. '<button type="submit" class="button button-%s">%s</button></form>',
			esc_url( admin_url( 'admin-post.php' ) ),
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_nonce_field() zwraca gotowe, bezpieczne pola formularza
			wp_nonce_field( self::NONCE, '_wpnonce', true, false ),
			esc_attr( $akcja ),
			esc_attr( $klasa ),
			esc_html( $etykieta )
		);
	}

	protected static function wiersz( $etykieta, $wartosc ) {
		printf(
			'<tr><th style="width:280px;text-align:left">%s</th><td>%s</td></tr>',
			esc_html( $etykieta ),
			esc_html( (string) $wartosc )
		);
	}

	protected static function wiersz_url( $etykieta, $url ) {
		self::wiersz_pole( $etykieta, $url, true );
	}

	/**
	 * Wartość w polu tylko do odczytu, z przyciskiem kopiowania.
	 *
	 * Wcześniej adresy były samym odnośnikiem w znaczniku kodu. Taki adres zaznacza się myszką
	 * i łatwo przy tym uciąć ostatni znak — a adres zgłoszony portalowi z obciętym znakiem
	 * wygląda jak awaria wtyczki i kosztuje tydzień korespondencji. Pole zaznacza się całe
	 * jednym kliknięciem, także bez JavaScriptu.
	 *
	 * @param string $etykieta
	 * @param string $wartosc
	 * @param bool   $z_odnosnikiem Czy dołożyć „otwórz" (tylko dla adresów).
	 */
	protected static function wiersz_pole( $etykieta, $wartosc, $z_odnosnikiem = false ) {
		$id = 'jc-pole-' . ( ++self::$licznik_pol );
		printf(
			'<tr><th style="width:280px;text-align:left">%s</th>'
			. '<td><span style="display:flex;align-items:center;gap:8px;max-width:640px">'
			. '<input type="text" readonly id="%s" class="code" value="%s" onfocus="this.select()" '
			. 'style="flex:1 1 auto;min-width:0">'
			. '<button type="button" class="button button-small jc-kopiuj" data-cel="%s">Skopiuj</button>%s'
			. '</span></td></tr>',
			esc_html( $etykieta ),
			esc_attr( $id ),
			esc_attr( $wartosc ),
			esc_attr( $id ),
			$z_odnosnikiem
				? '<a href="' . esc_url( $wartosc ) . '" target="_blank" rel="noopener" '
					. 'style="white-space:nowrap">otwórz</a>'
				: ''
		);
	}
}
