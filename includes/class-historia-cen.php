<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Historia zmian cen i statusów z datą i godziną.
 *
 * Załącznik wymaga przy każdej kwocie daty i czasu, od których ta kwota obowiązuje
 * (pola E4, E6, F4, G3, H3) w formacie RRRR-MM-DD GG:MM:SS. Wtyczka zapisuje ten moment
 * sama, w chwili zmiany kwoty, i trzyma go w osobnej meta — żeby późniejsze edycje innych
 * pól lokalu go nie ruszały.
 *
 * Historia jest zapisana w post_meta jako JSON. Nie korzysta z pola repeater (ACF Pro).
 */
class Jawnosc_Cen_Historia_Cen {

	const META_HISTORIA   = '_jawnosc_cen_historia';
	const META_CENA_M2_OD = '_jawnosc_cen_cena_m2_od';
	const META_CENA_OD    = '_jawnosc_cen_cena_lokalu_od';

	/** Pola lokalu, których zmiany trafiają do historii. */
	const SLEDZONE = [ 'cena_m2', 'cena_lokalu', 'status_lokalu' ];

	/**
	 * Skąd wziął się wpis — wartości zapisywane w polu `zrodlo` i ich nazwy dla człowieka.
	 *
	 * Klucze są zapisane w bazie przy każdym wpisie, więc ich nie zmieniamy; zmieniać można
	 * tylko etykiety po prawej.
	 */
	const ZRODLA = [
		'panel'   => 'edycja lokalu',
		'import'  => 'import cennika',
		'pozycje' => 'grupy F, G, H',
		'ręczny'  => 'wpis ręczny',
	];

	public static function init() {
		add_action( 'acf/save_post', [ __CLASS__, 'przed_zapisem' ], 5 );
		add_action( 'acf/save_post', [ __CLASS__, 'po_zapisie' ], 20 );
	}

	/**
	 * Nazwa źródła do pokazania w panelu.
	 *
	 * Wpisy sprzed wprowadzenia tego pola nie mają go wcale — wtedy zwracamy myślnik,
	 * a nie „edycja lokalu": zgadywanie wstecz wpisałoby w historię informację, której
	 * nikt nie zapisał.
	 *
	 * @param string|null $zrodlo
	 * @return string
	 */
	public static function opis_zrodla( $zrodlo ) {
		$klucz = trim( (string) $zrodlo );
		if ( $klucz === '' ) {
			return '—';
		}
		return self::ZRODLA[ $klucz ] ?? $klucz;
	}

	// -------------------- znaczniki czasu dla pliku --------------------

	/**
	 * Data i czas, od których obowiązuje cena 1 m² (pole E4).
	 *
	 * @param int $post_id
	 * @return string format RRRR-MM-DD GG:MM:SS
	 */
	public static function cena_m2_od( $post_id ) {
		return self::znacznik( $post_id, 'cena_m2_od', self::META_CENA_M2_OD );
	}

	/**
	 * Data i czas, od których obowiązuje cena lokalu (pole E6).
	 *
	 * @param int $post_id
	 * @return string
	 */
	public static function cena_lokalu_od( $post_id ) {
		return self::znacznik( $post_id, 'cena_lokalu_od', self::META_CENA_OD );
	}

	/**
	 * Kolejność źródeł: ręczny wpis w panelu → znacznik zapisany przy zmianie kwoty →
	 * data utworzenia lokalu.
	 *
	 * @param int    $post_id
	 * @param string $pole_acf
	 * @param string $meta
	 * @return string
	 */
	protected static function znacznik( $post_id, $pole_acf, $meta ) {
		if ( function_exists( 'get_field' ) ) {
			$reczny = trim( (string) get_field( $pole_acf, $post_id ) );
			if ( $reczny !== '' ) {
				return $reczny;
			}
		}
		$zapisany = (string) get_post_meta( $post_id, $meta, true );
		if ( $zapisany !== '' ) {
			return $zapisany;
		}
		$data = get_post_field( 'post_date', $post_id );
		return $data ? substr( $data, 0, 19 ) : current_time( Jawnosc_Cen_Pola::FORMAT_DATY );
	}

