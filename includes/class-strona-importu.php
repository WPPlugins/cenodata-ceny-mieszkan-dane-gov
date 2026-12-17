<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Ekran „Import cennika": wczytanie pliku, podgląd planu, zapis po potwierdzeniu.
 *
 * Dwa kroki, nie jeden. Cennik zmienia ceny wszystkich lokali naraz i nie ma po tym cofnięcia
 * innego niż ręczne poprawianie — więc między wybraniem pliku a zapisem musi być ekran, na
 * którym widać co do wiersza, co się stanie. Plan leży w tym czasie w transiencie, nie w bazie.
 */
class Jawnosc_Cen_Strona_Importu {

	const SLUG       = 'jawnosc-cen-import';
	const NONCE      = 'jawnosc_cen_import';
	const TRANSIENT  = 'jawnosc_cen_plan_importu_';
	/** Ile wierszy pokazujemy na ekranie — reszta jest policzona w podsumowaniu. */
	const MAX_WIDOCZNYCH = 300;
	/** Większego cennika nie przyjmujemy; to i tak kilkadziesiąt tysięcy wierszy. */
	const MAX_BAJTOW = 8388608;

	public static function init() {
		add_action( 'admin_menu', [ __CLASS__, 'menu' ] );
		add_action( 'admin_post_jawnosc_cen_import_podglad', [ __CLASS__, 'akcja_podglad' ] );
		add_action( 'admin_post_jawnosc_cen_import_zapisz', [ __CLASS__, 'akcja_zapisz' ] );
	}

	public static function menu() {
		add_submenu_page(
			'edit.php?post_type=' . Jawnosc_Cen_Typy_Tresci::CPT_INWESTYCJA,
			'Import cennika',
			'Import cennika',
			Jawnosc_Cen_Uprawnienia::ZDOLNOSC,
			self::SLUG,
			[ __CLASS__, 'render' ]
		);
	}

	public static function url_strony() {
		return admin_url( 'edit.php?post_type=' . Jawnosc_Cen_Typy_Tresci::CPT_INWESTYCJA . '&page=' . self::SLUG );
	}

	// -------------------- akcje --------------------

	/**
	 * Krok 1: plik → plan. Nic nie jest zapisywane.
	 */
	public static function akcja_podglad() {
		self::sprawdz_dostep();

		// Nonce i uprawnienie sprawdza self::sprawdz_dostep() w linii wyżej — przez
		// check_admin_referer( self::NONCE ). Analizator nie zagląda do wnętrza metody
		// pomocniczej, stąd adnotacje przy każdym czytaniu $_POST w tej akcji.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- sprawdzone w sprawdz_dostep()
		$inwestycja_id = isset( $_POST['inwestycja'] ) ? (int) $_POST['inwestycja'] : 0;
		if ( $inwestycja_id < 1 || get_post_type( $inwestycja_id ) !== Jawnosc_Cen_Typy_Tresci::CPT_INWESTYCJA ) {
			self::wroc( 'error', 'Wybierz inwestycję, której dotyczy cennik.' );
		}

		// Ten sam formularz obsługuje pobranie wzoru — inaczej przycisk „pobierz" musiałby żyć
		// w osobnym formularzu i nie wiedziałby, którą inwestycję wybrano w rozwijanej liście.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- sprawdzone w sprawdz_dostep()
		if ( isset( $_POST['wzor'] ) ) {
			self::wyslij_wzor( $inwestycja_id );
		}

		// Tablicy z $_FILES nie da się sensownie „odkazić" hurtem, bo każdy jej element znaczy
		// coś innego. Każdy używany element jest sprawdzany osobno niżej: `error` porównujemy
		// ze stałą UPLOAD_ERR_OK, `tmp_name` przepuszczamy przez is_uploaded_file(), `size`
		// rzutujemy na liczbę, a `name` przez sanitize_file_name() — rozszerzenie z tej nazwy
		// Jawnosc_Cen_Arkusz przycina u siebie do liter i cyfr.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce w sprawdz_dostep(), elementy walidowane niżej
		$plik = isset( $_FILES['cennik'] ) ? $_FILES['cennik'] : null;
		if ( ! $plik || ! isset( $plik['error'] ) || $plik['error'] !== UPLOAD_ERR_OK ) {
			self::wroc( 'error', 'Nie udało się odebrać pliku: ' . self::opis_bledu_wysylki( $plik['error'] ?? null ) );
		}
		if ( ! is_uploaded_file( $plik['tmp_name'] ) ) {
			self::wroc( 'error', 'Odebrany plik nie pochodzi z wysyłki formularza.' );
		}
		if ( (int) $plik['size'] > self::MAX_BAJTOW ) {
			self::wroc( 'error', sprintf( 'Plik jest większy niż %s.', size_format( self::MAX_BAJTOW ) ) );
		}

		$tresc = file_get_contents( $plik['tmp_name'] );
		if ( $tresc === false ) {
			self::wroc( 'error', 'Pliku nie udało się odczytać z katalogu tymczasowego.' );
		}

		try {
			$arkusz = Jawnosc_Cen_Arkusz::wczytaj( $tresc, (string) $plik['name'] );
			$plan   = Jawnosc_Cen_Import::plan(
				$arkusz,
				Jawnosc_Cen_Import::istniejace_lokale( $inwestycja_id ),
				(string) get_the_title( $inwestycja_id )
			);
		} catch ( \Throwable $e ) {
			self::wroc( 'error', $e->getMessage() );
			return;
		}

		$plan['inwestycja']    = $inwestycja_id;
		$plan['nazwa_pliku']   = sanitize_file_name( (string) $plik['name'] );
		$plan['czas']          = current_time( Jawnosc_Cen_Pola::FORMAT_DATY );

		set_transient( self::klucz_transienta(), $plan, HOUR_IN_SECONDS );

		wp_safe_redirect( add_query_arg( 'plan', '1', self::url_strony() ) );
		exit;
	}

