<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Spina całość: zebranie danych → budowa rekordów → walidacja → zapis pliku → archiwum → log.
 */
class Jawnosc_Cen_Generator {

	/** Nazwa pliku, pod którą zawsze leży najnowsze zestawienie. */
	const NAZWA_AKTUALNEGO = 'aktualny';

	/** Wzór nazwy pliku dziennego — jak w nazwie wzorcowego dokumentu ministerstwa. */
	const PREFIKS_ARCHIWUM = 'ceny-ofertowe-mieszkan-dewelopera';

	/** Ile przykładowych lokali pokazać przy błędzie dotyczącym wielu rekordów. */
	const PRZYKLADOW_W_GRUPIE = 3;

	/** Ile różnych rodzajów problemów wypisać, zanim przejdziemy do podsumowania. */
	const MAX_RODZAJOW = 50;

	/**
	 * @param array $opcje {
	 *     @type string $format     klucz formatu; domyślnie z ustawień
	 *     @type string $data       data archiwum RRRR-MM-DD; domyślnie dziś
	 *     @type bool   $powiadom   czy wysłać e-mail przy błędach i ostrzeżeniach
	 * }
	 * @return array podsumowanie generacji
	 * @throws RuntimeException
	 */
	public static function generuj( array $opcje = [] ) {
		$format   = $opcje['format'] ?? Jawnosc_Cen_Writery::wybrany_format();
		$data     = $opcje['data'] ?? current_time( 'Y-m-d' );
		$powiadom = ! empty( $opcje['powiadom'] );

		$writer = Jawnosc_Cen_Writery::writer( $format );

		$dane      = Jawnosc_Cen_Zrodlo_Danych::zbierz();
		$zbudowane = Jawnosc_Cen_Rekordy::zbuduj( $dane );
		$rekordy   = $zbudowane['rekordy'];
		$konteksty = $zbudowane['konteksty'];

		$walidacja = Jawnosc_Cen_Walidator::sprawdz( $rekordy, $konteksty );

		// Lokale, które nie weszły do pętli po inwestycjach, nie mają rekordu, więc walidator
		// ich nie widzi. Zgłaszamy je osobno — inaczej zniknęłyby z pliku bez śladu.
		foreach ( (array) ( $dane['poza_plikiem'] ?? [] ) as $lokal ) {
			$walidacja['globalne_bledy'][] = sprintf(
				'Lokal „%s" (#%d) nie trafił do pliku: %s. Dopóki tego nie poprawisz, jego ceny '
				. 'nie są raportowane.',
				$lokal['tytul'],
				$lokal['post_id'],
				$lokal['powod']
			);
		}

		$opisy_bledow      = self::opisy( $walidacja['bledy'], $konteksty );
		$opisy_ostrzezen   = self::opisy( $walidacja['ostrzezenia'], $konteksty );
		$opisy_bledow      = array_merge( $walidacja['globalne_bledy'], $opisy_bledow );
		$opisy_ostrzezen   = array_merge( $walidacja['globalne_ostrzezenia'], $opisy_ostrzezen );

		$przerwij = (bool) Jawnosc_Cen_Plugin::ustawienie( 'przerwij_przy_bledach', false );
		if ( $opisy_bledow && $przerwij ) {
			self::zglos_problem(
				'Walidacja znalazła błędy, a w ustawieniach wybrano przerwanie generacji. Plik nie został zmieniony.',
				$opisy_bledow,
				$opisy_ostrzezen,
				$powiadom
			);
			throw new RuntimeException(
				'Walidacja znalazła ' . count( $opisy_bledow ) . ' błąd(y), a ustawienia każą wtedy przerwać generację.'
			);
		}

		// Rekordy z błędami do pliku nie idą.
		$do_zapisu = [];
		foreach ( $rekordy as $i => $rekord ) {
			if ( isset( $walidacja['bledy'][ $i ] ) ) {
				continue;
			}
			$do_zapisu[] = $rekord;
		}
		$pominietych = count( $rekordy ) - count( $do_zapisu );

		if ( empty( $do_zapisu ) ) {
			self::zglos_problem(
				'Nie został ani jeden poprawny rekord — plik nie został zmieniony.',
				$opisy_bledow,
				$opisy_ostrzezen,
				$powiadom
			);
			// Bez ścieżki na dysku — ten komunikat trafia też do publicznej odpowiedzi HTTP.
			throw new RuntimeException(
				'Brak poprawnych rekordów do zapisania. Szczegóły w logu wtyczki i na ekranie Raportowanie.'
			);
		}

		$katalog  = trailingslashit( Jawnosc_Cen_Plugin::uploads_dir() );

		// Instalacje sprzed tej wersji mają .htaccess bez blokady plików tymczasowych,
		// a hak aktywacji nie odpala się przy aktualizacji plików wtyczki.
		Jawnosc_Cen_Plugin::zadbaj_o_htaccess();

		// Pliki tymczasowe po przerwanej generacji nie mają się zbierać w nieskończoność.
		$sprzatniete = Jawnosc_Cen_Pliki::posprzataj( $katalog );
		if ( $sprzatniete > 0 ) {
			Jawnosc_Cen_Log::zapisz( sprintf(
				'Usunięto %d plik(i) tymczasowe po wcześniejszej przerwanej generacji.',
				$sprzatniete
			) );
		}

		$sciezka  = $katalog . self::NAZWA_AKTUALNEGO . '.' . $writer->klucz();
		$writer->zapisz( $do_zapisu, $sciezka );

		$archiwum = $katalog . self::nazwa_archiwum( $data, $writer->klucz() );
		// Kopia dzienna to ta, po którą sięga portal — gdyby się nie udała, dzień wypadłby
		// z pliku zasilającego bez śladu, więc wynik sprawdzamy.
		if ( ! @copy( $sciezka, $archiwum ) ) {
			$komunikat = sprintf(
				'Nie udało się zapisać pliku dziennego %s. Plik bieżący powstał, ale ten dzień '
				. 'nie trafi do pliku zasilającego portal. Najczęstsza przyczyna to brak miejsca '
				. 'na dysku albo prawa do katalogu.',
				basename( $archiwum )
			);
			Jawnosc_Cen_Log::zapisz( 'BŁĄD: ' . $komunikat );
			$opisy_bledow[] = $komunikat;
		}

		Jawnosc_Cen_Log::zapisz( sprintf(
			'Wygenerowano %s w formacie %s: %d rekord(ów)%s. Archiwum: %s.',
			basename( $sciezka ),
			strtoupper( $writer->klucz() ),
			count( $do_zapisu ),
			$pominietych > 0 ? sprintf( ', pominięto %d z powodu błędów', $pominietych ) : '',
			basename( $archiwum )
		) );

		if ( $opisy_bledow || $opisy_ostrzezen ) {
			self::zglos_problem(
				sprintf(
					'Plik powstał z %d rekordów, ale walidacja ma uwagi.%s',
					count( $do_zapisu ),
					$pominietych > 0 ? sprintf( ' Pominięto %d rekord(ów).', $pominietych ) : ''
				),
				$opisy_bledow,
				$opisy_ostrzezen,
				$powiadom
			);
		}

		// Co dokładnie wypadło z pliku — żeby ostrzeżenie w panelu mogło wymienić lokale
		// z nazwy, a nie tylko podać liczbę. Bez tego administrator wie, że czegoś brakuje,
		// ale nie wie czego, i musi szukać w logu.
		$poza  = (array) ( $dane['poza_plikiem'] ?? [] );
		$ktore = Jawnosc_Cen_Braki::etykiety( $walidacja['bledy'], $konteksty, $poza );

		update_option( 'jawnosc_cen_ostatnia_generacja', [
			'czas'           => current_time( 'Y-m-d H:i:s' ),
			'format'         => $writer->klucz(),
			'rekordow'       => count( $do_zapisu ),
			'pominietych'    => $pominietych,
			'poza_plikiem'   => count( $poza ),
			'ktore_wypadly'  => $ktore['etykiety'],
			'wypadlo_wiecej' => $ktore['wiecej'],
			'bledow'         => count( $opisy_bledow ),
			'ostrzezen'      => count( $opisy_ostrzezen ),
		], false );

		// Plik jest świeży, więc czujka zaczyna liczyć od nowa. Bez tego kolejna awaria
		// musiałaby czekać na upływ doby od poprzedniego e-maila, żeby się odezwać.
		Jawnosc_Cen_Czujka::zapomnij();

		return [
			'sciezka'     => $sciezka,
			'archiwum'    => $archiwum,
			'format'      => $writer->klucz(),
			'rekordow'    => count( $do_zapisu ),
			'pominietych' => $pominietych,
			'bledy'       => $opisy_bledow,
			'ostrzezenia' => $opisy_ostrzezen,
		];
	}

