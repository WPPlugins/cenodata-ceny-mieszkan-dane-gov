<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Metaboksy dla grup F, G i H — powtarzalne wiersze bez ACF Pro.
 * Wiersze dokłada i usuwa krótki skrypt wbudowany w stronę edycji.
 */
class Jawnosc_Cen_Metabox_Pozycje {

	const NONCE = 'jawnosc_cen_pozycje';

	public static function init() {
		add_action( 'add_meta_boxes', [ __CLASS__, 'dodaj' ] );
		add_action( 'save_post_' . Jawnosc_Cen_Typy_Tresci::CPT_LOKAL, [ __CLASS__, 'zapisz' ], 20, 2 );
	}

	public static function dodaj() {
		foreach ( Jawnosc_Cen_Pozycje::rodzaje() as $rodzaj => $def ) {
			add_meta_box(
				'jawnosc_cen_pozycje_' . $rodzaj,
				sprintf( '%s. %s', $def['grupa'], $def['etykieta'] ),
				[ __CLASS__, 'render' ],
				Jawnosc_Cen_Typy_Tresci::CPT_LOKAL,
				'normal',
				'default',
				[ 'rodzaj' => $rodzaj ]
			);
		}
	}

	public static function render( $post, $metabox ) {
		$rodzaj = $metabox['args']['rodzaj'];
		$def    = Jawnosc_Cen_Pozycje::definicja( $rodzaj );
		if ( ! $def ) {
			return;
		}
		$pozycje = Jawnosc_Cen_Pozycje::pobierz( $post->ID, $rodzaj );

		wp_nonce_field( self::NONCE, self::NONCE . '_nonce' );
		// Escapujemy przy wypisywaniu, nie tutaj — wartość escapowana z góry bywa potem
		// użyta w innym kontekście i wtedy zabezpieczenie przestaje pasować.
		$tabela_id = 'jc-pozycje-' . $rodzaj;

		echo '<p class="description" style="margin-top:0">' . esc_html( $def['opis'] ) . '</p>';
		echo '<table class="widefat striped" id="' . esc_attr( $tabela_id ) . '" style="margin-bottom:8px">';
		echo '<thead><tr>';
		echo '<th style="width:30%">' . esc_html( $def['nazwa']['etykieta'] ) . '</th>';
		if ( $def['ma_identyfikator'] ) {
			echo '<th style="width:18%">Identyfikator</th>';
		}
		echo '<th style="width:14%">' . esc_html( $def['kwota']['etykieta'] ) . '</th>';
		echo '<th style="width:22%">Obowiązuje od</th>';
		echo '<th style="width:8%"></th>';
		echo '</tr></thead><tbody>';

		if ( empty( $pozycje ) ) {
			echo self::wiersz( $rodzaj, $def, [], 0 ); // phpcs:ignore WordPress.Security.EscapeOutput
		} else {
			foreach ( $pozycje as $i => $pozycja ) {
				echo self::wiersz( $rodzaj, $def, $pozycja, $i ); // phpcs:ignore WordPress.Security.EscapeOutput
			}
		}

		echo '</tbody></table>';
		printf(
			'<button type="button" class="button jc-dodaj-wiersz" data-tabela="%s">Dodaj wiersz</button>',
			esc_attr( $tabela_id )
		);
		echo '<p class="description">Pole „Obowiązuje od" wypełnia się samo w chwili zmiany kwoty. '
			. 'Wpisana ręcznie data i czas (format RRRR-MM-DD GG:MM:SS) ma pierwszeństwo.</p>';

		// Szablon nowego wiersza trzymany w atrybucie data-, podstawiany przez skrypt.
		printf(
			'<script type="text/template" id="%s-szablon">%s</script>',
			esc_attr( $tabela_id ),
			self::wiersz( $rodzaj, $def, [], '__INDEX__' ) // phpcs:ignore WordPress.Security.EscapeOutput -- wiersz() escapuje każdą wartość osobno
		);

		self::skrypt();
	}

