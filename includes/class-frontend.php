<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Tabela cen na stronie — shortcode `[jawnosc_cen_lokale]`.
 *
 * ⚠ To nie jest wymóg rozporządzenia, ale jest wymóg ustawy. Rozporządzenie dotyczy pliku
 * przekazywanego do portalu dane.gov.pl i o stronie nie mówi nic. Natomiast art. 19a ustawy
 * deweloperskiej (w brzmieniu z Dz.U. 2025 poz. 758) każe podawać ceny na własnej stronie
 * internetowej, a jego ust. 2 — przy każdej zmianie uaktualniać je „z podaniem daty tej zmiany,
 * z zachowaniem dotychczas podanych informacji". Stąd atrybut `historia`: pokazuje nie tylko
 * cenę dzisiejszą, ale i to, co było podane wcześniej. Ust. 5 kwalifikuje niewykonanie tego
 * obowiązku jako praktykę naruszającą zbiorowe interesy konsumentów.
 *
 * Ta warstwa jest więc po to, żeby obowiązek ze strony i plik dla portalu brały się z tego
 * samego źródła — żeby nie trzymać cen w dwóch miejscach i nie zależeć od osobnej wtyczki.
 *
 * Dane bierze z Jawnosc_Cen_Zrodlo_Danych, dokładnie te same, z których budowany jest plik.
 * Działa w motywach blokowych i klasycznych: w motywie blokowym wstawia się go blokiem
 * „Shortcode" albo wpisuje w treści strony.
 *
 * Domyślnie wyłączone — włącza się przełącznikiem na ekranie „Dane spółki".
 * Instalacja wtyczki nie zmienia więc wyglądu żadnej strony bez wiedzy właściciela.
 *
 * Funkcja renderująca jest czysta: dostaje tablice i zwraca HTML, bez sięgania do bazy.
 * Dzięki temu da się ją przetestować bez WordPressa.
 */
class Jawnosc_Cen_Frontend {

	const SHORTCODE = 'jawnosc_cen_lokale';

	/** Kolumny, które wolno wypisać, w kolejności wyświetlania. */
	const KOLUMNY = [
		'identyfikator' => 'Lokal',
		'rodzaj'        => 'Rodzaj',
		'kondygnacja'   => 'Kondygnacja',
		'pokoje'        => 'Pokoje',
		'powierzchnia'  => 'Powierzchnia',
		'cena_m2'       => 'Cena za m²',
		'cena'          => 'Cena',
		'status'        => 'Status',
	];

	/**
	 * Kolumny pokazywane, gdy shortcode nie dostanie listy.
	 *
	 * Kondygnacja i liczba pokoi są poza domyślnym zestawem świadomie: to dane sprzedażowe,
	 * których rozporządzenie nie zna, i nie każdy deweloper je wypełnia. Pusta kolumna
	 * z samymi kreskami wygląda jak usterka, więc włącza się je atrybutem `kolumny`.
	 */
	const DOMYSLNE_KOLUMNY = [ 'identyfikator', 'rodzaj', 'powierzchnia', 'cena_m2', 'cena', 'status' ];

	public static function init() {
		add_shortcode( self::SHORTCODE, [ __CLASS__, 'shortcode' ] );
	}

	/**
	 * @param array $atrybuty
	 * @return string
	 */
	public static function shortcode( $atrybuty ) {
		if ( ! Jawnosc_Cen_Plugin::ustawienie( 'tabela_na_stronie', false ) ) {
			return current_user_can( Jawnosc_Cen_Uprawnienia::ZDOLNOSC )
				? '<p><em>Tabela cen jest wyłączona. Włącz ją w panelu: Jawność cen → Dane spółki → '
					. 'Widok na stronie. Ten komunikat widzą tylko administratorzy.</em></p>'
				: '';
		}

		$a = shortcode_atts( [
			'inwestycja'   => '',
			'kolumny'      => '',
			'status'       => '',
			'pomieszczenia'=> '0',
			'historia'     => '0',
			'cena_od'      => '0',
			'prospekt'     => '0',
			'karta'        => '0',
			'kontakt'      => '0',
			'legenda'      => '0',
			'pasek'        => '0',
			'dokumenty'    => '0',
			'naglowki'     => '1',
		], $atrybuty, self::SHORTCODE );

		$dane = Jawnosc_Cen_Zrodlo_Danych::zbierz();

		$opcje = [
			'inwestycja'    => trim( (string) $a['inwestycja'] ),
			'kolumny'       => self::kolumny_z_atrybutu( $a['kolumny'] ),
			'status'        => array_filter( array_map( 'trim', explode( ',', (string) $a['status'] ) ) ),
			'pomieszczenia' => self::prawda( $a['pomieszczenia'] ),
			'historia'      => self::prawda( $a['historia'] ),
			'cena_od'       => self::prawda( $a['cena_od'] ),
			'prospekt'      => self::prawda( $a['prospekt'] ),
			'karta'         => self::prawda( $a['karta'] ),
			'kontakt'       => self::prawda( $a['kontakt'] ),
			'legenda'       => self::prawda( $a['legenda'] ),
			'pasek'         => self::prawda( $a['pasek'] ),
			'dokumenty'     => self::prawda( $a['dokumenty'] ),
			'naglowki'      => self::prawda( $a['naglowki'] ),
			// Data bierze się z czasu modyfikacji pliku, a nie z ręcznego wpisu — bo wpisu
			// nikt nie zaktualizuje, a plik powstaje codziennie sam. To jedyna liczba
			// na stronie, która dowodzi, że dane są dzisiejsze.
			'aktualne'      => self::czas_pliku(),
			'plik_url'      => Jawnosc_Cen_Public_Endpoint::url_pliku(),
			'zbior_url'     => (string) Jawnosc_Cen_Plugin::ustawienie( 'zbior_url', '' ),
			// Sposób kontaktu jest jeden dla całej spółki — to pole C10 załącznika, czyli dana,
			// którą deweloper i tak musi podać. Nie zakładamy drugiego miejsca na telefon.
			'kontakt_tekst' => (string) ( $dane['firma']['sprzedaz_sposob_kontaktu'] ?? '' ),
		];

		self::styl();

		return self::html( $dane['inwestycje'], $opcje );
	}

