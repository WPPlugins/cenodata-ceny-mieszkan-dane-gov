<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Zbiera dane z WordPressa do tablic, których oczekuje Jawnosc_Cen_Rekordy.
 * Cała wiedza o tym, gdzie co leży w panelu, jest tutaj — i tylko tutaj.
 */
class Jawnosc_Cen_Zrodlo_Danych {

	/**
	 * @return array{firma: array, inwestycje: array[]}
	 */
	public static function zbierz() {
		$inwestycje = self::inwestycje();
		return [
			'firma'       => self::firma(),
			'inwestycje'  => $inwestycje,
			'poza_plikiem'=> self::lokale_poza_plikiem( wp_list_pluck( $inwestycje, 'post_id' ) ),
		];
	}

	/**
	 * Opublikowane lokale włączone do raportowania, które mimo to nie trafią do pliku.
	 *
	 * Generator chodzi po inwestycjach i bierze ich lokale, więc lokal bez inwestycji albo
	 * przypisany do inwestycji usuniętej, w koszu czy zostawionej jako szkic **nigdy nie wchodzi
	 * do pętli**. Bez tej kontroli znikałby z pliku bez śladu: generacja kończy się sukcesem,
	 * liczba rekordów po prostu jest mniejsza. Przy obowiązku raportowania kompletu cen to
	 * najgorszy możliwy rodzaj awarii, bo nic jej nie widać.
	 *
	 * Nie zgłaszamy przypadków zamierzonych: lokalu z wyłączonym przełącznikiem „Raportuj"
	 * ani lokalu w inwestycji, która ma wyłączone raportowanie.
	 *
	 * @param int[] $id_raportowanych identyfikatory inwestycji, które wchodzą do pliku
	 * @return array[] każdy wpis: post_id, tytul, powod
	 */
	public static function lokale_poza_plikiem( array $id_raportowanych ) {
		$id_raportowanych = array_map( 'intval', $id_raportowanych );

		$lokale = get_posts( [
			'post_type'      => Jawnosc_Cen_Typy_Tresci::CPT_LOKAL,
			'posts_per_page' => -1,
			'post_status'    => 'publish',
			'orderby'        => 'title',
			'order'          => 'ASC',
		] );

		$out = [];
		foreach ( $lokale as $post ) {
			if ( ! self::raportowac( $post->ID, 'raportuj' ) ) {
				continue; // świadomie wyłączony z raportowania
			}
			$inwestycja = Jawnosc_Cen_Typy_Tresci::inwestycja_lokalu( $post->ID );

			if ( $inwestycja && in_array( (int) $inwestycja, $id_raportowanych, true ) ) {
				continue; // trafi do pliku
			}

			if ( ! $inwestycja ) {
				$powod = 'lokal nie ma przypisanej inwestycji';
			} else {
				$status = get_post_status( $inwestycja );
				if ( $status === false ) {
					$powod = 'przypisana inwestycja została usunięta';
				} elseif ( $status === 'trash' ) {
					$powod = 'przypisana inwestycja jest w koszu';
				} elseif ( $status !== 'publish' ) {
					$powod = sprintf( 'przypisana inwestycja nie jest opublikowana (status: %s)', $status );
				} elseif ( ! self::raportowac( $inwestycja, 'inw_raportuj' ) ) {
					continue; // inwestycja świadomie wyłączona z raportowania
				} else {
					$powod = 'nieznany powód — zgłoś to jako błąd wtyczki';
				}
			}

			$out[] = [
				'post_id' => (int) $post->ID,
				'tytul'   => $post->post_title,
				'powod'   => $powod,
			];
		}
		return $out;
	}

	/**
	 * Grupy A, B i C — ze strony ustawień.
	 *
	 * @return array
	 */
	public static function firma() {
		$out = [];
		foreach ( [ 'A', 'B', 'C' ] as $grupa ) {
			foreach ( Jawnosc_Cen_Pola::grupa( $grupa ) as $pole ) {
				$out[ $pole['slug'] ] = Jawnosc_Cen_Plugin::ustawienie( $pole['slug'], '' );
			}
		}
		return $out;
	}

