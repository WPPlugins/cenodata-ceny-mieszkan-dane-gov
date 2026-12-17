<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Metabox historii zmian cen: podgląd wpisów zapisanych automatycznie
 * oraz ręczne dopisanie wpisu (np. zmiany sprzed wdrożenia wtyczki).
 */
class Jawnosc_Cen_Metabox_Historia {

	const NONCE = 'jawnosc_cen_historia';

	public static function init() {
		add_action( 'add_meta_boxes', [ __CLASS__, 'dodaj' ] );
		add_action( 'save_post_' . Jawnosc_Cen_Typy_Tresci::CPT_LOKAL, [ __CLASS__, 'zapisz' ], 30, 2 );
	}

	public static function dodaj() {
		add_meta_box(
			'jawnosc_cen_historia',
			'Historia zmian cen i statusu',
			[ __CLASS__, 'render' ],
			Jawnosc_Cen_Typy_Tresci::CPT_LOKAL,
			'normal',
			'low'
		);
	}

	public static function render( $post ) {
		$historia = Jawnosc_Cen_Historia_Cen::pobierz( $post->ID );
		wp_nonce_field( self::NONCE, self::NONCE . '_nonce' );

		echo '<p class="description" style="margin-top:0">Wpisy powstają same przy każdej zmianie ceny za metr, '
			. 'ceny lokalu, statusu oraz kwot w grupach F, G i H. Pod tabelą można dopisać wpis ręcznie. '
			. 'Kolumna „Skąd" mówi, czy zmiana przyszła z edycji lokalu, z importu cennika, czy z dopisku '
			. 'ręcznego — wpisy sprzed wprowadzenia tej kolumny mają w niej myślnik.</p>';

		echo '<p><strong>Do pliku idą te znaczniki:</strong><br>';
		printf(
			'cena 1 m² obowiązuje od <code>%s</code><br>cena lokalu obowiązuje od <code>%s</code></p>',
			esc_html( Jawnosc_Cen_Historia_Cen::cena_m2_od( $post->ID ) ),
			esc_html( Jawnosc_Cen_Historia_Cen::cena_lokalu_od( $post->ID ) )
		);

		if ( empty( $historia ) ) {
			echo '<p><em>Brak wpisów.</em></p>';
		} else {
			echo '<table class="widefat striped"><thead><tr>'
				. '<th style="width:16%">Data i czas</th>'
				. '<th>Zmiana</th>'
				. '<th style="width:13%">Skąd</th>'
				. '<th style="width:12%">Kto</th>'
				. '<th style="width:8%">Usuń</th>'
				. '</tr></thead><tbody>';
			foreach ( array_reverse( $historia, true ) as $index => $wpis ) {
				printf(
					'<tr><td><code>%s</code></td><td>%s</td><td>%s</td><td>%s</td>'
					. '<td><label><input type="checkbox" name="jawnosc_cen_historia_usun[]" value="%d"> usuń</label></td></tr>',
					esc_html( $wpis['data'] ?? '' ),
					esc_html( self::opis( $wpis ) ),
					esc_html( Jawnosc_Cen_Historia_Cen::opis_zrodla( $wpis['zrodlo'] ?? '' ) ),
					esc_html( $wpis['uzytkownik'] ?? '' ),
					(int) $index
				);
			}
			echo '</tbody></table>';
		}

		echo '<h4 style="margin-bottom:4px">Dopisz wpis ręcznie</h4>';
		echo '<table class="form-table" style="margin-top:0"><tbody>';
		echo '<tr><th style="width:170px"><label for="jc_h_data">Data i czas</label></th>'
			. '<td><input type="text" id="jc_h_data" name="jawnosc_cen_historia_nowy[data]" class="regular-text" '
			. 'placeholder="RRRR-MM-DD GG:MM:SS"></td></tr>';
		echo '<tr><th><label for="jc_h_m2p">Cena 1 m² przed / po</label></th><td>'
			. '<input type="text" id="jc_h_m2p" name="jawnosc_cen_historia_nowy[cena_m2_przed]" placeholder="przed"> '
			. '<input type="text" name="jawnosc_cen_historia_nowy[cena_m2_po]" placeholder="po"></td></tr>';
		echo '<tr><th><label for="jc_h_cp">Cena lokalu przed / po</label></th><td>'
			. '<input type="text" id="jc_h_cp" name="jawnosc_cen_historia_nowy[cena_przed]" placeholder="przed"> '
			. '<input type="text" name="jawnosc_cen_historia_nowy[cena_po]" placeholder="po"></td></tr>';
		echo '<tr><th><label for="jc_h_uw">Uwaga</label></th>'
			. '<td><input type="text" id="jc_h_uw" name="jawnosc_cen_historia_nowy[uwaga]" class="large-text" '
			. 'placeholder="np. zmiana z cennika z 2026-09-01"></td></tr>';
		echo '</tbody></table>';
		echo '<p class="description">Wpis zostanie dodany po zapisaniu lokalu. Puste pola zostaw puste — '
			. 'ręczny wpis nie zmienia znaczników idących do pliku.</p>';
	}