	/**
	 * Nazwa pliku dziennego, np. ceny-ofertowe-mieszkan-dewelopera-nazwa-2026-11-24.xlsx
	 *
	 * @param string $data
	 * @param string $rozszerzenie
	 * @return string
	 */
	public static function nazwa_archiwum( $data, $rozszerzenie ) {
		$firma = sanitize_title( (string) Jawnosc_Cen_Plugin::ustawienie( 'firma_nazwa', '' ) );
		if ( $firma === '' ) {
			$firma = 'deweloper';
		}
		return sprintf( '%s-%s-%s.%s', self::PREFIKS_ARCHIWUM, $firma, $data, $rozszerzenie );
	}

	/**
	 * Pliki dzienne leżące w katalogu: data → ścieżka. Przy kilku formatach na tę samą datę
	 * wybierany jest format ustawiony w panelu.
	 *
	 * @return array<string,string> posortowane rosnąco po dacie
	 */
	public static function archiwa() {
		$katalog = trailingslashit( Jawnosc_Cen_Plugin::uploads_dir() );
		if ( ! is_dir( $katalog ) ) {
			return [];
		}
		$preferowany = Jawnosc_Cen_Writery::wybrany_format();
		$rozszerzenia = array_keys( Jawnosc_Cen_Writery::wszystkie() );

		$out = [];
		foreach ( glob( $katalog . self::PREFIKS_ARCHIWUM . '-*' ) ?: [] as $sciezka ) {
			if ( ! preg_match( '/-(\d{4}-\d{2}-\d{2})\.([a-z0-9]+)$/', $sciezka, $m ) ) {
				continue;
			}
			if ( ! in_array( $m[2], $rozszerzenia, true ) ) {
				continue;
			}
			$data = $m[1];
			if ( isset( $out[ $data ] ) && $m[2] !== $preferowany ) {
				continue;
			}
			$out[ $data ] = $sciezka;
		}
		ksort( $out );
		return $out;
	}