	// -------------------- zapis zmian --------------------

	public static function przed_zapisem( $post_id ) {
		if ( ! self::to_lokal( $post_id ) ) {
			return;
		}
		$snapshot = [];
		foreach ( self::SLEDZONE as $pole ) {
			$snapshot[ $pole ] = get_field( $pole, $post_id );
		}
		// Cena, która naprawdę idzie do pliku — bywa policzona z ceny za metr i powierzchni,
		// więc samo pole `cena_lokalu` nie wystarcza do wykrycia zmiany.
		$snapshot['cena_efektywna'] = Jawnosc_Cen_Zrodlo_Danych::efektywna_cena_lokalu( $post_id );
		set_transient( self::klucz_transienta( $post_id ), $snapshot, 120 );
	}

	/**
	 * @param int    $post_id
	 * @param string $zrodlo Skąd przyszedł zapis — trafia do wpisu historii. Hak ACF przekazuje
	 *                       tylko `$post_id`, więc z panelu zostaje wartość domyślna; import woła
	 *                       tę samą metodę przez {@see Jawnosc_Cen_Zapis_Lokalu} z 'import'.
	 */
	public static function po_zapisie( $post_id, $zrodlo = 'panel' ) {
		if ( ! self::to_lokal( $post_id ) ) {
			return;
		}
		$przed = get_transient( self::klucz_transienta( $post_id ) );
		delete_transient( self::klucz_transienta( $post_id ) );

		$po = [];
		foreach ( self::SLEDZONE as $pole ) {
			$po[ $pole ] = get_field( $pole, $post_id );
		}
		$po['cena_efektywna'] = Jawnosc_Cen_Zrodlo_Danych::efektywna_cena_lokalu( $post_id );

		$teraz = current_time( Jawnosc_Cen_Pola::FORMAT_DATY );

		// Pierwszy zapis lokalu: brak snapshotu. Ustawiamy znaczniki, ale nie piszemy wpisu
		// o „zmianie" ceny, bo niczego nie zmieniono.
		if ( ! is_array( $przed ) ) {
			if ( get_post_meta( $post_id, self::META_CENA_M2_OD, true ) === '' && self::ma_wartosc( $po['cena_m2'] ) ) {
				update_post_meta( $post_id, self::META_CENA_M2_OD, $teraz );
			}
			if ( get_post_meta( $post_id, self::META_CENA_OD, true ) === '' && self::ma_wartosc( $po['cena_efektywna'] ) ) {
				update_post_meta( $post_id, self::META_CENA_OD, $teraz );
			}
			return;
		}

		$zmiana_m2    = self::roznia_sie( $przed['cena_m2'] ?? null, $po['cena_m2'] ?? null );
		// Porównujemy cenę, która idzie do pliku, a nie samo pole. Zmiana ceny za metr albo
		// powierzchni zmienia cenę lokalu, mimo że pole `cena_lokalu` zostaje puste.
		$zmiana_ceny  = self::roznia_sie( $przed['cena_efektywna'] ?? null, $po['cena_efektywna'] ?? null );
		$zmiana_statu = self::roznia_sie( $przed['status_lokalu'] ?? null, $po['status_lokalu'] ?? null );

		if ( $zmiana_m2 ) {
			update_post_meta( $post_id, self::META_CENA_M2_OD, $teraz );
		} elseif ( get_post_meta( $post_id, self::META_CENA_M2_OD, true ) === '' && self::ma_wartosc( $po['cena_m2'] ) ) {
			update_post_meta( $post_id, self::META_CENA_M2_OD, $teraz );
		}

		if ( $zmiana_ceny ) {
			update_post_meta( $post_id, self::META_CENA_OD, $teraz );
		} elseif ( get_post_meta( $post_id, self::META_CENA_OD, true ) === '' && self::ma_wartosc( $po['cena_efektywna'] ) ) {
			update_post_meta( $post_id, self::META_CENA_OD, $teraz );
		}

		if ( ! $zmiana_m2 && ! $zmiana_ceny && ! $zmiana_statu ) {
			return;
		}

		self::dodaj_wpis( $post_id, [
			'cena_m2_przed' => self::liczba( $przed['cena_m2'] ?? null ),
			'cena_m2_po'    => self::liczba( $po['cena_m2'] ?? null ),
			// W historii pokazujemy cenę idącą do pliku, nie zawartość pola — przy pustym polu
			// `cena_lokalu` jest ona policzona z ceny za metr i powierzchni.
			'cena_przed'    => self::liczba( $przed['cena_efektywna'] ?? null ),
			'cena_po'       => self::liczba( $po['cena_efektywna'] ?? null ),
			'status_przed'  => (string) ( $przed['status_lokalu'] ?? '' ),
			'status_po'     => (string) ( $po['status_lokalu'] ?? '' ),
			'zrodlo'        => (string) $zrodlo,
		] );
	}