	/**
	 * @param array $wpis
	 * @return string
	 */
	protected static function opis( array $wpis ) {
		$czesci = [];
		if ( ! empty( $wpis['pozycja'] ) ) {
			$czesci[] = $wpis['pozycja'];
		}
		if ( self::zmiana( $wpis, 'cena_m2_przed', 'cena_m2_po' ) ) {
			$czesci[] = sprintf(
				'cena 1 m²: %s → %s',
				self::kwota( $wpis['cena_m2_przed'] ),
				self::kwota( $wpis['cena_m2_po'] )
			);
		}
		if ( self::zmiana( $wpis, 'cena_przed', 'cena_po' ) ) {
			$czesci[] = sprintf(
				'cena lokalu: %s → %s',
				self::kwota( $wpis['cena_przed'] ),
				self::kwota( $wpis['cena_po'] )
			);
		}
		if ( ( $wpis['status_przed'] ?? '' ) !== ( $wpis['status_po'] ?? '' ) ) {
			$czesci[] = sprintf(
				'status: %s → %s',
				$wpis['status_przed'] !== '' ? $wpis['status_przed'] : '—',
				$wpis['status_po'] !== '' ? $wpis['status_po'] : '—'
			);
		}
		if ( ! empty( $wpis['uwaga'] ) ) {
			$czesci[] = $wpis['uwaga'];
		}
		return $czesci ? implode( '; ', $czesci ) : '—';
	}

	protected static function zmiana( array $wpis, $a, $b ) {
		return ( $wpis[ $a ] ?? null ) !== null || ( $wpis[ $b ] ?? null ) !== null;
	}

	protected static function kwota( $v ) {
		return $v === null || $v === '' ? '—' : number_format( (float) $v, 2, ',', ' ' );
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

		// Usuwanie zaznaczonych wpisów.
		if ( ! empty( $_POST['jawnosc_cen_historia_usun'] ) ) {
			$do_usuniecia = array_map( 'intval', (array) $_POST['jawnosc_cen_historia_usun'] );
			$historia     = Jawnosc_Cen_Historia_Cen::pobierz( $post_id );
			foreach ( $do_usuniecia as $index ) {
				unset( $historia[ $index ] );
			}
			Jawnosc_Cen_Historia_Cen::zapisz_historie( $post_id, $historia );
			Jawnosc_Cen_Log::zapisz( sprintf(
				'Usunięto %d wpis(y) historii lokalu #%d.',
				count( $do_usuniecia ),
				$post_id
			) );
		}

		// Ręczny wpis.
		// Wartości trafiają do post_meta, więc czyścimy je już na wejściu, a nie przy wypisaniu.
		$nowy = isset( $_POST['jawnosc_cen_historia_nowy'] )
			? (array) map_deep( wp_unslash( $_POST['jawnosc_cen_historia_nowy'] ), 'sanitize_text_field' )
			: [];
		$nowy = array_map( 'strval', $nowy );
		$ma_tresc = false;
		foreach ( [ 'cena_m2_przed', 'cena_m2_po', 'cena_przed', 'cena_po', 'uwaga' ] as $pole ) {
			if ( ( $nowy[ $pole ] ?? '' ) !== '' ) {
				$ma_tresc = true;
				break;
			}
		}
		if ( ! $ma_tresc ) {
			return;
		}

		$wpis = [
			'zrodlo'     => 'ręczny',
			'uwaga'      => $nowy['uwaga'] ?? '',
		];
		if ( ( $nowy['data'] ?? '' ) !== '' ) {
			$wpis['data'] = $nowy['data'];
		}
		foreach ( [ 'cena_m2_przed', 'cena_m2_po', 'cena_przed', 'cena_po' ] as $pole ) {
			if ( ( $nowy[ $pole ] ?? '' ) !== '' ) {
				$wartosc = str_replace( ',', '.', $nowy[ $pole ] );
				$wpis[ $pole ] = is_numeric( $wartosc ) ? (float) $wartosc : null;
			}
		}
		Jawnosc_Cen_Historia_Cen::dodaj_wpis( $post_id, $wpis );
	}
}
