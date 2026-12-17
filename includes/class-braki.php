<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Braki: pilnuje, żeby plik nie okazał się niekompletny w ciszy.
 *
 * ⚠ Po co to jest, obok czujki. Czujka pilnuje, czy plik jest ŚWIEŻY. To jest druga awaria,
 * której nie widać, i wygląda dokładnie odwrotnie: codzienne zadanie chodzi, plik ma dzisiejszą
 * datę, czujka milczy, portal pobiera — tylko w pliku nie ma części lokali, bo walidacja
 * odrzuciła ich rekordy albo lokal w ogóle nie wszedł do zestawienia. Z zewnątrz nie da się
 * tego zauważyć: plik jest poprawny, po prostu krótszy.
 *
 * Generator zgłasza to e-mailem i wpisuje do logu, ale e-mail da się przeoczyć, odfiltrować
 * albo wysłać na adres, którego nikt nie czyta, a na stronę raportowania nikt nie wchodzi bez
 * powodu. Dlatego ta sama informacja wychodzi na KAŻDY ekran panelu, tak samo jak ostrzeżenie
 * czujki, i gaśnie sama — pierwsza generacja bez braków przestawia opcję, z której czytamy stan.
 *
 * Świadomie bez możliwości zamknięcia ostrzeżenia. Pominięty lokal to zawsze błąd w danych,
 * a nie decyzja: lokal, którego nie chcemy raportować, wyłącza się przełącznikiem „Raportuj"
 * i wtedy nie jest pominięty, tylko legalnie nieobecny — ostrzeżenie o nim nie mówi.
 */
class Jawnosc_Cen_Braki {

	/** Ile pozycji wymienić z nazwy, zanim przejdziemy do „i dalsze". */
	const MAX_ETYKIET = 5;

	public static function init() {
		add_action( 'admin_notices', [ __CLASS__, 'notice' ] );
	}

	// -------------------- czysta logika (bez WordPressa) --------------------

	/**
	 * Etykiety pozycji, które wypadły z pliku — po jednej na lokal, nie na wiersz.
	 *
	 * Jeden lokal z trzema pomieszczeniami daje trzy rekordy, więc błąd na nim pojawiłby się
	 * trzy razy. Z opisu kontekstu wyrzucamy część „wiersz 2 z 3" i dopiero wtedy odsiewamy
	 * powtórzenia, żeby w ostrzeżeniu stał lokal, a nie trzy wiersze tego samego lokalu.
	 *
	 * @param array $bledy     błędy per indeks rekordu (indeks => komunikaty)
	 * @param array $konteksty konteksty per indeks rekordu
	 * @param array $poza      lokale, które nie weszły do zestawienia (z $dane['poza_plikiem'])
	 * @param int   $max       ile etykiet zwrócić
	 * @return array{etykiety: string[], wiecej: int}
	 */
	public static function etykiety( array $bledy, array $konteksty, array $poza = [], $max = self::MAX_ETYKIET ) {
		$wszystkie = [];

		foreach ( array_keys( $bledy ) as $index ) {
			$kontekst = $konteksty[ $index ] ?? [];
			unset( $kontekst['wiersz'], $kontekst['wierszy'] );
			$wszystkie[] = Jawnosc_Cen_Walidator::opis_kontekstu( $kontekst );
		}

		foreach ( $poza as $lokal ) {
			$wszystkie[] = Jawnosc_Cen_Walidator::opis_kontekstu( [
				'lokal'   => $lokal['tytul'] ?? '',
				'post_id' => $lokal['post_id'] ?? 0,
			] );
		}

		$wszystkie = array_values( array_unique( $wszystkie ) );

		return [
			'etykiety' => array_slice( $wszystkie, 0, max( 0, (int) $max ) ),
			'wiecej'   => max( 0, count( $wszystkie ) - max( 0, (int) $max ) ),
		];
	}