	/**
	 * Krok 2: zapis planu, który użytkownik przed chwilą obejrzał.
	 */
	public static function akcja_zapisz() {
		self::sprawdz_dostep();

		$plan = get_transient( self::klucz_transienta() );
		if ( ! is_array( $plan ) ) {
			self::wroc( 'error', 'Plan importu wygasł — wczytaj plik jeszcze raz.' );
			return;
		}

		delete_transient( self::klucz_transienta() );

		$wynik = Jawnosc_Cen_Import::zastosuj( $plan, (int) $plan['inwestycja'] );

		$tresc = sprintf(
			'Import zakończony: zmieniono %d lokal(i), dodano %d nowych.',
			$wynik['zapisane'],
			$wynik['utworzone']
		);

		self::wroc( $wynik['bledy'] ? 'warning' : 'success', $tresc, $wynik['bledy'] );
	}

	/**
	 * Wzór pliku: nagłówki plus obecne ceny lokali tej inwestycji.
	 *
	 * To nie jest ozdoba, tylko sedno obiegu: klient pobiera dzisiejszy cennik, poprawia go
	 * w Excelu i wczytuje z powrotem. Identyfikatory są wtedy te, które wtyczka zna, więc
	 * nic nie trzeba dopasowywać ręcznie.
	 *
	 * Nagłówki i wartości bierzemy z {@see Jawnosc_Cen_Import}, bo to import decyduje, jak
	 * nazywają się kolumny — gdyby ekran miał własną listę, mogłaby się od tamtej oddalić.
	 */
	protected static function wyslij_wzor( $inwestycja_id ) {
		$naglowki = Jawnosc_Cen_Import::naglowki_wzoru();
		$wiersze  = [];

		foreach ( Jawnosc_Cen_Import::istniejace_lokale( $inwestycja_id ) as $lokal ) {
			$wiersze[] = Jawnosc_Cen_Import::wiersz_wzoru( $lokal );
		}

		$nazwa = 'cennik-' . sanitize_title( get_the_title( $inwestycja_id ) ) . '-' . current_time( 'Y-m-d' ) . '.csv';

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $nazwa . '"' );

