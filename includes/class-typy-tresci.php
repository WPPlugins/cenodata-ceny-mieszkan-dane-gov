<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Dwa typy treści: inwestycja i lokal.
 *
 * Inwestycja jest osobnym poziomem danych — grupa D załącznika (lokalizacja przedsięwzięcia
 * wraz ze współrzędnymi WGS-84) należy do inwestycji, nie do wtyczki ani do lokalu.
 * Lokal wskazuje swoją inwestycję przez meta `_jawnosc_cen_inwestycja`.
 */
class Jawnosc_Cen_Typy_Tresci {

	const CPT_INWESTYCJA = 'jawcen_inwestycja';
	const CPT_LOKAL      = 'jawcen_lokal';

	/** Meta na lokalu: ID posta inwestycji. */
	const META_INWESTYCJA = '_jawnosc_cen_inwestycja';

	public static function init() {
		add_action( 'init', [ __CLASS__, 'register' ] );
		add_action( 'admin_menu', [ __CLASS__, 'menu_dodawania_lokalu' ], 11 );
		add_action( 'add_meta_boxes', [ __CLASS__, 'dodaj_metabox_inwestycji' ] );
		add_action( 'save_post_' . self::CPT_LOKAL, [ __CLASS__, 'zapisz_inwestycje' ], 10, 2 );

		add_filter( 'manage_' . self::CPT_LOKAL . '_posts_columns', [ __CLASS__, 'kolumny_lokalu' ] );
		add_action( 'manage_' . self::CPT_LOKAL . '_posts_custom_column', [ __CLASS__, 'kolumna_lokalu' ], 10, 2 );
		add_filter( 'manage_' . self::CPT_INWESTYCJA . '_posts_columns', [ __CLASS__, 'kolumny_inwestycji' ] );
		add_action( 'manage_' . self::CPT_INWESTYCJA . '_posts_custom_column', [ __CLASS__, 'kolumna_inwestycji' ], 10, 2 );

		// Filtr „inwestycja" nad listą lokali.
		add_action( 'restrict_manage_posts', [ __CLASS__, 'filtr_inwestycji' ] );
		add_action( 'pre_get_posts', [ __CLASS__, 'zastosuj_filtr_inwestycji' ] );
	}

	public static function register() {
		register_post_type( self::CPT_INWESTYCJA, [
			'labels' => [
				'name'               => 'Inwestycje',
				'singular_name'      => 'Inwestycja',
				'add_new_item'       => 'Nowa inwestycja',
				'edit_item'          => 'Edytuj inwestycję',
				'all_items'          => 'Inwestycje',
				'search_items'       => 'Szukaj inwestycji',
				'not_found'          => 'Brak inwestycji',
				'menu_name'          => 'Jawność cen',
			],
			'public'              => false,
			'show_ui'             => true,
			'show_in_menu'        => true,
			'menu_position'       => 56,
			'menu_icon'           => 'dashicons-building',
			'supports'            => [ 'title' ],
			'has_archive'         => false,
			'rewrite'             => false,
			'show_in_rest'        => false,
			'capability_type'     => Jawnosc_Cen_Uprawnienia::typ_inwestycji(),
			'map_meta_cap'        => true,
			'exclude_from_search' => true,
		] );

		register_post_type( self::CPT_LOKAL, [
			'labels' => [
				'name'          => 'Lokale i domy',
				'singular_name' => 'Lokal',
				'add_new_item'  => 'Nowy lokal',
				'edit_item'     => 'Edytuj lokal',
				'all_items'     => 'Lokale i domy',
				'search_items'  => 'Szukaj lokalu',
				'not_found'     => 'Brak lokali',
			],
			'public'              => false,
			'show_ui'             => true,
			'show_in_menu'        => 'edit.php?post_type=' . self::CPT_INWESTYCJA,
			'supports'            => [ 'title' ],
			'has_archive'         => false,
			'rewrite'             => false,
			'show_in_rest'        => false,
			'capability_type'     => Jawnosc_Cen_Uprawnienia::typ_lokalu(),
			'map_meta_cap'        => true,
			'exclude_from_search' => true,
		] );
	}

