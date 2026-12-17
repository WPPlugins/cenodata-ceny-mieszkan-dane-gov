<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Zgłoszenie źródła danych do portalu — lista warunków i gotowa treść maila.
 *
 * Portal nie włącza źródła sam: trzeba raz napisać do administratora i podać adres pliku
 * zasilającego, adres sumy MD5 oraz dane dostawcy. To jedyny krok w całym obowiązku, który
 * wykonuje człowiek, i jedyny, na którym klient zostaje bez podpowiedzi — dlatego panel
 * składa mu ten mail i mówi wprost, czego jeszcze brakuje.
 *
 * Zakres zgłoszenia wzięty z „Instrukcji zasilania XML dla deweloperów" (wersja 1.0.6)
 * i z formularza „Dane niezbędne do uruchomienia automatyzacji procesu udostępniania danych":
 * imię i nazwisko osoby zgłaszającej, nazwa dostawcy zgodna z profilem w portalu, adres pliku
 * XML oraz pliku MD5, adresy e-mail osób z uprawnieniami edytora i częstotliwość aktualizacji.
 *
 * ⚠ Cała klasa jest celowo bez WordPressa: wszystko wchodzi parametrem, nic nie czyta z bazy.
 * Dzięki temu da się sprawdzić testem każdy stan — także taki, którego na żywej instalacji
 * nie wywoła się na żądanie (brak pliku, przestarzały plik, brakujące reguły przepisywania).
 * Wartości z bazy zbiera {@see Jawnosc_Cen_Admin_Page::sekcja_zgloszenia()}.
 */
class Jawnosc_Cen_Zgloszenie {

	/** Adres administratora portalu — z „Instrukcji zasilania XML dla deweloperów". */
	const ADRES_PORTALU = 'kontakt@dane.gov.pl';

	/** Znacznik wstawiany w miejsce danych, których wtyczka nie zna. */
	const DO_UZUPELNIENIA = '[uzupełnij]';

	const OK     = 'ok';
	const UWAGA  = 'uwaga';
	const BLAD   = 'blad';
	/** Warunek po stronie klienta — wtyczka nie ma jak go sprawdzić, ale musi o nim przypomnieć. */
	const RECZNY = 'reczny';

	// -------------------- lista warunków --------------------