		// Zapis idzie na `php://output`, czyli wprost do przeglądarki — to nie jest plik na dysku,
		// więc `WP_Filesystem` nie ma tu czego zastąpić: operuje na ścieżkach, a tej nie ma.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- strumień wyjściowy odpowiedzi HTTP, nie plik
		$out = fopen( 'php://output', 'w' );
		// BOM — bez niego Excel pokazuje polskie znaki jako krzaki, tak samo jak w pliku dla portalu.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- zapis do strumienia odpowiedzi, uzasadnienie wyżej
		fwrite( $out, "\xEF\xBB\xBF" );
		// Znak ucieczki pusty, tak samo jak przy czytaniu w Jawnosc_Cen_Arkusz — inaczej
		// identyfikator z backslashem wyszedłby zapisany inaczej, niż zostanie przeczytany,
		// i wczytanie własnego wzoru nie dopasowałoby lokalu.
		fputcsv( $out, $naglowki, ';', '"', '' );
		foreach ( $wiersze as $wiersz ) {
			fputcsv( $out, $wiersz, ';', '"', '' );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- domknięcie strumienia odpowiedzi, uzasadnienie wyżej
		fclose( $out );
		exit;
	}

	// -------------------- widok --------------------

	public static function render() {
		if ( ! current_user_can( Jawnosc_Cen_Uprawnienia::ZDOLNOSC ) ) {
			return;
		}

		echo '<div class="wrap">';
		echo '<h1>Import cennika</h1>';

		self::komunikat();

		// Sam widok. `plan` w adresie jest tylko przełącznikiem ekranu po przekierowaniu, nie
		// zmienia niczego w bazie, a plan do pokazania bierzemy z transienta przypisanego do
		// bieżącego użytkownika — nie z adresu. Nonce przy wyświetlaniu nie ma czego chronić.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- odczyt widoku, dane z transienta użytkownika
		$plan = isset( $_GET['plan'] ) ? get_transient( self::klucz_transienta() ) : null;

		if ( is_array( $plan ) ) {
			self::widok_planu( $plan );
		} else {
			self::widok_formularza();
		}

		echo '</div>';
	}

	protected static function widok_formularza() {
		$inwestycje = get_posts( [
			'post_type'      => Jawnosc_Cen_Typy_Tresci::CPT_INWESTYCJA,
			'posts_per_page' => -1,
			'post_status'    => 'publish',
			'orderby'        => 'title',
			'order'          => 'ASC',
		] );

		if ( ! $inwestycje ) {
			echo '<div class="notice notice-warning inline"><p>Nie ma jeszcze żadnej inwestycji. '
				. 'Dodaj inwestycję, zanim wczytasz cennik — lokale muszą mieć gdzie trafić.</p></div>';
			return;
		}

		echo '<p class="description" style="max-width:900px">Wczytaj cennik z pliku CSV albo XLSX. '
			. 'Plik rozpoznawany jest po nagłówkach kolumn, a <strong>pusta komórka niczego nie zmienia</strong> — '
			. 'cennik z samymi cenami nie ruszy statusów ani powierzchni. '
			. 'Zanim cokolwiek zostanie zapisane, zobaczysz, co się zmieni w każdym wierszu.</p>';

		printf(
			'<form method="post" action="%s" enctype="multipart/form-data">%s'
			. '<input type="hidden" name="action" value="jawnosc_cen_import_podglad">',
			esc_url( admin_url( 'admin-post.php' ) ),
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_nonce_field() zwraca gotowe pola formularza
			wp_nonce_field( self::NONCE, '_wpnonce', true, false )
		);

		echo '<table class="form-table" role="presentation"><tbody>';

		echo '<tr><th scope="row"><label for="jc-inwestycja">Inwestycja</label></th><td>';
		echo '<select name="inwestycja" id="jc-inwestycja">';
		foreach ( $inwestycje as $inwestycja ) {
			printf(
				'<option value="%d">%s</option>',
				(int) $inwestycja->ID,
				esc_html( $inwestycja->post_title )
			);
		}
		echo '</select>';
		echo '<p class="description">Lokale z pliku trafią do tej inwestycji. Jeżeli plik ma kolumnę '
			. '„Inwestycja", wiersze z inną nazwą zostaną odrzucone.</p>';
		echo '</td></tr>';

		echo '<tr><th scope="row"><label for="jc-cennik">Plik</label></th><td>';
		echo '<input type="file" name="cennik" id="jc-cennik" accept=".csv,.xlsx,.txt" required>';
		printf(
			'<p class="description">CSV albo XLSX, najwyżej %s. '
			. 'Polski Excel zapisuje CSV ze średnikami i w Windows-1250 — oba warianty są rozpoznawane.</p>',
			esc_html( size_format( self::MAX_BAJTOW ) )
		);
		echo '</td></tr>';

		echo '</tbody></table>';

		echo '<p><button type="submit" class="button button-primary">Wczytaj i pokaż, co się zmieni</button> '
			// formnovalidate, bo pole pliku jest wymagane do wczytania, a do pobrania wzoru nie.
			. '<button type="submit" name="wzor" value="1" class="button" formnovalidate>'
			. 'Pobierz dzisiejszy cennik jako CSV</button></p>';
		echo '<p class="description" style="max-width:900px">Najprostszy obieg: pobierz dzisiejszy '
			. 'cennik, popraw ceny w Excelu, wczytaj ten sam plik z powrotem. Identyfikatory są wtedy '
			. 'te, które wtyczka zna, więc nic nie trzeba dopasowywać ręcznie.</p>';
		echo '</form>';

		self::widok_kolumn();
	}

