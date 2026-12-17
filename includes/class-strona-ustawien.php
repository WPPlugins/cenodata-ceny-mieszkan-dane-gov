<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Ekran „Dane spółki" — grupy A, B i C załącznika oraz ustawienia wtyczki.
 *
 * ⚠ Dlaczego nie przez ACF. Strony ustawień w ACF (acf_add_options_sub_page) to funkcja
 * **ACF PRO**. W darmowym ACF tej funkcji nie ma, a wtyczka ma stać na darmowym. Wcześniejsza
 * wersja wołała ją za `function_exists()`, więc na darmowym ACF ekran po prostu się nie
 * pojawiał — i nic o tym nie mówiło. Dane podmiotu obowiązanego nie dawały się wpisać
 * z panelu w ogóle, choć plik generował się poprawnie, gdy wartości wstawiło się inaczej.
 * Tego typu brak jest gorszy od błędu: nie krzyczy, tylko czeka, aż ktoś zauważy pusty ekran.
 *
 * Ten ekran rysuje zwykły `add_submenu_page()` z definicji `Jawnosc_Cen_Pola_ACF::definicja_ustawien()`,
 * czyli z tej samej tablicy, którą dostaje ACF. Nie ma więc drugiej listy pól do utrzymania:
 * pole dopisane w definicji pojawia się tutaj samo.
 *
 * Wartości trafiają tam, gdzie dotąd — przez `update_field( …, 'option' )` — więc dla reszty
 * wtyczki nic się nie zmienia, a dane wpisane wcześniej zostają na miejscu.
 */
class Jawnosc_Cen_Strona_Ustawien {

	const SLUG  = 'jawnosc-cen-ustawienia';
	const NONCE = 'jawnosc_cen_ustawienia_zapis';

	/** Typy pól, które ten ekran potrafi narysować. */
	const OBSLUGIWANE = [ 'tab', 'text', 'email', 'url', 'select', 'true_false' ];

	public static function init() {
		add_action( 'admin_menu', [ __CLASS__, 'menu' ] );
		add_action( 'admin_post_jawnosc_cen_zapisz_ustawienia', [ __CLASS__, 'zapisz' ] );
	}

	public static function menu() {
		add_submenu_page(
			'edit.php?post_type=' . Jawnosc_Cen_Typy_Tresci::CPT_INWESTYCJA,
			'Dane spółki i ustawienia raportowania',
			'Dane spółki',
			Jawnosc_Cen_Uprawnienia::ZDOLNOSC,
			self::SLUG,
			[ __CLASS__, 'render' ]
		);
	}

	public static function url_strony() {
		return admin_url( 'edit.php?post_type=' . Jawnosc_Cen_Typy_Tresci::CPT_INWESTYCJA . '&page=' . self::SLUG );
	}

	/**
	 * Pola z definicji, bez zakładek i bez pozycji bez nazwy.
	 *
	 * @return array[]
	 */
	public static function pola() {
		$out = [];
		foreach ( self::definicja() as $pole ) {
			if ( empty( $pole['name'] ) || ( $pole['type'] ?? '' ) === 'tab' ) {
				continue;
			}
			$out[] = $pole;
		}
		return $out;
	}

	/**
	 * @return array[] surowa lista pól z definicji, łącznie z zakładkami
	 */
	protected static function definicja() {
		$grupa = Jawnosc_Cen_Pola_ACF::definicja_ustawien();
		return isset( $grupa['fields'] ) && is_array( $grupa['fields'] ) ? $grupa['fields'] : [];
	}

	// -------------------- zapis --------------------

	/**
	 * Oczyszczenie jednej wartości stosownie do typu pola.
	 *
	 * Wydzielone i publiczne, bo to jedyne miejsce, w którym dane z formularza zamieniają się
	 * w dane wtyczki — i jedyne, które warto sprawdzić testem bez uruchamiania panelu.
	 *
	 * @param array  $pole     definicja pola
	 * @param mixed  $wartosc  wartość z formularza (już po wp_unslash)
	 * @return mixed
	 */
	public static function oczysc( array $pole, $wartosc ) {
		$typ = $pole['type'] ?? 'text';

		if ( $typ === 'true_false' ) {
			return $wartosc ? 1 : 0;
		}
		if ( $typ === 'email' ) {
			$v = sanitize_email( (string) $wartosc );
			return $v ? $v : '';
		}
		if ( $typ === 'url' ) {
			$v = trim( (string) $wartosc );
			return $v === '' ? '' : esc_url_raw( $v );
		}
		if ( $typ === 'select' ) {
			$v = sanitize_text_field( (string) $wartosc );
			$dozwolone = array_keys( (array) ( $pole['choices'] ?? [] ) );
			// Wartość spoza listy odrzucamy w całości — do pliku mają iść tylko nazwy
			// z zamkniętego słownika, żeby literówka nie poszła do portalu.
			return in_array( $v, array_map( 'strval', $dozwolone ), true ) ? $v : '';
		}
		return sanitize_text_field( (string) $wartosc );
	}