	/**
	 * Inwestycje wraz z lokalami, pomieszczeniami, prawami i świadczeniami.
	 *
	 * @return array[]
	 */
	public static function inwestycje() {
		$posty = get_posts( [
			'post_type'      => Jawnosc_Cen_Typy_Tresci::CPT_INWESTYCJA,
			'posts_per_page' => -1,
			'post_status'    => 'publish',
			'orderby'        => 'title',
			'order'          => 'ASC',
		] );

		$out = [];
		foreach ( $posty as $post ) {
			if ( ! self::raportowac( $post->ID, 'inw_raportuj' ) ) {
				continue;
			}
			$out[] = [
				'post_id' => (int) $post->ID,
				'nazwa'   => $post->post_title,
				'dane'    => self::dane_inwestycji( $post->ID ),
				// Świadomie obok `dane`, a nie w środku: `dane` to grupa D załącznika i trafia
				// prosto do writerów, więc każdy obcy klucz byłby tam polem widmo. Prospekt
				// jest wyłącznie do pokazania na stronie.
				'prospekt' => self::prospekt( $post->ID ),
				'lokale'  => self::lokale( $post->ID ),
			];
		}
		return $out;
	}

	/**
	 * Adres prospektu informacyjnego inwestycji — do pokazania na stronie.
	 *
	 * Nie jest polem załącznika. Rozporządzenie go nie przewiduje i do pliku nie idzie.
	 *
	 * @param int $post_id
	 * @return string pusty napis, gdy prospektu nie wgrano
	 */
	public static function prospekt( $post_id ) {
		return self::zalacznik( get_field( 'jawcen_inw_prospekt', $post_id ) );
	}

	/**
	 * Adres pliku z pola typu „file".
	 *
	 * Pola są ustawione na zwracanie adresu, ale instalacje bywają starsze, a format da się
	 * przestawić w panelu — wtedy przychodzi tablica albo samo ID załącznika.
	 *
	 * @param mixed $v
	 * @return string
	 */
	protected static function zalacznik( $v ) {
		if ( is_array( $v ) ) {
			$v = $v['url'] ?? '';
		} elseif ( is_numeric( $v ) ) {
			$v = function_exists( 'wp_get_attachment_url' ) ? (string) wp_get_attachment_url( (int) $v ) : '';
		}
		return trim( (string) $v );
	}

	/**
	 * Grupa D jednej inwestycji.
	 *
	 * @param int $post_id
	 * @return array
	 */
	public static function dane_inwestycji( $post_id ) {
		return [
			'inwestycja_wojewodztwo'           => get_field( 'jawcen_inw_wojewodztwo', $post_id ),
			'inwestycja_powiat'                => get_field( 'jawcen_inw_powiat', $post_id ),
			'inwestycja_gmina'                 => get_field( 'jawcen_inw_gmina', $post_id ),
			'inwestycja_miejscowosc'           => get_field( 'jawcen_inw_miejscowosc', $post_id ),
			'inwestycja_ulica'                 => get_field( 'jawcen_inw_ulica', $post_id ),
			'inwestycja_numer_nieruchomosci'   => get_field( 'jawcen_inw_numer_nieruchomosci', $post_id ),
			'inwestycja_kod_pocztowy'          => get_field( 'jawcen_inw_kod_pocztowy', $post_id ),
			'inwestycja_dlugosc_geograficzna'  => get_field( 'jawcen_inw_dlugosc_geograficzna', $post_id ),
			'inwestycja_szerokosc_geograficzna'=> get_field( 'jawcen_inw_szerokosc_geograficzna', $post_id ),
		];
	}

	/**
	 * Lokale jednej inwestycji.
	 *
	 * @param int $inwestycja_id
	 * @return array[]
	 */
	public static function lokale( $inwestycja_id ) {
		$posty = get_posts( [
			'post_type'      => Jawnosc_Cen_Typy_Tresci::CPT_LOKAL,
			'posts_per_page' => -1,
			'post_status'    => 'publish',
			'orderby'        => 'title',
			'order'          => 'ASC',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- tak właśnie łączymy lokal z inwestycją; zmierzone: 600 rekordów w 1,2 s
			'meta_query'     => [ [
				'key'   => Jawnosc_Cen_Typy_Tresci::META_INWESTYCJA,
				'value' => (int) $inwestycja_id,
			] ],
		] );

		$rodzaj_domyslny = get_field( 'jawcen_inw_rodzaj_domyslny', $inwestycja_id );

		$out = [];
		foreach ( $posty as $post ) {
			if ( ! self::raportowac( $post->ID, 'raportuj' ) ) {
				continue;
			}
			$out[] = [
				'post_id'       => (int) $post->ID,
				'tytul'         => $post->post_title,
				'powierzchnia'  => Jawnosc_Cen_Rekordy::na_liczbe( get_field( 'jawcen_powierzchnia', $post->ID ) ),
				// Status nie jest polem załącznika — rozporządzenie go nie przewiduje.
				// Używa go tabela na stronie i historia zmian, do pliku nie trafia.
				'status'        => (string) get_field( 'jawcen_status_lokalu', $post->ID ),
				// Trzy dane spoza załącznika, wyłącznie dla tabeli na stronie. Leżą obok
				// `dane`, nie w środku, bo `dane` idzie prosto do writerów.
				'kondygnacja'   => trim( (string) get_field( 'jawcen_kondygnacja', $post->ID ) ),
				'pokoje'        => (string) get_field( 'jawcen_pokoje', $post->ID ),
				'karta'         => self::zalacznik( get_field( 'jawcen_karta_lokalu', $post->ID ) ),
				'dane'          => self::dane_lokalu( $post->ID, $rodzaj_domyslny ),
				'pomieszczenia' => Jawnosc_Cen_Pozycje::pobierz( $post->ID, 'pomieszczenia' ),
				'prawa'         => Jawnosc_Cen_Pozycje::pobierz( $post->ID, 'prawa' ),
				'swiadczenia'   => Jawnosc_Cen_Pozycje::pobierz( $post->ID, 'swiadczenia' ),
				// Historia zmian nie idzie do pliku — plik ma tylko znaczniki „obowiązuje od".
				// Potrzebuje jej tabela na stronie: art. 19a ust. 2 ustawy każe zachować na niej
				// dotychczas podane ceny, a nie tylko bieżącą.
				'historia'      => Jawnosc_Cen_Historia_Cen::pobierz( $post->ID ),
			];
		}
		return $out;
	}