	/**
	 * Które nagłówki wtyczka rozumie. Bez tej tabeli pierwszy import to zgadywanka.
	 */
	protected static function widok_kolumn() {
		echo '<h2>Kolumny, które wtyczka rozpoznaje</h2>';
		echo '<p class="description" style="max-width:900px">Wielkość liter, ogonki i znaki '
			. 'przestankowe nie mają znaczenia. Kolumna <strong>Identyfikator lokalu</strong> jest '
			. 'konieczna — po niej wiersz jest dopasowywany do lokalu w panelu. Kolumny spoza tej '
			. 'listy są pomijane i wypisane po wczytaniu pliku.</p>';

		echo '<table class="widefat striped" style="max-width:900px"><thead><tr>'
			. '<th>Kolumna</th><th>Przyjmowane nagłówki</th></tr></thead><tbody>';
		foreach ( Jawnosc_Cen_Import::kolumny() as $kolumna ) {
			$aliasy = array_map( 'esc_html', array_slice( (array) $kolumna['aliasy'], 0, 6 ) );
			printf(
				'<tr><td><strong>%s</strong></td><td><code>%s</code></td></tr>',
				esc_html( $kolumna['etykieta'] ),
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- każdy alias escapowany osobno wyżej, sklejamy je znacznikami
				implode( '</code>, <code>', $aliasy )
			);
		}
		echo '</tbody></table>';

		echo '<p class="description" style="max-width:900px">Daty obowiązywania cen (pola E4 i E6) '
			. 'nie są wczytywane — wtyczka ustawia je sama w chwili, gdy kwota naprawdę się zmieni. '
			. 'Pozycje z grup F, G i H (pomieszczenia przynależne, prawa, świadczenia) też nie: '
			. 'wiersze eksportu, które ich dotyczą, zostaną rozpoznane i pominięte.</p>';
	}