	/**
	 * Czysta funkcja renderująca: tablice → HTML.
	 *
	 * @param array[] $inwestycje jak w Jawnosc_Cen_Zrodlo_Danych::inwestycje()
	 * @param array   $opcje
	 * @return string
	 */
	public static function html( array $inwestycje, array $opcje = [] ) {
		$opcje = array_merge( [
			'inwestycja'    => '',
			'kolumny'       => self::DOMYSLNE_KOLUMNY,
			'status'        => [],
			'pomieszczenia' => false,
			'historia'      => false,
			'cena_od'       => false,
			'prospekt'      => false,
			'karta'         => false,
			'kontakt'       => false,
			'legenda'       => false,
			'pasek'         => false,
			'dokumenty'     => false,
			'naglowki'      => true,
			'kontakt_tekst' => '',
			'aktualne'      => '',
			'plik_url'      => '',
			'zbior_url'     => '',
		], $opcje );

		$wybrane = self::wybierz_inwestycje( $inwestycje, $opcje['inwestycja'] );
		if ( empty( $wybrane ) ) {
			return '<p class="jawnosc-cen-pusto">Brak lokali do pokazania.</p>';
		}

		$out = '<div class="jawnosc-cen">';
		if ( $opcje['pasek'] ) {
			$out .= self::pasek( $wybrane, $opcje );
		} elseif ( $opcje['legenda'] ) {
			// Pasek ma legendę w środku, więc osobnej już nie dokładamy.
			$out .= self::legenda( $wybrane );
		}
		$cos_bylo = false;

		foreach ( $wybrane as $inwestycja ) {
			$lokale = self::filtruj_lokale( $inwestycja['lokale'] ?? [], $opcje['status'] );
			if ( empty( $lokale ) ) {
				continue;
			}
			$cos_bylo = true;

			if ( $opcje['naglowki'] && ! empty( $inwestycja['nazwa'] ) ) {
				$out .= '<h3 class="jawnosc-cen__nazwa">' . esc_html( $inwestycja['nazwa'] ) . '</h3>';
			}
			$out .= self::tabela( $lokale, $opcje, $inwestycja );
		}

		if ( $opcje['dokumenty'] ) {
			$out .= self::dokumenty( $wybrane, $opcje );
		}

		$out .= '</div>';

		if ( ! $cos_bylo ) {
			return '<p class="jawnosc-cen-pusto">Brak lokali do pokazania.</p>';
		}
		return $out;
	}

	/**
	 * Pasek nad tabelą: po co to tu jest, od kiedy dane są aktualne i legenda statusów.
	 *
	 * Zdanie wyjaśniające jest ważniejsze, niż wygląda. Kupujący, który trafia na tabelę cen
	 * bez kontekstu, nie wie, czy patrzy na cennik promocyjny, czy na dokument. Jedno zdanie
	 * o tym, że to publikacja wymagana ustawą i że historia zmian jest pod każdym lokalem,
	 * ustawia całą resztę.
	 *
	 * @param array[] $inwestycje
	 * @param array   $opcje
	 * @return string
	 */
	protected static function pasek( array $inwestycje, array $opcje ) {
		$out = '<aside class="jawnosc-cen__pasek">'
			. '<p class="jawnosc-cen__pasek-tytul">Publikacja cen zgodnie z ustawą deweloperską</p>'
			. '<p class="jawnosc-cen__pasek-tresc">Publikujemy ceny lokali';

		// Prospekt wchodzi w zdanie. Przy jednej inwestycji wystarczy jedno słowo-odnośnik;
		// przy kilku każdy prospekt podpisujemy nazwą inwestycji, bo inaczej nie wiadomo,
		// którego dotyczy — a wybranie pierwszego z brzegu wprowadzałoby w błąd.
		if ( $opcje['prospekt'] ) {
			$linki = [];
			foreach ( $inwestycje as $inwestycja ) {
				$url = esc_url( trim( (string) ( $inwestycja['prospekt'] ?? '' ) ) );
				if ( $url === '' ) {
					continue;
				}
				$nazwa = trim( (string) ( $inwestycja['nazwa'] ?? '' ) );
				$linki[ $nazwa ] = '<a href="' . $url . '" target="_blank" rel="noopener">'
					. ( count( $inwestycje ) > 1 && $nazwa !== ''
						? esc_html( $nazwa )
						: 'prospekt informacyjny' )
					. '</a>';
			}

			if ( count( $linki ) === 1 && count( $inwestycje ) === 1 ) {
				$out .= ' oraz ' . reset( $linki );
			} elseif ( count( $linki ) === 1 ) {
				// Jeden prospekt, ale kilka inwestycji — trzeba powiedzieć, której dotyczy.
				$out .= ' oraz prospekt informacyjny: ' . reset( $linki );
			} elseif ( $linki ) {
				$out .= ' oraz prospekty informacyjne: ' . implode( ', ', $linki );
			}
		}

		// ⚠ Zdanie musi rozróżniać dwie rzeczy, które art. 19a ust. 2 nakłada naraz:
		// cena w tabeli jest ZAWSZE bieżąca, a poprzednia ma tylko nie zniknąć. Wcześniejsze
		// brzmienie („poprzednie wartości zostają widoczne") dawało się przeczytać tak,
		// jakby w tabeli miała stać cena sprzed zmiany.
		$out .= '. W tabeli są ceny aktualne; przy każdej zmianie poprzednia cena nie znika — '
			. '<strong>zostaje w historii pod lokalem, razem z datą zmiany</strong>. '
			. 'Podstawa: art. 19a ustawy deweloperskiej.';

		$aktualne = trim( (string) $opcje['aktualne'] );
		if ( $aktualne !== '' ) {
			$out .= ' Dane aktualne: ' . esc_html( $aktualne ) . '.';
		}

		$out .= '</p>';

		$legenda = self::legenda( $inwestycje );
		if ( $legenda !== '' ) {
			// Świadomie <div>, nie <p>: legenda sama jest akapitem, a akapit w akapicie
			// przeglądarka po cichu rozcina i układ się rozjeżdża.
			$out .= '<div class="jawnosc-cen__pasek-statusy"><span>Statusy:</span>' . $legenda . '</div>';
		}

		return $out . '</aside>';
	}

	/**
	 * Pasek pod tabelą: dokumenty, którymi da się zweryfikować, że obowiązek jest wykonany.
	 *
	 * Prospekt wchodzi tu tylko wtedy, gdy pokazujemy dokładnie jedną inwestycję — przy kilku
	 * nie wiadomo, który miałby to być, a wybranie pierwszego z brzegu wprowadzałoby w błąd.
	 * Przy kilku inwestycjach prospekty zostają tam, gdzie ich miejsce: nad własnymi tabelami.
	 *
	 * @param array[] $inwestycje
	 * @param array   $opcje
	 * @return string
	 */
	protected static function dokumenty( array $inwestycje, array $opcje ) {
		$pozycje = [];

		if ( count( $inwestycje ) === 1 ) {
			$prospekt = esc_url( trim( (string) ( $inwestycje[0]['prospekt'] ?? '' ) ) );
			if ( $prospekt !== '' ) {
				$pozycje[] = '<a class="jawnosc-cen__dokument jawnosc-cen__dokument--glowny" href="'
					. $prospekt . '" target="_blank" rel="noopener">Prospekt informacyjny (PDF)</a>';
			}
		}

		$plik = esc_url( trim( (string) $opcje['plik_url'] ) );
		if ( $plik !== '' ) {
			$pozycje[] = '<a class="jawnosc-cen__dokument" href="' . $plik
				. '" target="_blank" rel="noopener">Ceny ofertowe — plik do pobrania</a>';
		}

		$zbior = esc_url( trim( (string) $opcje['zbior_url'] ) );
		if ( $zbior !== '' ) {
			$pozycje[] = '<a class="jawnosc-cen__dokument" href="' . $zbior
				. '" target="_blank" rel="noopener">Zbiór na dane.gov.pl</a>';
		}

		$aktualne = trim( (string) $opcje['aktualne'] );
		if ( $aktualne !== '' ) {
			$pozycje[] = '<span class="jawnosc-cen__dokument-data">Dane aktualne: '
				. esc_html( $aktualne ) . '</span>';
		}

		if ( empty( $pozycje ) ) {
			return '';
		}

		return '<aside class="jawnosc-cen__dokumenty">' . implode( '', $pozycje ) . '</aside>';
	}