	public static function zapisz() {
		if ( ! current_user_can( Jawnosc_Cen_Uprawnienia::ZDOLNOSC ) ) {
			wp_die( 'Brak uprawnień.' );
		}
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE ) ) {
			wp_die( 'Nieaktualny formularz. Odśwież stronę i spróbuj jeszcze raz.' );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce sprawdzony linijkę wyżej
		$dane = isset( $_POST['jc'] ) && is_array( $_POST['jc'] )
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- j.w.
			? map_deep( wp_unslash( $_POST['jc'] ), 'sanitize_text_field' )
			: [];

		$zapisanych = 0;
		foreach ( self::pola() as $pole ) {
			$nazwa = $pole['name'];

			// Pola tylko do odczytu (np. ExtIdent zbioru) nie przychodzą z formularza i nie
			// wolno ich nadpisać pustką — portal zaimportował już zbiór pod tym identyfikatorem.
			if ( ! empty( $pole['readonly'] ) ) {
				continue;
			}

			$surowa = $dane[ $nazwa ] ?? ( ( $pole['type'] ?? '' ) === 'true_false' ? 0 : '' );
			update_field( $nazwa, self::oczysc( $pole, $surowa ), Jawnosc_Cen_Plugin::MAGAZYN_USTAWIEN );
			$zapisanych++;
		}

		Jawnosc_Cen_Log::zapisz( sprintf( 'Zapisano ustawienia z panelu (%d pól).', $zapisanych ) );

		wp_safe_redirect( add_query_arg( 'jc_zapisano', '1', self::url_strony() ) );
		exit;
	}

	// -------------------- widok --------------------

	public static function render() {
		if ( ! current_user_can( Jawnosc_Cen_Uprawnienia::ZDOLNOSC ) ) {
			return;
		}

		echo '<div class="wrap">';
		echo '<h1>Dane spółki i ustawienia raportowania</h1>';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- tylko komunikat po przekierowaniu, nic nie zmienia
		if ( isset( $_GET['jc_zapisano'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>Ustawienia zapisane.</p></div>';
		}

		echo '<p class="description" style="max-width:900px">Grupy A, B i C załącznika do rozporządzenia: '
			. 'dane podmiotu obowiązanego, adres siedziby i adres lokalu, w którym prowadzona jest sprzedaż. '
			. 'Te same wartości powtarzają się w każdym wierszu pliku z cenami.</p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="jawnosc_cen_zapisz_ustawienia">';
		wp_nonce_field( self::NONCE );

		$otwarta_tabela = false;
		foreach ( self::definicja() as $pole ) {
			$typ = $pole['type'] ?? 'text';

			if ( $typ === 'tab' ) {
				if ( $otwarta_tabela ) {
					echo '</tbody></table>';
				}
				echo '<h2>' . esc_html( $pole['label'] ?? '' ) . '</h2>';
				echo '<table class="form-table" role="presentation"><tbody>';
				$otwarta_tabela = true;
				continue;
			}
			if ( empty( $pole['name'] ) ) {
				continue;
			}
			if ( ! $otwarta_tabela ) {
				echo '<table class="form-table" role="presentation"><tbody>';
				$otwarta_tabela = true;
			}
			self::wiersz( $pole );
		}
		if ( $otwarta_tabela ) {
			echo '</tbody></table>';
		}

		submit_button( 'Zapisz ustawienia' );
		echo '</form>';
		echo '</div>';
	}

	/**
	 * Jeden wiersz formularza.
	 *
	 * @param array $pole
	 */
	protected static function wiersz( array $pole ) {
		$nazwa    = $pole['name'];
		$typ      = $pole['type'] ?? 'text';
		$id       = 'jc-' . $nazwa;
		$wartosc  = Jawnosc_Cen_Plugin::ustawienie( $nazwa, '' );
		$wymagane = ! empty( $pole['required'] );
		$atrybut  = 'name="jc[' . esc_attr( $nazwa ) . ']" id="' . esc_attr( $id ) . '"';

		echo '<tr>';
		echo '<th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $pole['label'] ?? $nazwa );
		if ( $wymagane ) {
			echo ' <span style="color:#b32d2e" title="pole wymagane">*</span>';
		}
		echo '</label></th><td>';

		if ( $typ === 'select' ) {
			echo '<select ' . $atrybut . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- atrybuty złożone z esc_attr() wyżej
			echo '<option value="">— wybierz —</option>';
			foreach ( (array) ( $pole['choices'] ?? [] ) as $klucz => $etykieta ) {
				printf(
					'<option value="%s" %s>%s</option>',
					esc_attr( (string) $klucz ),
					selected( (string) $klucz, (string) $wartosc, false ),
					esc_html( (string) $etykieta )
				);
			}
			echo '</select>';
		} elseif ( $typ === 'true_false' ) {
			printf(
				'<label><input type="checkbox" name="jc[%s]" id="%s" value="1" %s> %s</label>',
				esc_attr( $nazwa ),
				esc_attr( $id ),
				checked( (bool) $wartosc, true, false ),
				esc_html( $pole['ui_on_text'] ?? 'Włączone' )
			);
		} elseif ( ! empty( $pole['readonly'] ) ) {
			printf(
				'<code>%s</code>',
				esc_html( $wartosc !== '' ? (string) $wartosc : '— nadany zostanie przy pierwszym wywołaniu pliku zasilającego —' )
			);
		} else {
			$html_typ = in_array( $typ, [ 'email', 'url' ], true ) ? $typ : 'text';
			printf(
				'<input type="%s" name="jc[%s]" id="%s" value="%s" class="regular-text">',
				esc_attr( $html_typ ),
				esc_attr( $nazwa ),
				esc_attr( $id ),
				esc_attr( (string) $wartosc )
			);
		}

		if ( ! empty( $pole['instructions'] ) ) {
			// Opisy pól zawierają celowo <code> z nazwą shortcode'u — dopuszczamy sam tekst
			// i podstawowe znaczniki, bez niczego, co mogłoby cokolwiek wykonać.
			echo '<p class="description">' . wp_kses( $pole['instructions'], [ 'code' => [], 'strong' => [], 'em' => [] ] ) . '</p>';
		}

		echo '</td></tr>';
	}
}