	/**
	 * @param array $plan
	 */
	protected static function widok_planu( array $plan ) {
		$p       = (array) $plan['podsumowanie'];
		$do_zapisu = (int) $p[ Jawnosc_Cen_Import::STAN_NOWY ] + (int) $p[ Jawnosc_Cen_Import::STAN_ZMIANA ];

		printf(
			'<p class="description">Plik <code>%s</code>, inwestycja <strong>%s</strong>, wczytany %s. '
			. '<strong>Jeszcze nic nie zostało zapisane.</strong></p>',
			esc_html( (string) $plan['nazwa_pliku'] ),
			esc_html( (string) get_the_title( (int) $plan['inwestycja'] ) ),
			esc_html( (string) $plan['czas'] )
		);

		echo '<table class="widefat striped" style="max-width:700px;margin-bottom:12px"><tbody>';
		self::wiersz_liczby( 'Nowe lokale', (int) $p[ Jawnosc_Cen_Import::STAN_NOWY ] );
		self::wiersz_liczby( 'Lokale ze zmianami', (int) $p[ Jawnosc_Cen_Import::STAN_ZMIANA ] );
		self::wiersz_liczby( 'Bez zmian', (int) $p[ Jawnosc_Cen_Import::STAN_BEZ_ZMIAN ] );
		self::wiersz_liczby( 'Pominięte wiersze', (int) $p[ Jawnosc_Cen_Import::STAN_POMINIETY ] );
		self::wiersz_liczby( 'Odrzucone wiersze', (int) $p[ Jawnosc_Cen_Import::STAN_ODRZUCONY ] );
		echo '</tbody></table>';

		if ( $plan['nierozpoznane'] ) {
			printf(
				'<div class="notice notice-warning inline" style="max-width:900px"><p>'
				. '<strong>Nagłówki pominięte:</strong> %s. Jeżeli któryś z nich miał być wczytany, '
				. 'zmień jego nazwę w pliku na jedną z rozpoznawanych.</p></div>',
				esc_html( implode( ', ', array_slice( (array) $plan['nierozpoznane'], 0, 20 ) ) )
			);
		}
		if ( ! empty( $plan['poza_zakresem'] ) ) {
			printf(
				'<p class="description" style="max-width:900px">Kolumn spoza zakresu importu: %d '
				. '(dane firmy, dane inwestycji, pozycje przynależne). To normalna część pliku '
				. 'wyeksportowanego dla portalu — wczytywane są z niego ceny lokali.</p>',
				count( (array) $plan['poza_zakresem'] )
			);
		}
		foreach ( (array) $plan['uwagi'] as $uwaga ) {
			printf( '<div class="notice notice-warning inline" style="max-width:900px"><p>%s</p></div>', esc_html( $uwaga ) );
		}

		self::tabela_wierszy( $plan );

		echo '<p style="margin-top:16px">';
		if ( $do_zapisu > 0 ) {
			printf(
				'<form method="post" action="%s" style="display:inline">%s'
				. '<input type="hidden" name="action" value="jawnosc_cen_import_zapisz">'
				. '<button type="submit" class="button button-primary">Zapisz: %d lokal(i)</button></form> ',
				esc_url( admin_url( 'admin-post.php' ) ),
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_nonce_field() zwraca gotowe pola formularza
				wp_nonce_field( self::NONCE, '_wpnonce', true, false ),
				(int) $do_zapisu
			);
		} else {
			echo '<em>Nie ma czego zapisywać — żaden wiersz nie zmienia danych.</em> ';
		}
		printf( '<a class="button" href="%s">Odrzuć i wczytaj inny plik</a>', esc_url( self::url_strony() ) );
		echo '</p>';
	}

	/**
	 * @param array $plan
	 */
	protected static function tabela_wierszy( array $plan ) {
		$kolumny  = Jawnosc_Cen_Import::kolumny();
		$ciekawe  = [ Jawnosc_Cen_Import::STAN_NOWY, Jawnosc_Cen_Import::STAN_ZMIANA, Jawnosc_Cen_Import::STAN_ODRZUCONY ];
		$pokazane = 0;

		// Ile wierszy w ogóle jest warte pokazania — potrzebne, żeby nie napisać „lista ucięta"
		// przy pliku, który ma dokładnie tyle wierszy, ile się mieści.
		$ciekawych = 0;
		foreach ( (array) $plan['wiersze'] as $w ) {
			if ( in_array( $w['stan'], $ciekawe, true ) ) {
				$ciekawych++;
			}
		}

		echo '<table class="widefat striped"><thead><tr>'
			. '<th style="width:70px">Wiersz</th><th style="width:200px">Lokal</th>'
			. '<th style="width:130px">Co się stanie</th><th>Szczegóły</th></tr></thead><tbody>';

		foreach ( (array) $plan['wiersze'] as $w ) {
			if ( ! in_array( $w['stan'], $ciekawe, true ) ) {
				continue;
			}
			if ( $pokazane >= self::MAX_WIDOCZNYCH ) {
				break;
			}
			$pokazane++;

			printf(
				'<tr><td>%d</td><td><strong>%s</strong></td><td>%s</td><td>%s</td></tr>',
				(int) $w['numer'],
				esc_html( (string) $w['identyfikator'] ),
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- etykieta stanu składana niżej, z własnych stałych
				self::etykieta_stanu( (string) $w['stan'] ),
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- szczegóły escapowane w metodzie
				self::szczegoly( $w, $kolumny )
			);
		}

		if ( ! $pokazane ) {
			echo '<tr><td colspan="4"><em>Żaden wiersz nie wnosi zmian i żaden nie został odrzucony.</em></td></tr>';
		}
		echo '</tbody></table>';

		$pominiete = (int) $plan['podsumowanie'][ Jawnosc_Cen_Import::STAN_BEZ_ZMIAN ]
			+ (int) $plan['podsumowanie'][ Jawnosc_Cen_Import::STAN_POMINIETY ];
		if ( $pominiete > 0 ) {
			printf(
				'<p class="description">Nie pokazano %d wiersz(y) bez zmian i pominiętych.</p>',
				(int) $pominiete
			);
		}
		if ( $ciekawych > $pokazane ) {
			printf(
				'<p class="description">Lista ucięta po %d wierszach — zapis obejmie wszystkie %d.</p>',
				(int) $pokazane,
				(int) $ciekawych
			);
		}
	}