	/**
	 * Data i godzina ostatniego odświeżenia pliku z cenami.
	 *
	 * @return string pusty napis, gdy pliku jeszcze nie ma
	 */
	protected static function czas_pliku() {
		$sciezka = Jawnosc_Cen_Generator::sciezka_aktualnego();
		if ( ! file_exists( $sciezka ) ) {
			return '';
		}
		$m = filemtime( $sciezka );
		return $m ? date_i18n( 'd.m.Y H:i', (int) $m ) : '';
	}

	/**
	 * @param array[] $lokale
	 * @param array   $opcje
	 * @return string
	 */
	protected static function tabela( array $lokale, array $opcje, array $inwestycja = [] ) {
		$kolumny = $opcje['kolumny'];

		$pokaz_kontakt = $opcje['kontakt'] && trim( (string) $opcje['kontakt_tekst'] ) !== '';
		$prospekt_url  = $opcje['prospekt'] ? trim( (string) ( $inwestycja['prospekt'] ?? '' ) ) : '';
		// Jedna kolumna na dokumenty lokalu: karta i prospekt stoją obok siebie, bo kupujący
		// szuka „plików o tym mieszkaniu", a nie osobno jednego i drugiego.
		$pokaz_zalaczniki = $opcje['karta'] || $prospekt_url !== '';

		// `data-kolumna` jest i w nagłówku, i w komórce: układ telefonowy bierze z niego
		// etykietę, a styl po tym samym atrybucie wyrównuje liczby do prawej — raz, dla obu.
		$out  = '<div class="jawnosc-cen__przewijanie"><table class="jawnosc-cen__tabela"><thead><tr>';
		foreach ( $kolumny as $klucz ) {
			$etykieta = self::KOLUMNY[ $klucz ] ?? $klucz;
			$out .= '<th scope="col" data-kolumna="' . esc_attr( $etykieta ) . '">'
				. esc_html( $etykieta ) . '</th>';
		}
		foreach ( [
			'Dodatkowo'          => $opcje['pomieszczenia'],
			'Cena obowiązuje od' => $opcje['cena_od'],
			'Kontakt'            => $pokaz_kontakt,
			'Załączniki'         => $pokaz_zalaczniki,
			'Historia'           => $opcje['historia'],
		] as $etykieta => $pokazac ) {
			if ( $pokazac ) {
				$out .= '<th scope="col" data-kolumna="' . esc_attr( $etykieta ) . '">'
					. esc_html( $etykieta ) . '</th>';
			}
		}
		$out .= '</tr></thead><tbody>';

		// Liczba kolumn jest potrzebna wierszowi z historią, który rozciąga się na całą
		// szerokość tabeli. Liczymy ją z tych samych warunków co nagłówek — gdyby kiedyś
		// rozjechała się z nagłówkiem, tabela rozpadłaby się wizualnie.
		$szerokosc = count( $kolumny )
			+ ( $opcje['pomieszczenia'] ? 1 : 0 )
			+ ( $opcje['cena_od'] ? 1 : 0 )
			+ ( $pokaz_kontakt ? 1 : 0 )
			+ ( $pokaz_zalaczniki ? 1 : 0 )
			+ ( $opcje['historia'] ? 1 : 0 );

		$numer = 0;
		foreach ( $lokale as $lokal ) {
			$numer++;
			$out .= '<tr class="jawnosc-cen__wiersz">';
			foreach ( $kolumny as $klucz ) {
				$out .= '<td data-kolumna="' . esc_attr( self::KOLUMNY[ $klucz ] ?? $klucz ) . '">'
					. self::komorka( $lokal, $klucz ) . '</td>';
			}
			if ( $opcje['pomieszczenia'] ) {
				$out .= '<td data-kolumna="Dodatkowo">' . self::dodatki( $lokal ) . '</td>';
			}
			if ( $opcje['cena_od'] ) {
				$out .= '<td data-kolumna="Cena obowiązuje od">'
					. esc_html( (string) ( $lokal['dane']['lokal_cena_od'] ?? '' ) ) . '</td>';
			}
			if ( $pokaz_kontakt ) {
				$out .= '<td data-kolumna="Kontakt">'
					. self::kontakt( $lokal, (string) $opcje['kontakt_tekst'] ) . '</td>';
			}
			if ( $pokaz_zalaczniki ) {
				$out .= '<td data-kolumna="Załączniki">'
					. self::zalaczniki( $lokal, $opcje, $prospekt_url ) . '</td>';
			}
			if ( $opcje['historia'] ) {
				$out .= '<td data-kolumna="Historia">' . self::przelacznik_historii( $lokal, $numer ) . '</td>';
			}
			$out .= '</tr>';

			if ( $opcje['historia'] ) {
				$out .= self::wiersz_historii( $lokal, $szerokosc );
			}
		}

		$out .= '</tbody></table></div>';
		return $out;
	}

	/**
	 * Komórka „Załączniki": karta lokalu i prospekt inwestycji obok siebie.
	 *
	 * @param array  $lokal
	 * @param array  $opcje
	 * @param string $prospekt_url pusty, gdy inwestycja nie ma prospektu albo jest wyłączony
	 * @return string już zabezpieczony HTML
	 */
	protected static function zalaczniki( array $lokal, array $opcje, $prospekt_url ) {
		$linki = [];

		if ( $opcje['karta'] ) {
			$karta = self::karta( $lokal );
			if ( $karta !== '—' ) {
				$linki[] = $karta;
			}
		}

		if ( $prospekt_url !== '' ) {
			$bezpieczny = esc_url( $prospekt_url );
			if ( $bezpieczny !== '' ) {
				$linki[] = '<a href="' . $bezpieczny . '" target="_blank" rel="noopener">Prospekt</a>';
			}
		}

		return $linki ? implode( ' · ', $linki ) : '—';
	}