	/**
	 * Dokłada wpis do historii.
	 *
	 * @param int   $post_id
	 * @param array $wpis
	 * @return array[] cała historia po dopisaniu
	 */
	public static function dodaj_wpis( $post_id, array $wpis ) {
		$historia = self::pobierz( $post_id );
		$user     = function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : null;

		$historia[] = wp_parse_args( $wpis, [
			'data'          => current_time( Jawnosc_Cen_Pola::FORMAT_DATY ),
			'cena_m2_przed' => null,
			'cena_m2_po'    => null,
			'cena_przed'    => null,
			'cena_po'       => null,
			'status_przed'  => '',
			'status_po'     => '',
			'pozycja'       => '',
			'uwaga'         => '',
			'zrodlo'        => 'panel',
			'uzytkownik'    => $user && $user->exists() ? $user->user_login : 'system',
		] );

		update_post_meta( $post_id, self::META_HISTORIA, wp_slash( wp_json_encode( $historia ) ) );
		return $historia;
	}

	/**
	 * @param int $post_id
	 * @return array[]
	 */
	public static function pobierz( $post_id ) {
		$raw = get_post_meta( $post_id, self::META_HISTORIA, true );
		if ( empty( $raw ) ) {
			return [];
		}
		$lista = is_array( $raw ) ? $raw : json_decode( $raw, true );
		return is_array( $lista ) ? $lista : [];
	}

	/**
	 * Nadpisuje całą historię — używane przy usuwaniu wpisu z metaboksu.
	 *
	 * @param int     $post_id
	 * @param array[] $historia
	 */
	public static function zapisz_historie( $post_id, array $historia ) {
		update_post_meta( $post_id, self::META_HISTORIA, wp_slash( wp_json_encode( array_values( $historia ) ) ) );
	}

	// -------------------- drobnica --------------------

	protected static function to_lokal( $post_id ) {
		return is_numeric( $post_id ) && get_post_type( $post_id ) === Jawnosc_Cen_Typy_Tresci::CPT_LOKAL;
	}

	protected static function klucz_transienta( $post_id ) {
		return 'jawnosc_cen_przed_' . (int) $post_id;
	}

	protected static function ma_wartosc( $v ) {
		return $v !== null && $v !== '' && $v !== false;
	}

	protected static function roznia_sie( $a, $b ) {
		if ( ! self::ma_wartosc( $a ) && ! self::ma_wartosc( $b ) ) {
			return false;
		}
		$na = self::liczba( $a );
		$nb = self::liczba( $b );
		if ( $na !== null && $nb !== null ) {
			return abs( $na - $nb ) >= 0.005;
		}
		return (string) $a !== (string) $b;
	}

	protected static function liczba( $v ) {
		if ( ! self::ma_wartosc( $v ) ) {
			return null;
		}
		$v = str_replace( [ ' ', ' ' ], '', (string) $v );
		$v = str_replace( ',', '.', $v );
		return is_numeric( $v ) ? (float) $v : null;
	}
}