	/**
	 * Ścieżka najnowszego pliku „aktualny" w wybranym formacie.
	 *
	 * @param string|null $format
	 * @return string
	 */
	public static function sciezka_aktualnego( $format = null ) {
		$format = $format ?: Jawnosc_Cen_Writery::wybrany_format();
		return trailingslashit( Jawnosc_Cen_Plugin::uploads_dir() ) . self::NAZWA_AKTUALNEGO . '.' . $format;
	}

	/**
	 * Opisy problemów złożone z komunikatów walidatora i opisu rekordu.
	 *
	 * @param array $per_rekord
	 * @param array $konteksty
	 * @return string[]
	 */
	protected static function opisy( array $per_rekord, array $konteksty ) {
		// Ten sam błąd potrafi dotyczyć setek rekordów naraz — wystarczy, że ktoś zapomni
		// ustawić jedno pole na inwestycji. Wypisywanie go osobno dla każdego lokalu zalewa
		// log i czyni e-mail nieczytelnym, więc grupujemy po treści komunikatu.
		$grupy = [];
		foreach ( $per_rekord as $index => $komunikaty ) {
			$opis = Jawnosc_Cen_Walidator::opis_kontekstu( $konteksty[ $index ] ?? [] );
			foreach ( $komunikaty as $komunikat ) {
				if ( ! isset( $grupy[ $komunikat ] ) ) {
					$grupy[ $komunikat ] = [];
				}
				$grupy[ $komunikat ][] = $opis;
			}
		}

		$out = [];
		foreach ( $grupy as $komunikat => $gdzie ) {
			if ( count( $gdzie ) === 1 ) {
				$out[] = $gdzie[0] . ': ' . $komunikat;
				continue;
			}
			$przyklady = array_slice( $gdzie, 0, self::PRZYKLADOW_W_GRUPIE );
			$out[] = sprintf(
				'%s Dotyczy %d rekordów, m.in.: %s%s',
				$komunikat,
				count( $gdzie ),
				implode( '; ', $przyklady ),
				count( $gdzie ) > count( $przyklady ) ? ' i dalsze' : ''
			);
		}

		if ( count( $out ) > self::MAX_RODZAJOW ) {
			$pominieto = count( $out ) - self::MAX_RODZAJOW;
			$out = array_slice( $out, 0, self::MAX_RODZAJOW );
			$out[] = sprintf( '… oraz %d innych rodzajów problemów — popraw powyższe i uruchom ponownie.', $pominieto );
		}

		return $out;
	}