	/**
	 * Przełącznik historii w kolumnie „Historia".
	 *
	 * ⚠ Bez JavaScriptu, na ukrytym polu wyboru: `<label>` jest klikalnym przyciskiem,
	 * a wiersz z historią pokazuje się regułą `tr:has(input:checked) + tr`. Gdy przeglądarka
	 * nie zna `:has()`, reguła chowająca w ogóle nie wchodzi w życie i historia jest po prostu
	 * widoczna od razu — gorzej wygląda, ale nic nie znika.
	 *
	 * @param array $lokal
	 * @param int   $numer kolejny numer wiersza, do zrobienia unikalnego identyfikatora
	 * @return string
	 */
	protected static function przelacznik_historii( array $lokal, $numer ) {
		$wpisy = (array) ( $lokal['historia'] ?? [] );
		if ( empty( $wpisy ) ) {
			return '<span class="jawnosc-cen__bez-zmian">brak zmian</span>';
		}

		$id = 'jc-h-' . (int) ( $lokal['post_id'] ?? 0 ) . '-' . (int) $numer;

		// Widoczny napis to samo „Pokaż (5)", bo w kolumnie „Historia" nic więcej nie trzeba.
		// Czytnik ekranu nie widzi jednak nagłówka kolumny przy polu wyboru, więc dostaje
		// pełne zdanie wraz z identyfikatorem lokalu.
		$lokal_opis = trim( (string) ( $lokal['dane']['lokal_identyfikator'] ?? ( $lokal['tytul'] ?? '' ) ) );
		$opis = sprintf(
			'Pokaż historię zmian ceny%s (%d)',
			$lokal_opis === '' ? '' : ' lokalu ' . $lokal_opis,
			count( $wpisy )
		);

		return '<label class="jawnosc-cen__przelacznik" for="' . esc_attr( $id ) . '">'
			. '<input type="checkbox" id="' . esc_attr( $id ) . '" class="jawnosc-cen__przelacznik-pole"'
			. ' aria-label="' . esc_attr( $opis ) . '">'
			. '<span class="jawnosc-cen__przelacznik-pokaz">Pokaż (' . count( $wpisy ) . ')</span>'
			. '<span class="jawnosc-cen__przelacznik-ukryj">Ukryj (' . count( $wpisy ) . ')</span>'
			. '</label>';
	}

	/**
	 * „Zapytaj o lokal" — odnośnik zbudowany ze sposobu kontaktu z pola C10.
	 *
	 * C10 to wolny tekst, bo załącznik nie narzuca formy („tel. 221234567, biuro@example.com").
	 * Wyłuskujemy z niego adres e-mail i robimy `mailto:` z tematem zawierającym identyfikator
	 * lokalu — żeby wiadomość od razu mówiła, czego dotyczy. Gdy adresu w tekście nie ma,
	 * pokazujemy sam tekst kontaktu; nie zgadujemy numeru telefonu ani nie budujemy `tel:`,
	 * bo to pole bywa zdaniem, a nie numerem.
	 *
	 * @param array  $lokal
	 * @param string $kontakt_tekst
	 * @return string już zabezpieczony HTML
	 */
	protected static function kontakt( array $lokal, $kontakt_tekst ) {
		$kontakt_tekst = trim( $kontakt_tekst );
		if ( $kontakt_tekst === '' ) {
			return '—';
		}

		if ( ! preg_match( '/[\w.+-]+@[\w-]+\.[\w.-]+/', $kontakt_tekst, $m ) ) {
			return esc_html( $kontakt_tekst );
		}

		$ident = trim( (string) ( $lokal['dane']['lokal_identyfikator'] ?? ( $lokal['tytul'] ?? '' ) ) );
		$temat = $ident === '' ? 'Pytanie o lokal' : 'Pytanie o lokal ' . $ident;

		$adres = 'mailto:' . $m[0] . '?subject=' . rawurlencode( $temat );

		return '<a class="jawnosc-cen__kontakt" href="' . esc_url( $adres, [ 'mailto' ] ) . '">'
			. 'Zapytaj o lokal</a>';
	}

	/**
	 * Odnośnik do karty lokalu (PDF).
	 *
	 * @param array $lokal
	 * @return string już zabezpieczony HTML
	 */
	protected static function karta( array $lokal ) {
		$url = trim( (string) ( $lokal['karta'] ?? '' ) );
		if ( $url === '' ) {
			return '—';
		}
		$bezpieczny = esc_url( $url );
		if ( $bezpieczny === '' ) {
			return '—';
		}
		return '<a href="' . $bezpieczny . '" target="_blank" rel="noopener">Karta (PDF)</a>';
	}

	/**
	 * Legenda statusów nad tabelami.
	 *
	 * Rysowana z wartości, które naprawdę wystąpiły — pokazywanie statusu, którego nie ma
	 * ani przy jednym lokalu, tylko myli.
	 *
	 * @param array[] $inwestycje już zawężone do pokazywanych
	 * @return string
	 */
	protected static function legenda( array $inwestycje ) {
		$statusy = [];
		foreach ( $inwestycje as $inwestycja ) {
			foreach ( (array) ( $inwestycja['lokale'] ?? [] ) as $lokal ) {
				$s = trim( (string) ( $lokal['status'] ?? '' ) );
				if ( $s !== '' && ! in_array( $s, $statusy, true ) ) {
					$statusy[] = $s;
				}
			}
		}
		if ( empty( $statusy ) ) {
			return '';
		}

		$out = '<p class="jawnosc-cen__legenda">';
		foreach ( $statusy as $s ) {
			$out .= '<span class="' . esc_attr( self::klasy_statusu( $s ) ) . '">'
				. esc_html( $s ) . '</span> ';
		}
		return rtrim( $out ) . '</p>';
	}

	/**
	 * Wiersz z historią zmian ceny, rozciągnięty na całą szerokość tabeli.
	 *
	 * Art. 19a ust. 2 ustawy deweloperskiej każe przy zmianie ceny uaktualnić informację
	 * „z podaniem daty tej zmiany, z zachowaniem dotychczas podanych informacji" — czyli
	 * poprzednie ceny mają zostać widoczne, a nie zniknąć pod nową. Dlatego to nie jest
	 * dodatkowa kolumna, tylko osobny wiersz: w jednej komórce nie zmieści się tabela
	 * z cenami przed i po.
	 *
	 * Zwijane natywnym `<details>`, bez JavaScriptu — przy kilkudziesięciu lokalach rozwinięta
	 * historia każdego z nich zrobiłaby ze strony ścianę liczb, a skrypt na stronie klienta
	 * to kolejna rzecz, która może się rozjechać z motywem.
	 *
	 * @param array $lokal
	 * @param int   $szerokosc liczba kolumn tabeli nadrzędnej
	 * @return string
	 */
	protected static function wiersz_historii( array $lokal, $szerokosc ) {
		$wpisy = array_values( (array) ( $lokal['historia'] ?? [] ) );

		// Lokal bez zmian nie dostaje własnego wiersza — w kolumnie „Historia" stoi przy nim
		// „brak zmian" i to wystarczy. Pusty wiersz na całą szerokość tylko rozbijałby tabelę.
		if ( empty( $wpisy ) ) {
			return '';
		}

		return '<tr class="jawnosc-cen__wiersz-historii"><td colspan="' . (int) $szerokosc . '">'
			. '<p class="jawnosc-cen__historia-tytul">Historia zmian ceny</p>'
			. self::tabela_historii( $wpisy )
			. '</td></tr>';
	}