	/**
	 * Ocena stanu z samego podsumowania ostatniej generacji.
	 *
	 * Wydzielona od WordPressa, żeby dała się sprawdzić testem w każdej kombinacji — także
	 * takiej, której na żywej instalacji nie wywoła się na żądanie.
	 *
	 * @param mixed $ostatnia zawartość opcji jawnosc_cen_ostatnia_generacja
	 * @return array{niekompletny: bool, wypadlo: bool, opis: string, etykiety: string[], wiecej: int, czas: string}
	 *         `wypadlo` oddziela brak danych w pliku (poważniejszy) od samych błędów generacji.
	 */
	public static function stan( $ostatnia ) {
		$spokoj = [
			'niekompletny' => false,
			'wypadlo'      => false,
			'opis'         => '',
			'etykiety'     => [],
			'wiecej'       => 0,
			'czas'         => '',
		];

		// Świeża instalacja: nic jeszcze nie powstało, więc nie ma o czym ostrzegać.
		if ( ! is_array( $ostatnia ) || empty( $ostatnia['czas'] ) ) {
			return $spokoj;
		}

		$pominietych  = (int) ( $ostatnia['pominietych'] ?? 0 );
		$poza_plikiem = (int) ( $ostatnia['poza_plikiem'] ?? 0 );
		$bledow       = (int) ( $ostatnia['bledow'] ?? 0 );

		if ( $pominietych === 0 && $poza_plikiem === 0 && $bledow === 0 ) {
			return $spokoj;
		}

		// Dwie różne rzeczy liczone osobno, bo to różne jednostki: rekord to wiersz pliku,
		// a lokal poza zestawieniem nie ma ani jednego wiersza. Sumowanie ich w jedną liczbę
		// dawałoby komunikat, z którego nie wynika, czego szukać.
		$czesci = [];
		if ( $pominietych > 0 ) {
			$czesci[] = sprintf( '%d rekord(ów) odrzuconych przez walidację', $pominietych );
		}
		if ( $poza_plikiem > 0 ) {
			$czesci[] = sprintf( '%d lokal(e) poza zestawieniem', $poza_plikiem );
		}

		$wypadlo = ! empty( $czesci );

		return [
			'niekompletny' => true,
			'wypadlo'      => $wypadlo,
			'opis'         => $wypadlo
				? implode( ' i ', $czesci )
				: sprintf( '%d błąd(ów) zgłoszonych przy generacji', $bledow ),
			'etykiety'     => array_values( (array) ( $ostatnia['ktore_wypadly'] ?? [] ) ),
			'wiecej'       => (int) ( $ostatnia['wypadlo_wiecej'] ?? 0 ),
			'czas'         => (string) $ostatnia['czas'],
		];
	}

	// -------------------- reakcja --------------------

	/**
	 * Ostrzeżenie na każdym ekranie panelu — tak jak przy czujce, bo na stronę raportowania
	 * wchodzi się dopiero wtedy, gdy się już coś podejrzewa.
	 */
	/**
	 * Ekrany, na których ten komunikat ma sens.
	 *
	 * Komunikat mówi o niezgodności z obowiązkiem raportowania, więc nie może być
	 * niezauważalny — ale nie musi też stać na każdym ekranie panelu. Pokazujemy go tam,
	 * gdzie trafia osoba odpowiedzialna: na pulpicie, na liście wtyczek i na wszystkich
	 * ekranach samej wtyczki. Gdy funkcji ekranu nie ma (testy), nie blokujemy niczego.
	 *
	 * @return bool
	 */
	public static function wlasciwy_ekran() {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return true;
		}
		$ekran = get_current_screen();
		if ( ! $ekran ) {
			return true;
		}
		if ( in_array( $ekran->id, [ 'dashboard', 'plugins' ], true ) ) {
			return true;
		}
		if ( in_array( $ekran->post_type, [ Jawnosc_Cen_Typy_Tresci::CPT_INWESTYCJA, Jawnosc_Cen_Typy_Tresci::CPT_LOKAL ], true ) ) {
			return true;
		}
		return strpos( (string) $ekran->id, 'jawnosc-cen' ) !== false;
	}

	public static function notice() {
		if ( ! current_user_can( Jawnosc_Cen_Uprawnienia::ZDOLNOSC ) ) {
			return;
		}
		if ( ! self::wlasciwy_ekran() ) {
			return;
		}

		$stan = self::stan( get_option( 'jawnosc_cen_ostatnia_generacja', [] ) );
		if ( ! $stan['niekompletny'] ) {
			return;
		}

		$kto = '';
		if ( $stan['etykiety'] ) {
			$kto = sprintf(
				' Dotyczy: %s%s.',
				implode( '; ', $stan['etykiety'] ),
				$stan['wiecej'] > 0 ? sprintf( ' i dalszych %d', $stan['wiecej'] ) : ''
			);
		}

		if ( $stan['wypadlo'] ) {
			printf(
				'<div class="notice notice-error"><p><strong>Plik z cenami jest niekompletny.</strong> '
				. 'Z generacji o %s wypadło: %s.%s Plik powstał i portal go pobiera, więc z zewnątrz '
				. 'nie widać, że czegoś w nim nie ma — a te ceny nie są raportowane. '
				. '<a href="%s">Otwórz stronę raportowania</a> i kliknij „Sprawdź dane bez zapisu", '
				. 'żeby zobaczyć powody.</p></div>',
				esc_html( $stan['czas'] ),
				esc_html( $stan['opis'] ),
				esc_html( $kto ),
				esc_url( Jawnosc_Cen_Admin_Page::url_strony() )
			);
			return;
		}

		printf(
			'<div class="notice notice-warning"><p><strong>Ostatnia generacja zgłosiła błędy.</strong> '
			. 'Plik z cenami powstał z wszystkich lokali, ale generacja o %s zgłosiła %s. '
			. 'Może to dotyczyć pliku dziennego, po który sięga portal. '
			. '<a href="%s">Otwórz stronę raportowania</a> — tam jest log.</p></div>',
			esc_html( $stan['czas'] ),
			esc_html( $stan['opis'] ),
			esc_url( Jawnosc_Cen_Admin_Page::url_strony() )
		);
	}
}