	/**
	 * Co musi być prawdą, zanim klient wyśle zgłoszenie.
	 *
	 * Kolejność nie jest dowolna: najpierw to, co blokuje powstanie pliku, potem to, co psuje
	 * jego treść, na końcu to, czego wtyczka nie widzi. Taka kolejność czyta się jak instrukcja.
	 *
	 * @param array $w {
	 *     @type string     $firma            Pole A1 z ustawień.
	 *     @type string     $nip              Pole A2 z ustawień.
	 *     @type bool       $plik_istnieje    Czy aktualny plik z cenami leży w katalogu.
	 *     @type int        $rekordow         Liczba rekordów z ostatniej generacji.
	 *     @type array      $braki            Wynik Jawnosc_Cen_Braki::stan().
	 *     @type array      $czujka           Wynik Jawnosc_Cen_Czujka::stan().
	 *     @type array      $diagnostyka      Wynik Jawnosc_Cen_Public_Endpoint::diagnostyka().
	 *     @type bool       $cron_zaplanowany Czy dzienne zadanie jest w kolejce WP-Cron.
	 *     @type bool       $zgloszone        Czy zbiór już jest w portalu (ustawiony adres zbioru).
	 * }
	 * @return array<int, array{stan: string, tytul: string, opis: string, rada: string}>
	 */
	public static function warunki( array $w ) {
		$firma    = trim( (string) ( $w['firma'] ?? '' ) );
		$nip      = trim( (string) ( $w['nip'] ?? '' ) );
		$istnieje = ! empty( $w['plik_istnieje'] );
		$rekordow = (int) ( $w['rekordow'] ?? 0 );
		$braki    = (array) ( $w['braki'] ?? [] );
		$czujka   = (array) ( $w['czujka'] ?? [] );
		$diag     = (array) ( $w['diagnostyka'] ?? [] );

		$lista = [];

		// 1. Dane spółki. Bez nich nie ma ani pliku, ani nazwy dostawcy w zgłoszeniu.
		if ( $firma !== '' && $nip !== '' ) {
			$lista[] = self::pozycja( self::OK, 'Dane spółki', $firma . ', NIP ' . $nip );
		} else {
			$brakuje = [];
			if ( $firma === '' ) { $brakuje[] = 'firma (pole A1)'; }
			if ( $nip === '' )   { $brakuje[] = 'NIP (pole A2)'; }
			$lista[] = self::pozycja(
				self::BLAD,
				'Dane spółki',
				'brakuje: ' . implode( ', ', $brakuje ),
				'Uzupełnij na zakładce Ustawienia. Nazwa dostawcy w zgłoszeniu musi zgadzać się '
					. 'z profilem dostawcy w portalu.'
			);
		}

		// 2. Czy plik w ogóle jest. Zgłoszenie adresu, pod którym nic nie leży, kosztuje
		//    tydzień korespondencji — administrator portalu zobaczy puste źródło.
		if ( ! $istnieje ) {
			$lista[] = self::pozycja(
				self::BLAD,
				'Plik z cenami',
				'jeszcze nie powstał',
				'Kliknij „Wygeneruj teraz" wyżej na tej stronie.'
			);
		} elseif ( $rekordow < 1 ) {
			$lista[] = self::pozycja(
				self::BLAD,
				'Plik z cenami',
				'plik jest, ale nie ma w nim ani jednego rekordu',
				'Dodaj inwestycję i co najmniej jeden lokal z ceną, potem wygeneruj plik ponownie.'
			);
		} else {
			$lista[] = self::pozycja(
				self::OK,
				'Plik z cenami',
				sprintf( '%d rekord(ów)', $rekordow )
			);
		}

		// 3. Kompletność. Lokal, który wypadł z zestawienia, nie ma w pliku ani jednego wiersza —
		//    to brak danych, nie usterka kosmetyczna, więc blokuje zgłoszenie.
		if ( $istnieje ) {
			if ( ! empty( $braki['niekompletny'] ) ) {
				$etykiety = (array) ( $braki['etykiety'] ?? [] );
				$rada     = $etykiety
					? 'Popraw: ' . implode( '; ', $etykiety )
						. ( ! empty( $braki['wiecej'] ) ? sprintf( ' i dalsze (%d)', (int) $braki['wiecej'] ) : '' )
					: 'Kliknij „Sprawdź dane bez zapisu" — zobaczysz, co walidator odrzuca.';
				$lista[] = self::pozycja(
					empty( $braki['wypadlo'] ) ? self::UWAGA : self::BLAD,
					'Kompletność pliku',
					(string) ( $braki['opis'] ?? 'plik jest niekompletny' ),
					$rada
				);
			} else {
				$lista[] = self::pozycja( self::OK, 'Kompletność pliku', 'nic nie wypadło z zestawienia' );
			}
		}

		// 4. Świeżość. Portal pobiera plik raz na dobę i bierze to, co zastanie.
		if ( $istnieje ) {
			if ( ! empty( $czujka['nieodswiezony'] ) ) {
				$lista[] = self::pozycja(
					self::BLAD,
					'Świeżość pliku',
					(string) ( $czujka['powod'] ?? 'plik nie jest odświeżany' ),
					'Zanim zgłosisz adres, ustal, dlaczego plik nie powstaje codziennie — portal '
						. 'pobierze to, co zastanie.'
				);
			} else {
				$opis = isset( $czujka['wiek_godzin'] ) && $czujka['wiek_godzin'] !== null
					? sprintf( 'odświeżony %d godz. temu', (int) $czujka['wiek_godzin'] )
					: 'odświeżany na bieżąco';
				$lista[] = self::pozycja( self::OK, 'Świeżość pliku', $opis );
			}
		}

		// 5. Codzienne odpalanie. WP-Cron zależy od ruchu, więc „zaplanowane" to nie to samo
		//    co „odpali się" — ale brak wpisu w kolejce jest już usterką.
		if ( empty( $w['cron_zaplanowany'] ) ) {
			$lista[] = self::pozycja(
				self::BLAD,
				'Dzienna generacja',
				'zadanie nie jest zaplanowane',
				'Wyłącz i włącz wtyczkę — zadanie zostanie wpisane na nowo.'
			);
		} else {
			$lista[] = self::pozycja(
				self::OK,
				'Dzienna generacja',
				'zadanie zaplanowane',
				'Dla pewności dodaj w panelu hostingu zadanie cron wywołujące wp-cron.php — '
					. 'WP-Cron sam odpala się tylko przy ruchu na stronie.'
			);
		}

		// 6. Adresy. Panel zgłasza ten wariant, który na tej witrynie odpowiada bez przekierowania.
		$lista[] = self::warunek_adresow( $diag );

		// 7. Czego wtyczka nie zobaczy.
		$lista[] = self::pozycja(
			self::RECZNY,
			'Profil dostawcy w portalu',
			'tego wtyczka nie sprawdzi',
			'Przed zgłoszeniem musisz mieć utworzony profil dostawcy na dane.gov.pl i uprawnienia '
				. 'edytora dla osób, których adresy podasz w mailu.'
		);

		if ( ! empty( $w['zgloszone'] ) ) {
			array_unshift( $lista, self::pozycja(
				self::OK,
				'Zbiór w portalu',
				'adres zbioru jest już wpisany w ustawieniach',
				'Zgłoszenie wysyła się raz. Ten mail przyda się jeszcze tylko wtedy, gdy adres '
					. 'pliku się zmieni albo portal poprosi o drugie źródło danych.'
			) );
		}

		return $lista;
	}