	/**
	 * Sama tabela zmian — najnowsze na górze, jak w panelu.
	 *
	 * ⚠ Świadomie nie pokazujemy pola `uzytkownik`. Wpis historii zapamiętuje login osoby,
	 * która zmieniła cenę; na stronie publicznej nie ma on czego szukać.
	 *
	 * @param array[] $wpisy
	 * @return string
	 */
	protected static function tabela_historii( array $wpisy ) {
		// Kolumnę z opisem dokładamy tylko wtedy, gdy jest co w niej pokazać. Zmiany kwot
		// w grupach F, G i H mają wypełnioną „pozycję", zmiany samej ceny lokalu nie.
		$ma_opis = false;
		foreach ( $wpisy as $w ) {
			if ( trim( (string) ( $w['pozycja'] ?? '' ) ) !== '' || trim( (string) ( $w['uwaga'] ?? '' ) ) !== '' ) {
				$ma_opis = true;
				break;
			}
		}

		$glowki = [
			'Data i godzina',
			'Cena za m² przed',
			'Cena za m² po',
			'Cena przed',
			'Cena po',
			'Status przed',
			'Status po',
		];
		if ( $ma_opis ) {
			$glowki[] = 'Czego dotyczy';
		}

		// `data-kolumna` także w nagłówku — bez tego nagłówki zostają przy lewej, a liczby
		// uciekają do prawej i para „przed / po" przestaje się ze sobą zgadzać wzrokowo.
		$out = '<table class="jawnosc-cen__tabela jawnosc-cen__tabela--historia"><thead><tr>';
		foreach ( $glowki as $g ) {
			$out .= '<th scope="col" data-kolumna="' . esc_attr( $g ) . '">' . esc_html( $g ) . '</th>';
		}
		$out .= '</tr></thead><tbody>';

		foreach ( array_reverse( $wpisy ) as $w ) {
			// ⚠ Wpis historii powstaje przy zmianie CZEGOKOLWIEK z trzech śledzonych rzeczy
			// i zapamiętuje wszystkie trzy. Gdyby wypisać je wprost, zmiana samego statusu
			// dawałaby wiersz „489 000 zł → 489 000 zł" i czytający musiałby sam dojść, co się
			// właściwie stało. Pokazujemy więc wartości tylko tam, gdzie naprawdę jest różnica.
			$ceny_m2 = self::para( $w['cena_m2_przed'] ?? null, $w['cena_m2_po'] ?? null, 'kwota' );
			$ceny    = self::para( $w['cena_przed'] ?? null, $w['cena_po'] ?? null, 'kwota' );
			$statusy = self::para( $w['status_przed'] ?? '', $w['status_po'] ?? '', 'tekst' );

			$komorki = array_merge(
				[ esc_html( (string) ( $w['data'] ?? '' ) ) ],
				$ceny_m2,
				$ceny,
				$statusy
			);
			if ( $ma_opis ) {
				$opis = trim( (string) ( $w['pozycja'] ?? '' ) );
				$uwaga = trim( (string) ( $w['uwaga'] ?? '' ) );
				$komorki[] = self::tekst_lub_kreska( trim( $opis . ( $opis && $uwaga ? ' — ' : '' ) . $uwaga ) );
			}

			$out .= '<tr>';
			$i = 0;
			while ( $i < count( $komorki ) ) {
				// „bez zmian" dotyczy obu kolumn pary, więc zajmuje je obie zamiast zostawiać
				// pustą komórkę obok — inaczej wiersz wygląda na urwany.
				$scalone = $komorki[ $i ] !== '' && isset( $komorki[ $i + 1 ] ) && $komorki[ $i + 1 ] === ''
					&& strpos( $komorki[ $i ], 'jawnosc-cen__bez-zmian' ) !== false;

				$out .= '<td data-kolumna="' . esc_attr( $glowki[ $i ] ) . '"'
					. ( $scalone ? ' colspan="2" class="jawnosc-cen__para-scalona"' : '' ) . '>'
					. $komorki[ $i ] . '</td>';

				$i += $scalone ? 2 : 1;
			}
			$out .= '</tr>';
		}

		return $out . '</tbody></table>';
	}

	/**
	 * Para „przed / po" dla jednego wiersza historii.
	 *
	 * Równe wartości znaczą, że ta akurat rzecz się nie zmieniła — wtedy zamiast powtarzać
	 * tę samą liczbę dwa razy piszemy to wprost, raz, w kolumnie „przed". Puste z obu stron
	 * zostają kreskami.
	 *
	 * @param mixed  $przed
	 * @param mixed  $po
	 * @param string $jak `kwota` albo `tekst`
	 * @return string[] dwie komórki, już zabezpieczone
	 */
	protected static function para( $przed, $po, $jak ) {
		$formatuj = $jak === 'kwota'
			? [ __CLASS__, 'kwota' ]
			: [ __CLASS__, 'tekst_lub_kreska' ];

		$a = call_user_func( $formatuj, $przed );
		$b = call_user_func( $formatuj, $po );

		if ( $a === '—' && $b === '—' ) {
			return [ '—', '—' ];
		}
		if ( $a === $b ) {
			return [ '<span class="jawnosc-cen__bez-zmian">bez zmian</span>', '' ];
		}
		return [ $a, $b ];
	}

	/**
	 * @param mixed $v
	 * @return string już zabezpieczony HTML
	 */
	protected static function tekst_lub_kreska( $v ) {
		$v = trim( (string) $v );
		return $v === '' ? '—' : esc_html( $v );
	}

	/**
	 * @param array  $lokal
	 * @param string $klucz
	 * @return string już zabezpieczony HTML
	 */
	protected static function komorka( array $lokal, $klucz ) {
		$dane = $lokal['dane'] ?? [];

		switch ( $klucz ) {
			case 'identyfikator':
				$v = $dane['lokal_identyfikator'] ?? ( $lokal['tytul'] ?? '' );
				return esc_html( (string) $v );

			case 'rodzaj':
				return esc_html( (string) ( $dane['lokal_rodzaj'] ?? '' ) );

			case 'kondygnacja':
				return self::tekst_lub_kreska( $lokal['kondygnacja'] ?? '' );

			case 'pokoje':
				$v = $lokal['pokoje'] ?? '';
				return $v === '' || $v === null || (int) $v <= 0 ? '—' : esc_html( (string) (int) $v );

			case 'powierzchnia':
				$v = $lokal['powierzchnia'] ?? null;
				return $v === null || $v === ''
					? '—'
					: esc_html( self::liczba( $v, 2 ) . ' m²' );

			case 'cena_m2':
				return self::kwota( $dane['lokal_cena_m2'] ?? null );

			case 'cena':
				return self::kwota( $dane['lokal_cena'] ?? null );

			case 'status':
				$v = (string) ( $lokal['status'] ?? '' );
				if ( $v === '' ) {
					return '—';
				}
				return '<span class="' . esc_attr( self::klasy_statusu( $v ) ) . '">'
					. esc_html( $v ) . '</span>';

			default:
				return '—';
		}
	}