	/**
	 * @param string       $rodzaj
	 * @param array        $def
	 * @param array        $pozycja
	 * @param int|string   $index
	 * @return string
	 */
	protected static function wiersz( $rodzaj, array $def, array $pozycja, $index ) {
		$nazwa_bazowa = sprintf( 'jawnosc_cen_pozycje[%s][%s]', $rodzaj, $index );
		$v = function ( $klucz ) use ( $pozycja ) {
			return isset( $pozycja[ $klucz ] ) ? esc_attr( $pozycja[ $klucz ] ) : '';
		};

		$html  = '<tr>';
		$html .= sprintf(
			'<td><input type="text" style="width:100%%" name="%s[nazwa]" value="%s" placeholder="%s"></td>',
			esc_attr( $nazwa_bazowa ),
			$v( 'nazwa' ),
			esc_attr( $def['nazwa']['podpowiedz'] ?? '' )
		);
		if ( $def['ma_identyfikator'] ) {
			$html .= sprintf(
				'<td><input type="text" style="width:100%%" name="%s[identyfikator]" value="%s" placeholder="nadam sam"></td>',
				esc_attr( $nazwa_bazowa ),
				$v( 'identyfikator' )
			);
		}
		$html .= sprintf(
			'<td><input type="text" style="width:100%%" name="%s[kwota]" value="%s" placeholder="0.00"></td>',
			esc_attr( $nazwa_bazowa ),
			$v( 'kwota' )
		);
		$html .= sprintf(
			'<td><input type="text" style="width:100%%" name="%s[kwota_od]" value="%s" placeholder="RRRR-MM-DD GG:MM:SS"></td>',
			esc_attr( $nazwa_bazowa ),
			$v( 'kwota_od' )
		);
		$html .= '<td><button type="button" class="button-link-delete jc-usun-wiersz">usuń</button></td>';
		$html .= '</tr>';

		return $html;
	}

	protected static function skrypt() {
		static $raz = false;
		if ( $raz ) {
			return;
		}
		$raz = true;
		wp_register_script( 'jawnosc-cen-pozycje', false, [], JAWNOSC_CEN_VERSION, true );
		wp_enqueue_script( 'jawnosc-cen-pozycje' );
		wp_add_inline_script( 'jawnosc-cen-pozycje', self::js() );
	}

	/**
	 * Treść skryptu dodawania i usuwania wierszy.
	 *
	 * @return string
	 */
	public static function js() {
		return <<<'JS'
( function () {
	document.addEventListener( 'click', function ( e ) {
		var cel = e.target;
		if ( cel.classList.contains( 'jc-dodaj-wiersz' ) ) {
			var tabela = document.getElementById( cel.dataset.tabela );
			var szablon = document.getElementById( cel.dataset.tabela + '-szablon' );
			if ( ! tabela || ! szablon ) { return; }
			var body = tabela.querySelector( 'tbody' );
			var nowy = szablon.innerHTML.replace( /__INDEX__/g, 'n' + Date.now() );
			body.insertAdjacentHTML( 'beforeend', nowy );
		}
		if ( cel.classList.contains( 'jc-usun-wiersz' ) ) {
			var wiersz = cel.closest( 'tr' );
			var body2 = wiersz ? wiersz.parentNode : null;
			if ( ! wiersz ) { return; }
			wiersz.querySelectorAll( 'input' ).forEach( function ( i ) { i.value = ''; } );
			if ( body2 && body2.children.length > 1 ) { wiersz.remove(); }
		}
	} );
} )();
JS;
	}

	public static function zapisz( $post_id, $post ) {
		$nonce = isset( $_POST[ self::NONCE . '_nonce' ] )
			? sanitize_text_field( wp_unslash( $_POST[ self::NONCE . '_nonce' ] ) )
			: '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		// map_deep() czyści także zagnieżdżone tablice — formularz przysyła tu tablicę tablic,
		// a wartości trafiają prosto do post_meta.
		$wejscie = isset( $_POST['jawnosc_cen_pozycje'] )
			? (array) map_deep( wp_unslash( $_POST['jawnosc_cen_pozycje'] ), 'sanitize_text_field' )
			: [];

		foreach ( array_keys( Jawnosc_Cen_Pozycje::rodzaje() ) as $rodzaj ) {
			$lista = isset( $wejscie[ $rodzaj ] ) ? (array) $wejscie[ $rodzaj ] : [];
			Jawnosc_Cen_Pozycje::zapisz( $post_id, $rodzaj, $lista );
		}
	}
}