	/**
	 * @param string $stan
	 * @return string
	 */
	protected static function etykieta_stanu( $stan ) {
		$opisy = [
			Jawnosc_Cen_Import::STAN_NOWY      => [ 'nowy lokal', '#007017' ],
			Jawnosc_Cen_Import::STAN_ZMIANA    => [ 'zmiana', '#996800' ],
			Jawnosc_Cen_Import::STAN_ODRZUCONY => [ 'odrzucony', '#b32d2e' ],
			Jawnosc_Cen_Import::STAN_POMINIETY => [ 'pominięty', '#646970' ],
			Jawnosc_Cen_Import::STAN_BEZ_ZMIAN => [ 'bez zmian', '#646970' ],
		];
		$o = $opisy[ $stan ] ?? [ $stan, '#646970' ];
		return sprintf( '<span style="color:%s;font-weight:600">%s</span>', esc_attr( $o[1] ), esc_html( $o[0] ) );
	}

	/**
	 * @param array $w
	 * @param array $kolumny
	 * @return string
	 */
	protected static function szczegoly( array $w, array $kolumny ) {
		if ( $w['stan'] === Jawnosc_Cen_Import::STAN_ODRZUCONY ) {
			return '<span style="color:#b32d2e">' . esc_html( (string) $w['powod'] ) . '</span>';
		}

		$czesci = [];

		if ( $w['stan'] === Jawnosc_Cen_Import::STAN_NOWY ) {
			foreach ( (array) $w['wartosci'] as $klucz => $wartosc ) {
				if ( empty( $kolumny[ $klucz ]['pole'] ) ) {
					continue;
				}
				$czesci[] = esc_html( $kolumny[ $klucz ]['etykieta'] . ': ' . self::pokaz( $wartosc ) );
			}
			if ( ! $czesci ) {
				$czesci[] = '<em>' . esc_html( 'sam identyfikator — lokal powstanie bez cen' ) . '</em>';
			}
		} else {
			foreach ( (array) $w['zmiany'] as $klucz => $para ) {
				$czesci[] = sprintf(
					'%s: %s → <strong>%s</strong>',
					esc_html( $kolumny[ $klucz ]['etykieta'] ),
					esc_html( self::pokaz( $para[0] ) ),
					esc_html( self::pokaz( $para[1] ) )
				);
			}
		}

		foreach ( (array) $w['uwagi'] as $uwaga ) {
			$czesci[] = '<span style="color:#996800">' . esc_html( $uwaga ) . '</span>';
		}

		return implode( '<br>', $czesci );
	}

	/**
	 * Kwota do pokazania na ekranie planu.
	 *
	 * Separatory wpisane jawnie, a nie wzięte z `number_format_i18n()`. Ta funkcja czyta je
	 * z tłumaczenia WordPressa, a w polskim `thousands_sep` i `decimal_point` **oba** bywają
	 * przecinkiem — wtedy 12 900 zł wychodzi jako „12,900,00" i nie da się odczytać, gdzie są
	 * grosze. Przy ekranie, na którym zatwierdza się zmianę ceny wszystkich lokali naraz, to
	 * nie jest kosmetyka.
	 *
	 * Tak samo formatują kwoty metaboks historii i kolumna ceny na liście lokali, więc ta
	 * zmiana nie wprowadza nowej konwencji, tylko usuwa jedyny wyjątek. Dodatkowo wynik
	 * przestaje zależeć od kompletności tłumaczeń na instalacji klienta.
	 *
	 * @param mixed $wartosc
	 * @return string
	 */
	protected static function pokaz( $wartosc ) {
		if ( $wartosc === null || $wartosc === '' ) {
			return '—';
		}
		if ( is_float( $wartosc ) || is_int( $wartosc ) ) {
			return number_format( (float) $wartosc, 2, ',', ' ' );
		}
		return (string) $wartosc;
	}