	/**
	 * Pomieszczenia przynależne, prawa i świadczenia jednego lokalu — lista nazw z kwotami.
	 *
	 * @param array $lokal
	 * @return string
	 */
	protected static function dodatki( array $lokal ) {
		$pozycje = [];
		foreach ( [ 'pomieszczenia', 'prawa', 'swiadczenia' ] as $rodzaj ) {
			foreach ( (array) ( $lokal[ $rodzaj ] ?? [] ) as $p ) {
				$nazwa = trim( (string) ( $p['nazwa'] ?? '' ) );
				if ( $nazwa === '' ) {
					continue;
				}
				$kwota = isset( $p['kwota'] ) && $p['kwota'] !== ''
					? ' — ' . self::liczba( $p['kwota'], 2 ) . ' zł'
					: '';
				$pozycje[] = esc_html( $nazwa . $kwota );
			}
		}
		if ( empty( $pozycje ) ) {
			return '—';
		}
		return '<ul class="jawnosc-cen__dodatki"><li>' . implode( '</li><li>', $pozycje ) . '</li></ul>';
	}

	// -------------------- drobnica --------------------

	/**
	 * @param array[] $inwestycje
	 * @param string  $wybor ID posta albo nazwa inwestycji; puste = wszystkie
	 * @return array[]
	 */
	protected static function wybierz_inwestycje( array $inwestycje, $wybor ) {
		$wybor = trim( (string) $wybor );
		if ( $wybor === '' ) {
			return $inwestycje;
		}
		$out = [];
		foreach ( $inwestycje as $inwestycja ) {
			$po_id    = (string) ( $inwestycja['post_id'] ?? '' ) === $wybor;
			$po_nazwie = self::bez_ogonkow( (string) ( $inwestycja['nazwa'] ?? '' ) )
				=== self::bez_ogonkow( $wybor );
			if ( $po_id || $po_nazwie ) {
				$out[] = $inwestycja;
			}
		}
		return $out;
	}

	/**
	 * @param array[] $lokale
	 * @param array   $statusy
	 * @return array[]
	 */
	protected static function filtruj_lokale( array $lokale, array $statusy ) {
		if ( empty( $statusy ) ) {
			return $lokale;
		}
		$szukane = array_map( [ __CLASS__, 'bez_ogonkow' ], $statusy );
		return array_values( array_filter( $lokale, function ( $lokal ) use ( $szukane ) {
			return in_array( self::bez_ogonkow( (string) ( $lokal['status'] ?? '' ) ), $szukane, true );
		} ) );
	}

	/**
	 * @param string $atrybut
	 * @return string[]
	 */
	protected static function kolumny_z_atrybutu( $atrybut ) {
		$atrybut = trim( (string) $atrybut );
		if ( $atrybut === '' ) {
			return self::DOMYSLNE_KOLUMNY;
		}
		$chciane = array_filter( array_map( 'trim', explode( ',', $atrybut ) ) );
		$out     = [];
		foreach ( $chciane as $klucz ) {
			if ( isset( self::KOLUMNY[ $klucz ] ) ) {
				$out[] = $klucz;
			}
		}
		return $out ? $out : self::DOMYSLNE_KOLUMNY;
	}

	/**
	 * @param mixed $v
	 * @return string już zabezpieczony HTML
	 */
	protected static function kwota( $v ) {
		if ( $v === null || $v === '' || ! is_numeric( $v ) ) {
			return '—';
		}
		return esc_html( self::liczba( $v, 2 ) . ' zł' );
	}

	/**
	 * Liczba po polsku: przecinek dziesiętny, odstęp nierozdzielający jako separator tysięcy.
	 *
	 * @param mixed $v
	 * @param int   $miejsc
	 * @return string
	 */
	public static function liczba( $v, $miejsc = 2 ) {
		if ( ! is_numeric( $v ) ) {
			$v = str_replace( ',', '.', (string) $v );
		}
		if ( ! is_numeric( $v ) ) {
			return '';
		}
		return number_format( (float) $v, $miejsc, ',', "\xC2\xA0" );
	}

	/**
	 * @param string $tekst
	 * @return string
	 */
	/**
	 * Nazwa klasy CSS dla statusu: „w umowie" → `w-umowie`.
	 *
	 * ⚠ Spacja musi zamienić się w myślnik WCZEŚNIEJ, niż zadziała sanitize_html_class —
	 * ta funkcja po prostu wycina niedozwolone znaki, więc sama zrobiłaby „wumowie" i reguła
	 * koloru nigdy by nie trafiła.
	 *
	 * @param string $status
	 * @return string
	 */
	public static function klasa_statusu( $status ) {
		return sanitize_html_class( str_replace( ' ', '-', self::bez_ogonkow( $status ) ) );
	}

	/**
	 * Znaczenie statusu — po nim idzie kolor kropki.
	 *
	 * ⚠ Kolor nie może zależeć od dokładnego brzmienia słowa. Deweloper wpisuje je sam
	 * i każdy pisze inaczej: „dostępny", „wolny", „w sprzedaży", „zarezerwowany",
	 * „rezerwacja", „sprzedane". Reguła CSS pod konkretny wyraz działa u jednego klienta,
	 * a u drugiego wszystkie kropki są szare — i właśnie tak było na instalacji
	 * demonstracyjnej, gdzie statusy brzmią „w sprzedaży" i „zarezerwowany".
	 *
	 * Dlatego dopasowujemy rdzeń słowa, nie całość. Kolejność ma znaczenie: „sprzedany"
	 * i „w sprzedaży" różnią się jedną literą, więc najpierw wyłapujemy sprzedaż dokonaną.
	 *
	 * @param string $status
	 * @return string `wolny`, `rezerwacja`, `w-umowie`, `sprzedany` albo pusty napis
	 */
	public static function rodzaj_statusu( $status ) {
		$s = self::bez_ogonkow( $status );
		if ( $s === '' ) {
			return '';
		}
		// „sprzedany", „sprzedane", „sprzedana" — ale NIE „w sprzedaży" (tam nie ma „n").
		if ( strpos( $s, 'sprzedan' ) !== false ) {
			return 'sprzedany';
		}
		if ( strpos( $s, 'umow' ) !== false ) {
			return 'w-umowie';
		}
		if ( strpos( $s, 'rezerw' ) !== false ) {
			return 'rezerwacja';
		}
		if ( strpos( $s, 'sprzedaz' ) !== false || strpos( $s, 'dostep' ) !== false
			|| strpos( $s, 'woln' ) !== false ) {
			return 'wolny';
		}
		return '';
	}