	/**
	 * @param array $diag
	 * @return array{stan: string, tytul: string, opis: string, rada: string}
	 */
	protected static function warunek_adresow( array $diag ) {
		$stan     = (string) ( $diag['stan'] ?? '' );
		$wariant  = (string) ( $diag['zalecany_wariant'] ?? '' );
		$nazwa    = $wariant === 'rest' ? 'adresy REST' : 'adresy przyjazne';

		if ( $stan === 'ok' ) {
			return self::pozycja( self::OK, 'Adresy dla portalu', $nazwa . ' działają bez przekierowania' );
		}

		if ( $stan === 'proste_adresy' ) {
			return self::pozycja(
				self::UWAGA,
				'Adresy dla portalu',
				'bezpośrednie odnośniki ustawione na „proste"',
				'Nie trzeba tego naprawiać: zgłaszasz wtedy adresy REST, które działają zawsze, '
					. 'bo nie zależą od reguł przepisywania. Mail niżej ma już wpisany właściwy wariant.'
			);
		}

		return self::pozycja(
			self::UWAGA,
			'Adresy dla portalu',
			sprintf( 'brakuje %d reguł przepisywania', (int) ( $diag['regul_brakuje'] ?? 0 ) ),
			'Odśwież tę stronę — wtyczka dopisuje reguły sama. Jeżeli to nie pomoże, zapisz '
				. 'ponownie Ustawienia → Bezpośrednie odnośniki. Do zgłoszenia i tak idą adresy, '
				. 'które na tej witrynie odpowiadają poprawnie.'
		);
	}