	/**
	 * Pozycja „Dodaj lokal” w menu. Bez niej ekran dodawania lokalu odpowiada 403 — każdemu.
	 *
	 * ⚠ To nie jest kwestia uprawnień i dlatego mylił trop: konto z uprawnieniem
	 * `edit_jawcen_lokale` (administrator też) dostawało „Brak uprawnień dostępu do wybranej
	 * strony”. Powód leży w menu. Lokal wisi w menu inwestycji, czyli `show_in_menu` jest
	 * adresem, a nie `true`. Przy takim ustawieniu WordPress pomija ten typ w pętli budującej
	 * menu (`wp-admin/menu.php`, warunek `true !== $post_type_obj->show_in_menu`), a
	 * `_add_post_type_submenus()` dokłada mu **tylko listę** — `edit.php?post_type=jawcen_lokal`
	 * (`wp-includes/post.php`). Ekranu `post-new.php` nie rejestruje nikt, a
	 * `user_can_access_admin_page()` odmawia wejścia na każdy ekran panelu, którego nie ma
	 * w menu. Dotyczyło to tak samo przycisku „Dodaj nowy” nad listą lokali.
	 *
	 * Inwestycja tego nie miała, bo ma `show_in_menu => true` i dostaje obie pozycje od
	 * WordPressa. Stąd objaw nie do zapomnienia: lokalu dodać się nie dało, inwestycję tak.
	 *
	 * Priorytet 11, żeby pozycja dokładała się po liście lokali, którą WordPress rejestruje
	 * na `admin_menu` z priorytetem domyślnym.
	 */
	public static function menu_dodawania_lokalu() {
		$typ = get_post_type_object( self::CPT_LOKAL );
		if ( ! $typ ) {
			return;
		}

		add_submenu_page(
			'edit.php?post_type=' . self::CPT_INWESTYCJA,
			$typ->labels->add_new_item,
			'Dodaj lokal',
			$typ->cap->create_posts,
			'post-new.php?post_type=' . self::CPT_LOKAL
		);
	}

	/**
	 * Lista inwestycji do wyboru.
	 *
	 * @return WP_Post[]
	 */
	public static function inwestycje() {
		return get_posts( [
			'post_type'      => self::CPT_INWESTYCJA,
			'posts_per_page' => -1,
			'post_status'    => [ 'publish', 'draft' ],
			'orderby'        => 'title',
			'order'          => 'ASC',
		] );
	}

	/**
	 * ID inwestycji przypisanej do lokalu (0, jeśli brak).
	 *
	 * @param int $lokal_id
	 * @return int
	 */
	public static function inwestycja_lokalu( $lokal_id ) {
		return (int) get_post_meta( $lokal_id, self::META_INWESTYCJA, true );
	}

	public static function dodaj_metabox_inwestycji() {
		add_meta_box(
			'jawnosc_cen_inwestycja',
			'Inwestycja',
			[ __CLASS__, 'render_metabox_inwestycji' ],
			self::CPT_LOKAL,
			'side',
			'high'
		);
	}

	public static function render_metabox_inwestycji( $post ) {
		wp_nonce_field( 'jawnosc_cen_inwestycja', 'jawnosc_cen_inwestycja_nonce' );
		$wybrana = self::inwestycja_lokalu( $post->ID );
		$lista   = self::inwestycje();
		if ( empty( $lista ) ) {
			echo '<p>Najpierw dodaj inwestycję. Lokal bez inwestycji nie trafi do pliku, bo grupa D załącznika '
				. '(lokalizacja przedsięwzięcia i współrzędne WGS-84) jest wymagana.</p>';
			return;
		}
		echo '<select name="jawnosc_cen_inwestycja" style="width:100%">';
		echo '<option value="0">— wybierz inwestycję —</option>';
		foreach ( $lista as $inwestycja ) {
			printf(
				'<option value="%d" %s>%s</option>',
				(int) $inwestycja->ID,
				selected( $wybrana, $inwestycja->ID, false ),
				esc_html( $inwestycja->post_title )
			);
		}
		echo '</select>';
		echo '<p class="description">Do niej należą dane grupy D: województwo, powiat, gmina, miejscowość, '
			. 'ulica, numer, kod pocztowy oraz długość i szerokość geograficzna.</p>';
	}