	protected static function wiersz_liczby( $etykieta, $ile ) {
		printf(
			'<tr><th style="width:260px;text-align:left">%s</th><td><strong>%d</strong></td></tr>',
			esc_html( $etykieta ),
			(int) $ile
		);
	}

	// -------------------- drobne --------------------

	protected static function klucz_transienta() {
		return self::TRANSIENT . get_current_user_id();
	}

	/**
	 * Komunikat po przekierowaniu — też osobno dla każdego użytkownika.
	 *
	 * Wspólny klucz znaczyłby, że dwóch administratorów importujących w tej samej minucie
	 * widzi komunikaty po sobie: nazwę cudzego pliku i powody odrzucenia cudzych wierszy
	 * z identyfikatorami lokali. Plan importu leży w transiencie po użytkowniku od początku,
	 * komunikat był jedynym miejscem, gdzie o tym zapomniałem.
	 */
	protected static function klucz_komunikatu() {
		return 'jawnosc_cen_komunikat_importu_' . get_current_user_id();
	}

	/**
	 * Uprawnienie i nonce dla akcji zapisujących. **Musi być pierwszym wywołaniem w każdej
	 * akcji** — stąd adnotacje `phpcs:ignore` przy czytaniu `$_POST`: analizator nie widzi
	 * `check_admin_referer()` ukrytego w metodzie pomocniczej, a rozsypanie tego sprawdzenia
	 * po akcjach dawałoby czystszy wynik narzędzia za cenę akcji, w której ktoś je kiedyś
	 * pominie.
	 */
	protected static function sprawdz_dostep() {
		if ( ! current_user_can( Jawnosc_Cen_Uprawnienia::ZDOLNOSC ) ) {
			wp_die( 'Brak uprawnień.' );
		}
		check_admin_referer( self::NONCE );
	}

	/**
	 * @param string   $typ
	 * @param string   $tresc
	 * @param string[] $bledy
	 */
	protected static function wroc( $typ, $tresc, array $bledy = [] ) {
		set_transient( self::klucz_komunikatu(), [
			'typ'   => $typ,
			'tresc' => $tresc,
			'bledy' => $bledy,
		], 120 );
		wp_safe_redirect( self::url_strony() );
		exit;
	}

	protected static function komunikat() {
		$k = get_transient( self::klucz_komunikatu() );
		if ( ! is_array( $k ) ) {
			return;
		}
		delete_transient( self::klucz_komunikatu() );

		printf(
			'<div class="notice notice-%s"><p>%s</p>',
			esc_attr( $k['typ'] ),
			esc_html( $k['tresc'] )
		);
		if ( ! empty( $k['bledy'] ) ) {
			echo '<ul style="list-style:disc;margin-left:24px">';
			foreach ( array_slice( (array) $k['bledy'], 0, 20 ) as $blad ) {
				echo '<li>' . esc_html( $blad ) . '</li>';
			}
			echo '</ul>';
		}
		echo '</div>';
	}

	/**
	 * @param int|null $kod
	 * @return string
	 */
	protected static function opis_bledu_wysylki( $kod ) {
		$opisy = [
			UPLOAD_ERR_INI_SIZE   => 'plik jest większy niż pozwala ustawienie serwera upload_max_filesize',
			UPLOAD_ERR_FORM_SIZE  => 'plik jest większy niż pozwala formularz',
			UPLOAD_ERR_PARTIAL    => 'plik dotarł tylko w części',
			UPLOAD_ERR_NO_FILE    => 'nie wybrano pliku',
			UPLOAD_ERR_NO_TMP_DIR => 'serwer nie ma katalogu tymczasowego',
			UPLOAD_ERR_CANT_WRITE => 'serwer nie mógł zapisać pliku tymczasowego',
			UPLOAD_ERR_EXTENSION  => 'wysyłkę zatrzymało rozszerzenie PHP',
		];
		return $opisy[ $kod ] ?? 'nieznany błąd wysyłki';
	}
}