	/**
	 * Pełna lista klas dla znacznika statusu: dokładna wartość plus jej znaczenie.
	 *
	 * Klasa z dokładnej wartości zostaje, żeby dało się ostylować pojedynczy status
	 * w motywie; kolor bierze się z tej drugiej.
	 *
	 * @param string $status
	 * @return string
	 */
	protected static function klasy_statusu( $status ) {
		$klasy = [ 'jawnosc-cen__status' ];

		$doslowna = self::klasa_statusu( $status );
		if ( $doslowna !== '' ) {
			$klasy[] = 'jawnosc-cen__status--' . $doslowna;
		}

		$rodzaj = self::rodzaj_statusu( $status );
		if ( $rodzaj !== '' && $rodzaj !== $doslowna ) {
			$klasy[] = 'jawnosc-cen__status--' . $rodzaj;
		}

		return implode( ' ', $klasy );
	}

	public static function bez_ogonkow( $tekst ) {
		$tekst = function_exists( 'remove_accents' ) ? remove_accents( (string) $tekst ) : (string) $tekst;
		return strtolower( trim( $tekst ) );
	}

	protected static function prawda( $v ) {
		return in_array( strtolower( trim( (string) $v ) ), [ '1', 'true', 'tak', 'yes', 'on' ], true );
	}

	/**
	 * Styl dokładany raz, tylko gdy shortcode naprawdę jest na stronie.
	 *
	 * Wszystkie kolory i odstępy siedzą w zmiennych na `.jawnosc-cen`, więc motyw klienta
	 * zmienia wygląd jedną regułą, bez ruszania wtyczki. Poza zmiennymi styl jest celowo
	 * oszczędny: tabela ma wyglądać jak część strony, a nie jak wklejony widget.
	 */
	protected static function styl() {
		static $raz = false;
		if ( $raz ) {
			return;
		}
		$raz = true;
		// Uchwyt bez pliku: arkusz jest krótki i zależy od ustawień, więc idzie jako styl
		// dokładany do zarejestrowanego uchwytu, zamiast wprost do HTML-a.
		wp_register_style( 'jawnosc-cen', false, [], JAWNOSC_CEN_VERSION );
		wp_enqueue_style( 'jawnosc-cen' );
		wp_add_inline_style( 'jawnosc-cen', self::css() );
	}