	/**
	 * Wpisuje problemy do logu i — gdy poproszono — wysyła e-mail.
	 *
	 * @param string   $naglowek
	 * @param string[] $bledy
	 * @param string[] $ostrzezenia
	 * @param bool     $powiadom
	 */
	protected static function zglos_problem( $naglowek, array $bledy, array $ostrzezenia, $powiadom ) {
		Jawnosc_Cen_Log::zapisz( $naglowek );
		foreach ( $bledy as $komunikat ) {
			Jawnosc_Cen_Log::zapisz( 'BŁĄD: ' . $komunikat );
		}
		foreach ( $ostrzezenia as $komunikat ) {
			Jawnosc_Cen_Log::zapisz( 'UWAGA: ' . $komunikat );
		}
		if ( ! $powiadom || ( ! $bledy && ! $ostrzezenia ) ) {
			return;
		}
		self::wyslij_mail( $naglowek, $bledy, $ostrzezenia );
	}

	/**
	 * Adres e-mail w postaci nadającej się do logu: pierwsza litera, reszta zakryta.
	 *
	 * @param string $adres
	 * @return string
	 */
	public static function zamaskuj_adres( $adres ) {
		$at = strpos( (string) $adres, '@' );
		if ( $at === false || $at < 1 ) {
			return '(adres ukryty)';
		}
		// Stała liczba gwiazdek, żeby nie zdradzać nawet długości części przed @.
		return substr( $adres, 0, 1 ) . '***' . substr( $adres, $at );
	}

	/**
	 * @param string   $naglowek
	 * @param string[] $bledy
	 * @param string[] $ostrzezenia
	 */
	public static function wyslij_mail( $naglowek, array $bledy, array $ostrzezenia ) {
		$adres = Jawnosc_Cen_Plugin::ustawienie( 'email_powiadomien', '' );
		if ( ! $adres ) {
			$adres = get_option( 'admin_email' );
		}
		if ( ! $adres || ! is_email( $adres ) ) {
			Jawnosc_Cen_Log::zapisz( 'Nie wysłano powiadomienia: brak poprawnego adresu e-mail.' );
			return;
		}

		$temat = sprintf(
			'[%s] %s — raportowanie cen do dane.gov.pl',
			wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			$bledy ? 'błędy w danych' : 'uwagi do danych'
		);

		$tresc = [ $naglowek, '' ];
		if ( $bledy ) {
			$tresc[] = 'BŁĘDY — te rekordy nie trafiły do pliku:';
			foreach ( $bledy as $komunikat ) {
				$tresc[] = ' - ' . $komunikat;
			}
			$tresc[] = '';
		}
		if ( $ostrzezenia ) {
			$tresc[] = 'UWAGI — rekordy trafiły do pliku, ale warto je sprawdzić:';
			foreach ( $ostrzezenia as $komunikat ) {
				$tresc[] = ' - ' . $komunikat;
			}
			$tresc[] = '';
		}
		$tresc[] = 'Panel: ' . Jawnosc_Cen_Admin_Page::url_strony();
		$tresc[] = 'Log: ' . trailingslashit( Jawnosc_Cen_Plugin::uploads_url() ) . Jawnosc_Cen_Log::nazwa_pliku();

		wp_mail( $adres, $temat, implode( "\n", $tresc ) );
		// Adresu nie zapisujemy w całości: log bywa czytelny spoza panelu, gdy serwer
		// nie honoruje reguł .htaccess.
		Jawnosc_Cen_Log::zapisz( sprintf( 'Wysłano powiadomienie na %s.', self::zamaskuj_adres( $adres ) ) );
	}
}