	/**
	 * Grupa E jednego lokalu.
	 *
	 * @param int    $post_id
	 * @param string $rodzaj_domyslny
	 * @return array
	 */
	public static function dane_lokalu( $post_id, $rodzaj_domyslny = '' ) {
		$rodzaj = trim( (string) get_field( 'jawcen_rodzaj_nieruchomosci', $post_id ) );
		if ( $rodzaj === '' ) {
			$rodzaj = (string) $rodzaj_domyslny;
		}

		return [
			'lokal_rodzaj'        => $rodzaj,
			'lokal_identyfikator' => Jawnosc_Cen_Identyfikator::lokalu( $post_id, true ),
			'lokal_cena_m2'       => Jawnosc_Cen_Rekordy::na_liczbe( get_field( 'jawcen_cena_m2', $post_id ) ),
			'lokal_cena_m2_od'    => Jawnosc_Cen_Historia_Cen::cena_m2_od( $post_id ),
			'lokal_cena'          => self::efektywna_cena_lokalu( $post_id ),
			'lokal_cena_od'       => Jawnosc_Cen_Historia_Cen::cena_lokalu_od( $post_id ),
		];
	}

	/**
	 * Cena lokalu, która naprawdę pójdzie do pliku w polu E5.
	 *
	 * Załącznik opisuje E5 jako iloczyn ceny za 1 m² i powierzchni użytkowej, więc gdy kwoty
	 * nie wpisano wprost, liczymy ją z tych dwóch wartości.
	 *
	 * ⚠ To jest jedyne miejsce, w którym ta cena powstaje. Historia zmian musi patrzeć właśnie
	 * tutaj, a nie na samo pole `cena_lokalu` — inaczej zmiana ceny za metr albo powierzchni
	 * zmieniłaby cenę w pliku, zostawiając w polu E6 znacznik czasu sprzed tej zmiany.
	 *
	 * @param int $post_id
	 * @return float|null
	 */
	public static function efektywna_cena_lokalu( $post_id ) {
		$wpisana = Jawnosc_Cen_Rekordy::na_liczbe( get_field( 'jawcen_cena_lokalu', $post_id ) );
		if ( $wpisana !== null ) {
			return $wpisana;
		}
		$cena_m2      = Jawnosc_Cen_Rekordy::na_liczbe( get_field( 'jawcen_cena_m2', $post_id ) );
		$powierzchnia = Jawnosc_Cen_Rekordy::na_liczbe( get_field( 'jawcen_powierzchnia', $post_id ) );
		if ( $cena_m2 === null || $powierzchnia === null ) {
			return null;
		}
		// Mnożymy cenę za metr już zaokrągloną do dwóch miejsc, czyli tę, która trafi do pola E3.
		// Inaczej czytający plik pomnożyłby E3 przez powierzchnię i dostał inną liczbę niż E5.
		return round( round( $cena_m2, 2 ) * $powierzchnia, 2 );
	}

	/**
	 * Przełącznik „Raportuj" — brak wartości traktujemy jak włączony,
	 * żeby dane sprzed dodania pola nie wypadły z pliku.
	 *
	 * @param int    $post_id
	 * @param string $pole
	 * @return bool
	 */
	protected static function raportowac( $post_id, $pole ) {
		$v = get_field( $pole, $post_id );
		if ( $v === null || $v === '' ) {
			return true;
		}
		return (bool) $v;
	}
}