	/**
	 * Arkusz stylów tabeli. Publiczny, bo przydaje się poza wtyczką: motyw może go wypisać
	 * sam, a test — sprawdzić, że reguła nie wyparowała przy przebudowie.
	 *
	 * @return string
	 */
	public static function css() {
		$css = <<<'CSS'
.jawnosc-cen{
--jc-naglowek:#1f4733;--jc-naglowek-tekst:#fff;--jc-tlo-paska:#f4f7f4;--jc-ramka:#e2e6e3;
--jc-tlo-drugie:#fafbfa;--jc-tekst-drugi:#5b635d;--jc-zielony:#2e7d32;--jc-pomaranczowy:#ed6c02;
--jc-czerwony:#c62828;--jc-niebieski:#0277bd;--jc-szary:#8a8a8a;--jc-promien:.6rem;
line-height:1.45}

/* --- pasek nad tabelą --- */
.jawnosc-cen__pasek{background:var(--jc-tlo-paska);border:1px solid var(--jc-ramka);
border-radius:var(--jc-promien);padding:1rem 1.1rem;margin:0 0 1.5rem}
.jawnosc-cen__pasek-tytul{display:flex;align-items:center;gap:.55em;margin:0 0 .4rem;font-weight:600}
.jawnosc-cen__pasek-tytul::before{content:"i";flex:0 0 auto;width:1.3em;height:1.3em;
line-height:1.3em;border-radius:50%;background:var(--jc-naglowek);color:#fff;text-align:center;
font-style:italic;font-weight:700;font-size:.8em}
.jawnosc-cen__pasek-tresc{margin:0 0 .7rem;color:var(--jc-tekst-drugi)}
.jawnosc-cen__pasek-statusy{display:flex;flex-wrap:wrap;align-items:center;gap:.5rem;font-size:.95em}
.jawnosc-cen__legenda{display:flex;flex-wrap:wrap;gap:.4rem;margin:0}

/* --- tabela --- */
.jawnosc-cen__nazwa{margin:0 0 .6rem}
.jawnosc-cen__przewijanie{overflow-x:auto;-webkit-overflow-scrolling:touch;
border:1px solid var(--jc-ramka);border-radius:var(--jc-promien);margin:0 0 1.6rem}
.jawnosc-cen__tabela{width:100%;border-collapse:collapse;margin:0;
font-variant-numeric:tabular-nums}
.jawnosc-cen__tabela th,.jawnosc-cen__tabela td{padding:.6rem .8rem;text-align:left;
vertical-align:top;border-bottom:1px solid var(--jc-ramka)}
.jawnosc-cen__tabela thead th{background:var(--jc-naglowek);color:var(--jc-naglowek-tekst);
font-size:.78em;font-weight:600;letter-spacing:.03em;text-transform:uppercase;
white-space:nowrap;border-bottom:0}
.jawnosc-cen__tabela tbody tr:last-child>td{border-bottom:0}
.jawnosc-cen__wiersz:hover>td{background:var(--jc-tlo-drugie)}

/* Liczby do prawej i bez łamania — kolumnę poznajemy po etykiecie, tej samej,
   której używa układ telefonowy. */
.jawnosc-cen__tabela [data-kolumna="Lokal"]{font-weight:600;white-space:nowrap}
.jawnosc-cen__tabela [data-kolumna="Powierzchnia"],
.jawnosc-cen__tabela [data-kolumna="Cena za m²"],
.jawnosc-cen__tabela [data-kolumna="Cena"],
.jawnosc-cen__tabela [data-kolumna="Cena przed"],
.jawnosc-cen__tabela [data-kolumna="Cena po"],
.jawnosc-cen__tabela [data-kolumna="Cena za m² przed"],
.jawnosc-cen__tabela [data-kolumna="Cena za m² po"]{text-align:right;white-space:nowrap}
.jawnosc-cen__tabela [data-kolumna="Kontakt"],
.jawnosc-cen__tabela [data-kolumna="Załączniki"],
.jawnosc-cen__tabela [data-kolumna="Cena obowiązuje od"],
.jawnosc-cen__tabela [data-kolumna="Data i godzina"]{white-space:nowrap}
.jawnosc-cen__tabela [data-kolumna="Historia"]{text-align:right;white-space:nowrap}

/* --- status --- */
.jawnosc-cen__status{display:inline-flex;align-items:center;gap:.45em;padding:.15rem .6rem;
border:1px solid var(--jc-ramka);border-radius:999px;background:#fff;font-size:.85em;
white-space:nowrap}
.jawnosc-cen__status::before{content:"";width:.5em;height:.5em;border-radius:50%;
background:var(--jc-szary)}
.jawnosc-cen__status--wolny::before{background:var(--jc-zielony)}
.jawnosc-cen__status--rezerwacja::before{background:var(--jc-pomaranczowy)}
.jawnosc-cen__status--w-umowie::before{background:var(--jc-niebieski)}
.jawnosc-cen__status--sprzedany::before{background:var(--jc-czerwony)}

/* --- pozycje grup F, G i H --- */
.jawnosc-cen__dodatki{margin:0;padding:0;list-style:none;color:var(--jc-tekst-drugi)}
.jawnosc-cen__dodatki li+li{margin-top:.2rem}

/* --- przełącznik historii (bez JavaScriptu) --- */
.jawnosc-cen__przelacznik{display:inline-flex;align-items:center;gap:.35em;cursor:pointer;
padding:.25rem .65rem;border:1px solid var(--jc-ramka);border-radius:999px;background:#fff;
font-size:.85em;white-space:nowrap;-webkit-user-select:none;user-select:none}
.jawnosc-cen__przelacznik:hover{border-color:var(--jc-naglowek)}
.jawnosc-cen__przelacznik-pole{position:absolute;width:1px;height:1px;opacity:0}
.jawnosc-cen__przelacznik-pole:focus-visible~span{text-decoration:underline}
.jawnosc-cen__przelacznik-ukryj{display:none}
.jawnosc-cen__przelacznik-pokaz::before{content:"\25B8";margin-right:.1em}
.jawnosc-cen__przelacznik-ukryj::before{content:"\25BE";margin-right:.1em}
.jawnosc-cen__bez-zmian{color:var(--jc-tekst-drugi);font-size:.9em}

/* --- wiersz z historią --- */
.jawnosc-cen__wiersz-historii>td{background:var(--jc-tlo-drugie);
box-shadow:inset 3px 0 0 var(--jc-naglowek)}
.jawnosc-cen__historia-tytul{margin:.1rem 0 .5rem;font-weight:600;font-size:.9em;
text-transform:uppercase;letter-spacing:.03em;color:var(--jc-tekst-drugi)}
.jawnosc-cen__tabela--historia{font-size:.92em;background:#fff;border:1px solid var(--jc-ramka);
border-radius:.4rem;overflow:hidden;margin:0 0 .3rem}
.jawnosc-cen__tabela--historia th,.jawnosc-cen__tabela--historia td{padding:.4rem .6rem}
.jawnosc-cen__tabela--historia thead th{background:#fff;color:var(--jc-tekst-drugi);
border-bottom:1px solid var(--jc-ramka)}
.jawnosc-cen__para-scalona{text-align:center;color:var(--jc-tekst-drugi)}
.jawnosc-cen__tabela--historia [data-kolumna="Status przed"],
.jawnosc-cen__tabela--historia [data-kolumna="Status po"],
.jawnosc-cen__tabela--historia [data-kolumna="Czego dotyczy"]{text-align:left}

/* --- pasek dokumentów --- */
.jawnosc-cen__dokumenty{display:flex;flex-wrap:wrap;align-items:center;gap:.5rem 1.4rem;
padding:.9rem 1.1rem;border:1px solid var(--jc-ramka);border-radius:var(--jc-promien);
background:var(--jc-tlo-paska)}
.jawnosc-cen__dokument--glowny{font-weight:600}
.jawnosc-cen__dokument-data{color:var(--jc-tekst-drugi);margin-left:auto}

/* --- rozwijanie historii: tylko tam, gdzie przeglądarka zna :has() --- */
@supports selector(tr:has(input:checked)){
.jawnosc-cen__wiersz-historii{display:none}
.jawnosc-cen__wiersz:has(.jawnosc-cen__przelacznik-pole:checked)+.jawnosc-cen__wiersz-historii{display:table-row}
.jawnosc-cen__przelacznik:has(:checked) .jawnosc-cen__przelacznik-pokaz{display:none}
.jawnosc-cen__przelacznik:has(:checked) .jawnosc-cen__przelacznik-ukryj{display:inline}
}

/* --- telefon: każdy lokal jako karta, bez poziomego przewijania --- */
@media(max-width:820px){
.jawnosc-cen__przewijanie{border:0;border-radius:0;overflow:visible}
.jawnosc-cen__tabela thead{position:absolute;width:1px;height:1px;overflow:hidden;
clip:rect(0 0 0 0);white-space:nowrap}
.jawnosc-cen__tabela,.jawnosc-cen__tabela tbody,.jawnosc-cen__tabela tr,
.jawnosc-cen__tabela td{display:block;width:auto}
.jawnosc-cen__wiersz{border:1px solid var(--jc-ramka);border-radius:var(--jc-promien);
margin:0 0 .9rem;overflow:hidden}
.jawnosc-cen__wiersz>td{display:flex;gap:1rem;justify-content:space-between;
align-items:baseline;text-align:right}
.jawnosc-cen__wiersz>td::before{content:attr(data-kolumna);flex:0 0 auto;text-align:left;
font-size:.78em;font-weight:600;letter-spacing:.03em;text-transform:uppercase;
color:var(--jc-tekst-drugi)}
.jawnosc-cen__wiersz>td[data-kolumna="Lokal"]{background:var(--jc-naglowek);color:#fff;
font-size:1.05em}
.jawnosc-cen__wiersz>td[data-kolumna="Lokal"]::before{color:rgba(255,255,255,.7)}
.jawnosc-cen__wiersz>td:last-child{border-bottom:0}
.jawnosc-cen__dodatki{text-align:right}
.jawnosc-cen__wiersz-historii>td{box-shadow:none;background:none;padding:0 0 .9rem}
.jawnosc-cen__tabela--historia tr{border-bottom:1px solid var(--jc-ramka)}
.jawnosc-cen__tabela--historia tr:last-child{border-bottom:0}
.jawnosc-cen__tabela--historia td{display:flex;gap:1rem;justify-content:space-between;
text-align:right;border-bottom:0;padding:.3rem .6rem}
.jawnosc-cen__tabela--historia td::before{content:attr(data-kolumna);flex:0 0 auto;
text-align:left;font-size:.8em;font-weight:600;color:var(--jc-tekst-drugi)}
.jawnosc-cen__dokument-data{margin-left:0;width:100%}
}
CSS;

		// Jedna linia: style w stopce mają nie zajmować pół ekranu w podglądzie źródła.
		return preg_replace( '/\s*\n\s*/', '', $css );
	}
}