	/**
	 * Czy można wysyłać. Uwagi nie blokują — opisują stan, w którym zgłoszenie ma sens.
	 *
	 * @param array $warunki
	 * @return bool
	 */
	public static function gotowe( array $warunki ) {
		foreach ( $warunki as $p ) {
			if ( ( $p['stan'] ?? '' ) === self::BLAD ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Warunki, które blokują wysyłkę — do jednego zdania nad przyciskiem.
	 *
	 * @param array $warunki
	 * @return string[]
	 */
	public static function blokady( array $warunki ) {
		$out = [];
		foreach ( $warunki as $p ) {
			if ( ( $p['stan'] ?? '' ) === self::BLAD ) {
				$out[] = (string) $p['tytul'];
			}
		}
		return $out;
	}

	// -------------------- treść maila --------------------

	/**
	 * Gotowy mail do administratora portalu.
	 *
	 * Pola są dokładnie te, o które prosi formularz ministerstwa, w tej samej kolejności —
	 * żeby po drugiej stronie nikt nie musiał niczego dopytywać. Czego wtyczka nie wie,
	 * zostaje widocznym znacznikiem do uzupełnienia, a nie cichym pustym miejscem.
	 *
	 * @param array $d {
	 *     @type string $dostawca   Nazwa dostawcy zgodna z profilem w portalu.
	 *     @type string $osoba      Imię i nazwisko osoby zgłaszającej.
	 *     @type string $edytorzy   Adresy e-mail osób z uprawnieniami edytora.
	 *     @type string $url_zbioru Adres pliku zasilającego XML.
	 *     @type string $url_md5    Adres sumy MD5.
	 * }
	 * @return array{temat: string, tresc: string}
	 */
	public static function mail( array $d ) {
		$dostawca = self::albo( $d['dostawca'] ?? '', 'nazwa dostawcy zgodna z profilem w portalu' );
		$osoba    = self::albo( $d['osoba'] ?? '', 'imię i nazwisko' );
		$edytorzy = self::albo( $d['edytorzy'] ?? '', 'adresy e-mail osób z uprawnieniami edytora' );
		$zbior    = self::albo( $d['url_zbioru'] ?? '', 'adres pliku XML' );
		$md5      = self::albo( $d['url_md5'] ?? '', 'adres pliku MD5' );

		$temat = 'Zgłoszenie źródła danych do automatycznego dodawania danych (import XML) — ' . $dostawca;

		$tresc = "Dzień dobry,\n\n"
			. "zgłaszam źródło danych do automatycznego dodawania danych (import XML). Są to ceny\n"
			. "ofertowe lokali mieszkalnych i domów jednorodzinnych, publikowane na podstawie art. 19b\n"
			. "ustawy z 20 maja 2021 r. o ochronie praw nabywcy lokalu mieszkalnego lub domu\n"
			. "jednorodzinnego oraz o Deweloperskim Funduszu Gwarancyjnym.\n\n"
			. 'Nazwa dostawcy (zgodna z profilem w portalu): ' . $dostawca . "\n"
			. 'Osoba zgłaszająca: ' . $osoba . "\n"
			. 'Adres pliku XML: ' . $zbior . "\n"
			. 'Adres pliku MD5: ' . $md5 . "\n"
			. 'Adresy e-mail osób z uprawnieniami edytora: ' . $edytorzy . "\n"
			. "Częstotliwość aktualizacji: codziennie\n\n"
			. "Oba adresy są już dostępne, a plik odświeża się raz na dobę.\n\n"
			. "Z poważaniem,\n"
			. $osoba;

		return [ 'temat' => $temat, 'tresc' => $tresc ];
	}

	/**
	 * Czy w treści zostało coś do wpisania ręcznie.
	 *
	 * @param string $tresc
	 * @return bool
	 */
	public static function wymaga_uzupelnienia( $tresc ) {
		return strpos( (string) $tresc, self::DO_UZUPELNIENIA ) !== false;
	}

	// -------------------- drobne --------------------

	/**
	 * @param mixed  $wartosc
	 * @param string $czego
	 * @return string
	 */
	protected static function albo( $wartosc, $czego ) {
		$wartosc = trim( (string) $wartosc );
		return $wartosc !== '' ? $wartosc : self::DO_UZUPELNIENIA . ' ' . $czego;
	}

	/**
	 * @return array{stan: string, tytul: string, opis: string, rada: string}
	 */
	protected static function pozycja( $stan, $tytul, $opis, $rada = '' ) {
		return [ 'stan' => $stan, 'tytul' => $tytul, 'opis' => $opis, 'rada' => $rada ];
	}
}