	public static function zapisz_inwestycje( $post_id, $post ) {
		$nonce = isset( $_POST['jawnosc_cen_inwestycja_nonce'] )
			? sanitize_text_field( wp_unslash( $_POST['jawnosc_cen_inwestycja_nonce'] ) )
			: '';
		if ( ! wp_verify_nonce( $nonce, 'jawnosc_cen_inwestycja' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$id = isset( $_POST['jawnosc_cen_inwestycja'] ) ? (int) $_POST['jawnosc_cen_inwestycja'] : 0;
		if ( $id > 0 && get_post_type( $id ) === self::CPT_INWESTYCJA ) {
			update_post_meta( $post_id, self::META_INWESTYCJA, $id );
		} else {
			delete_post_meta( $post_id, self::META_INWESTYCJA );
		}
	}

	// -------------------- kolumny listy --------------------

	public static function kolumny_lokalu( $kolumny ) {
		$nowe = [];
		foreach ( $kolumny as $klucz => $etykieta ) {
			$nowe[ $klucz ] = $etykieta;
			if ( $klucz === 'title' ) {
				$nowe['jc_identyfikator'] = 'Identyfikator';
				$nowe['jawcen_inwestycja']    = 'Inwestycja';
				$nowe['jc_cena']          = 'Cena';
				$nowe['jc_pozycje']       = 'F / G / H';
			}
		}
		return $nowe;
	}

	public static function kolumna_lokalu( $kolumna, $post_id ) {
		switch ( $kolumna ) {
			case 'jc_identyfikator':
				$id = Jawnosc_Cen_Identyfikator::lokalu( $post_id );
				echo $id ? '<code>' . esc_html( $id ) . '</code>' : '—';
				$raportuj = get_field( 'jawcen_raportuj', $post_id );
				if ( $raportuj !== null && $raportuj !== '' && ! $raportuj ) {
					echo '<br><span style="color:#8c8f94;font-size:11px">nie raportowany</span>';
				}
				break;
			case 'jawcen_inwestycja':
				$inw = self::inwestycja_lokalu( $post_id );
				echo $inw ? esc_html( get_the_title( $inw ) ) : '<span style="color:#b32d2e">brak</span>';
				break;
			case 'jc_cena':
				// Cena, która pójdzie do pliku — przy pustym polu jest liczona z ceny za metr
				// i powierzchni, więc czytanie samego pola pokazywałoby kreskę mimo ceny.
				$cena = Jawnosc_Cen_Zrodlo_Danych::efektywna_cena_lokalu( $post_id );
				echo $cena === null
					? '—'
					: esc_html( number_format( $cena, 2, ',', ' ' ) );
				break;
			case 'jc_pozycje':
				printf(
					'%d / %d / %d',
					count( Jawnosc_Cen_Pozycje::pobierz( $post_id, 'pomieszczenia' ) ),
					count( Jawnosc_Cen_Pozycje::pobierz( $post_id, 'prawa' ) ),
					count( Jawnosc_Cen_Pozycje::pobierz( $post_id, 'swiadczenia' ) )
				);
				break;
		}
	}

	public static function kolumny_inwestycji( $kolumny ) {
		$nowe = [];
		foreach ( $kolumny as $klucz => $etykieta ) {
			$nowe[ $klucz ] = $etykieta;
			if ( $klucz === 'title' ) {
				$nowe['jc_adres']   = 'Lokalizacja';
				$nowe['jc_wgs']     = 'WGS-84';
				$nowe['jawcen_lokale']  = 'Lokale';
			}
		}
		return $nowe;
	}

	public static function kolumna_inwestycji( $kolumna, $post_id ) {
		switch ( $kolumna ) {
			case 'jc_adres':
				$czesci = array_filter( [
					get_field( 'jawcen_inw_miejscowosc', $post_id ),
					get_field( 'jawcen_inw_ulica', $post_id ),
					get_field( 'jawcen_inw_numer_nieruchomosci', $post_id ),
				] );
				echo $czesci ? esc_html( implode( ' ', $czesci ) ) : '—';
				break;
			case 'jc_wgs':
				$dl = get_field( 'jawcen_inw_dlugosc_geograficzna', $post_id );
				$sz = get_field( 'jawcen_inw_szerokosc_geograficzna', $post_id );
				if ( $dl === '' || $sz === '' || $dl === null || $sz === null ) {
					echo '<span style="color:#b32d2e">brak</span>';
				} else {
					echo '<code>' . esc_html( $sz . ', ' . $dl ) . '</code>';
				}
				break;
			case 'jawcen_lokale':
				$ile = new WP_Query( [
					'post_type'      => self::CPT_LOKAL,
					'post_status'    => 'publish',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- tak właśnie łączymy lokal z inwestycją; zmierzone: 600 rekordów w 1,2 s
					'meta_query'     => [ [ 'key' => self::META_INWESTYCJA, 'value' => (int) $post_id ] ],
				] );
				echo (int) $ile->found_posts;
				break;
		}
	}

	public static function filtr_inwestycji() {
		global $typenow;
		if ( $typenow !== self::CPT_LOKAL ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- filtr listy w panelu tylko czyta, a wartość i tak rzutujemy na liczbę
		$wybrana = isset( $_GET['jc_filtr_inwestycja'] ) ? (int) $_GET['jc_filtr_inwestycja'] : 0;
		echo '<select name="jc_filtr_inwestycja"><option value="0">Wszystkie inwestycje</option>';
		foreach ( self::inwestycje() as $inwestycja ) {
			printf(
				'<option value="%d" %s>%s</option>',
				(int) $inwestycja->ID,
				selected( $wybrana, $inwestycja->ID, false ),
				esc_html( $inwestycja->post_title )
			);
		}
		echo '</select>';
	}

	public static function zastosuj_filtr_inwestycji( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}
		if ( $query->get( 'post_type' ) !== self::CPT_LOKAL ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- jak wyżej: odczyt filtra listy, bez skutków ubocznych
		$wybrana = isset( $_GET['jc_filtr_inwestycja'] ) ? (int) $_GET['jc_filtr_inwestycja'] : 0;
		if ( $wybrana > 0 ) {
			$query->set( 'meta_query', [ [ 'key' => self::META_INWESTYCJA, 'value' => $wybrana ] ] );
		}
	}
}
