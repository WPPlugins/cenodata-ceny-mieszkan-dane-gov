<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Pola ACF: strona ustawień (grupy A, B, C załącznika + konfiguracja wtyczki),
 * pola inwestycji (grupa D) i pola lokalu (grupa E).
 *
 * Używane są wyłącznie typy pól dostępne w darmowym ACF:
 * text, select, date_picker, email, file, url, true_false, tab.
 * Pozycje powtarzalne (grupy F, G, H) i historia cen stoją na własnych metaboksach
 * zapisujących dane w post_meta — bez pól repeater, flexible_content i clone z ACF Pro.
 */
class Jawnosc_Cen_Pola_ACF {

	const SLUG_USTAWIEN = 'jawnosc-cen-ustawienia';

	public static function init() {
		add_action( 'acf/init', [ __CLASS__, 'grupy_pol' ], 20 );
	}

	/**
	 * ⚠ Strony ustawień NIE rejestrujemy przez ACF.
	 *
	 * acf_add_options_sub_page to funkcja **ACF PRO** — w darmowym ACF jej po prostu nie ma,
	 * a wtyczka ma działać na darmowym. Wcześniejsza wersja wołała ją za `function_exists()`,
	 * więc na darmowym ACF strona „Dane spółki" cicho się nie pojawiała: pola grup A, B i C
	 * nie dawały się w ogóle wpisać z panelu, a nic o tym nie informowało.
	 *
	 * Teraz ekran rysuje `Jawnosc_Cen_Strona_Ustawien` zwykłym `add_submenu_page()`, z tej samej
	 * definicji pól co poniżej. Grupę pól nadal rejestrujemy w ACF — dzięki temu `get_field()`
	 * i `update_field()` z `'option'` znają typy pól i zwracają wartości tak samo jak wcześniej,
	 * a przy ACF PRO nic się nie dubluje, bo żadnej strony opcji ACF już nie zakładamy.
	 */

	public static function grupy_pol() {
		if ( ! function_exists( 'acf_add_local_field_group' ) ) {
			return;
		}
		self::grupa_ustawien();
		self::grupa_inwestycji();
		self::grupa_lokalu();
	}

	/** Wojewodztwa — zamknieta lista, zeby literowka nie poszla do pliku. */
	protected static function wojewodztwa() {
		$lista = [
			'dolnośląskie', 'kujawsko-pomorskie', 'lubelskie', 'lubuskie', 'łódzkie',
			'małopolskie', 'mazowieckie', 'opolskie', 'podkarpackie', 'podlaskie',
			'pomorskie', 'śląskie', 'świętokrzyskie', 'warmińsko-mazurskie',
			'wielkopolskie', 'zachodniopomorskie',
		];
		return array_combine( $lista, $lista );
	}

	// ============================================================
	// Grupy A, B, C + ustawienia wtyczki
	// ============================================================
	protected static function grupa_ustawien() {
		acf_add_local_field_group( self::definicja_ustawien() );
	}

	/**
	 * Definicja grupy A+B+C i ustawień wtyczki — jedno źródło prawdy.
	 *
	 * Korzystają z niej dwa miejsca: rejestracja grupy w ACF (dzięki temu funkcje pobierające
	 * i zapisujące wartości znają typy pól) oraz Jawnosc_Cen_Strona_Ustawien, która z tej samej
	 * tablicy rysuje zwykły ekran panelu. Dopisanie pola tutaj wystarcza — ekran pokaże je sam.
	 *
	 * @return array
	 */
	public static function definicja_ustawien() {
		return [
			'key'      => 'group_jawnosc_cen_ustawienia',
			'title'    => 'Dane podmiotu obowiązanego i ustawienia raportowania',
			'location' => [ [ [
				'param'    => 'options_page',
				'operator' => '==',
				'value'    => self::SLUG_USTAWIEN,
			] ] ],
			'fields' => [

				// --- Grupa A ---
				[ 'key' => 'f_jc_tab_a', 'label' => 'A. Podmiot', 'name' => '', 'type' => 'tab' ],
				[
					'key'          => 'f_jc_firma_nazwa',
					'label'        => 'Firma',
					'name'         => 'firma_nazwa',
					'type'         => 'text',
					'required'     => 1,
					'instructions' => 'Pole A1. Firma w rozumieniu art. 43² Kodeksu cywilnego — pełna nazwa wraz z formą prawną.',
				],
				[
					'key'          => 'f_jc_firma_nip',
					'label'        => 'NIP',
					'name'         => 'firma_nip',
					'type'         => 'text',
					'required'     => 1,
					'instructions' => 'Pole A2. Dziesięć cyfr bez spacji i łączników, np. 1234567890.',
				],

				// --- Grupa B ---
				[ 'key' => 'f_jc_tab_b', 'label' => 'B. Adres siedziby', 'name' => '', 'type' => 'tab' ],
				[
					'key'          => 'f_jc_sied_woj',
					'label'        => 'Województwo',
					'name'         => 'siedziba_wojewodztwo',
					'type'         => 'select',
					'choices'      => self::wojewodztwa(),
					'required'     => 1,
					'allow_null'   => 1,
					'instructions' => 'Pola B1–B8 to adres siedziby albo głównego miejsca wykonywania działalności gospodarczej.',
				],
				[ 'key' => 'f_jc_sied_pow', 'label' => 'Powiat', 'name' => 'siedziba_powiat', 'type' => 'text', 'required' => 1, 'instructions' => 'Nazwa powiatu albo miasta na prawach powiatu.' ],
				[ 'key' => 'f_jc_sied_gmi', 'label' => 'Gmina', 'name' => 'siedziba_gmina', 'type' => 'text', 'required' => 1 ],
				[ 'key' => 'f_jc_sied_mie', 'label' => 'Miejscowość', 'name' => 'siedziba_miejscowosc', 'type' => 'text', 'required' => 1 ],
				[ 'key' => 'f_jc_sied_uli', 'label' => 'Ulica', 'name' => 'siedziba_ulica', 'type' => 'text', 'instructions' => 'Pole warunkowe B5 — wypełnij, jeżeli w tej miejscowości występują nazwy ulic.' ],
				[ 'key' => 'f_jc_sied_nru', 'label' => 'Numer nieruchomości', 'name' => 'siedziba_numer_nieruchomosci', 'type' => 'text', 'required' => 1 ],
				[ 'key' => 'f_jc_sied_nrl', 'label' => 'Numer lokalu', 'name' => 'siedziba_numer_lokalu', 'type' => 'text', 'instructions' => 'Pole warunkowe B7 — wypełnij, jeżeli siedziba ma odrębny numer lokalu.' ],
				[ 'key' => 'f_jc_sied_kod', 'label' => 'Kod pocztowy', 'name' => 'siedziba_kod_pocztowy', 'type' => 'text', 'required' => 1, 'instructions' => 'Format NN-NNN.' ],

				// --- Grupa C ---
				[ 'key' => 'f_jc_tab_c', 'label' => 'C. Lokal sprzedaży', 'name' => '', 'type' => 'tab' ],
				[
					'key'          => 'f_jc_spr_woj',
					'label'        => 'Województwo',
					'name'         => 'sprzedaz_wojewodztwo',
					'type'         => 'select',
					'choices'      => self::wojewodztwa(),
					'required'     => 1,
					'allow_null'   => 1,
					'instructions' => 'Pola C1–C10 to adres lokalu, w którym jest prowadzona sprzedaż.',
				],
				[ 'key' => 'f_jc_spr_pow', 'label' => 'Powiat', 'name' => 'sprzedaz_powiat', 'type' => 'text', 'required' => 1 ],
				[ 'key' => 'f_jc_spr_gmi', 'label' => 'Gmina', 'name' => 'sprzedaz_gmina', 'type' => 'text', 'required' => 1 ],
				[ 'key' => 'f_jc_spr_mie', 'label' => 'Miejscowość', 'name' => 'sprzedaz_miejscowosc', 'type' => 'text', 'required' => 1 ],
				[ 'key' => 'f_jc_spr_uli', 'label' => 'Ulica', 'name' => 'sprzedaz_ulica', 'type' => 'text', 'instructions' => 'Pole warunkowe C5.' ],
				[ 'key' => 'f_jc_spr_nru', 'label' => 'Numer nieruchomości', 'name' => 'sprzedaz_numer_nieruchomosci', 'type' => 'text', 'required' => 1 ],
				[ 'key' => 'f_jc_spr_nrl', 'label' => 'Numer lokalu', 'name' => 'sprzedaz_numer_lokalu', 'type' => 'text', 'instructions' => 'Pole warunkowe C7.' ],
				[ 'key' => 'f_jc_spr_kod', 'label' => 'Kod pocztowy', 'name' => 'sprzedaz_kod_pocztowy', 'type' => 'text', 'required' => 1, 'instructions' => 'Format NN-NNN.' ],
				[
					'key'          => 'f_jc_spr_dod',
					'label'        => 'Dodatkowe lokalizacje sprzedaży',
					'name'         => 'sprzedaz_dodatkowe_lokalizacje',
					'type'         => 'text',
					'instructions' => 'Pole warunkowe C9 — wypełnij, jeżeli sprzedaż prowadzona jest też w innych lokalizacjach. '
						. 'Zapis jak we wzorcowym dokumencie ministerstwa: województwo:powiat:gmina:miejscowość:ulica:numer:numer lokalu:kod pocztowy, '
						. 'kolejne lokalizacje po przecinku. Przykład: Mazowieckie:Piaseczyński:Piaseczno:Piaseczno:Puławska:28:12:05-500',
				],
				[
					'key'          => 'f_jc_spr_kon',
					'label'        => 'Sposób kontaktu nabywcy',
					'name'         => 'sprzedaz_sposob_kontaktu',
					'type'         => 'text',
					'required'     => 1,
					'instructions' => 'Pole C10, wymagane. Np. „tel. 221234567, biuro@example.com".',
				],

				// --- Ustawienia raportowania ---
				[ 'key' => 'f_jc_tab_rap', 'label' => 'Raportowanie', 'name' => '', 'type' => 'tab' ],
				[
					'key'           => 'f_jc_format',
					'label'         => 'Format pliku z cenami',
					'name'          => 'format_pliku',
					'type'          => 'select',
					'choices'       => [
						'xlsx' => 'XLSX (arkusz) — jak wzorcowy dokument ministerstwa',
						'csv'  => 'CSV (UTF-8, średnik, przecinek dziesiętny)',
						'xml'  => 'XML',
						'json' => 'JSON',
					],
					'default_value' => 'xlsx',
					'required'      => 1,
					'instructions'  => 'Rozporządzenie określa strukturę danych, nie format pliku. Ministerstwo opublikowało '
						. 'wzorcowe dokumenty w czterech formatach — wtyczka generuje plik w wybranym tutaj.',
				],
				[
					'key'          => 'f_jc_email',
					'label'        => 'E-mail do powiadomień o błędach',
					'name'         => 'email_powiadomien',
					'type'         => 'email',
					'instructions' => 'Puste = adres administratora witryny.',
				],
				[
					'key'           => 'f_jc_przerwij',
					'label'         => 'Przerwij generację, gdy walidacja znajdzie błąd',
					'name'          => 'przerwij_przy_bledach',
					'type'          => 'true_false',
					'ui'            => 1,
					'ui_on_text'    => 'Przerwij',
					'ui_off_text'   => 'Pomiń błędne',
					'default_value' => 0,
					'instructions'  => 'Domyślnie plik powstaje z poprawnych rekordów, a błędne są pomijane i opisane w logu '
						. 'oraz w e-mailu. Włącz, jeżeli wolisz, by przy jakimkolwiek błędzie plik w ogóle się nie zmienił.',
				],
				[
					'key'          => 'f_jc_strona_url',
					'label'        => 'Adres strony, do której odsyła zbiór',
					'name'         => 'strona_url',
					'type'         => 'url',
					'instructions' => 'Element <url> w pliku zasilającym portal. Puste = strona główna witryny.',
				],
				[
					'key'          => 'f_jc_zbior_url',
					'label'        => 'Adres zbioru na dane.gov.pl',
					'name'         => 'zbior_url',
					'type'         => 'url',
					'instructions' => 'Wypełnij po zgłoszeniu zbioru — panel pokaże link do podglądu.',
				],
				// --- Widok na stronie ---
				[ 'key' => 'f_jc_tab_widok', 'label' => 'Widok na stronie', 'name' => '', 'type' => 'tab' ],
				[
					'key'           => 'f_jc_tabela',
					'label'         => 'Włącz tabelę cen na stronie',
					'name'          => 'tabela_na_stronie',
					'type'          => 'true_false',
					'ui'            => 1,
					'ui_on_text'    => 'Włączona',
					'ui_off_text'   => 'Wyłączona',
					'default_value' => 0,
					'instructions'  => 'Udostępnia shortcode <code>[jawnosc_cen_lokale]</code>, który pokazuje tabelę lokali '
						. 'z cenami z tego samego źródła, z którego powstaje plik dla portalu. '
						. 'W motywie blokowym wstawia się go blokiem „Shortcode". '
						. 'Rozporządzenie dotyczy pliku, nie wyglądu strony — ale publikacja cen wraz '
						. 'z historią zmian na własnej stronie to osobny obowiązek z art. 19a ustawy '
						. 'deweloperskiej. Domyślnie wyłączone, żeby instalacja wtyczki nie zmieniła '
						. 'wyglądu żadnej strony bez wiedzy właściciela.',
				],
				[
					'key'          => 'f_jc_zbior_url',
					'label'        => 'Adres zbioru na dane.gov.pl',
					'name'         => 'zbior_url',
					'type'         => 'text',
					'instructions' => 'Wklej tu adres strony zbioru w portalu, gdy już go założysz. '
						. 'Pasek dokumentów pod tabelą (<code>dokumenty="1"</code>) pokaże wtedy odnośnik, '
						. 'pod którym każdy może sprawdzić, że dane naprawdę są przekazywane. '
						. 'Puste = odnośnika po prostu nie ma.',
				],
				[
					'key'          => 'f_jc_extident',
					'label'        => 'ExtIdent zbioru (36 znaków)',
					'name'         => 'zbior_extident',
					'type'         => 'text',
					'readonly'     => 1,
					'instructions' => 'Nadawany raz, przy pierwszym wywołaniu pliku zasilającego. '
						. 'Po pierwszym imporcie przez portal nie wolno go zmieniać.',
				],
			],
		];
	}

	// ============================================================
	// Grupa D — inwestycja
	// ============================================================
	protected static function grupa_inwestycji() {
		acf_add_local_field_group( [
			'key'      => 'group_jawnosc_cen_inwestycja',
			'title'    => 'Lokalizacja przedsięwzięcia deweloperskiego (grupa D)',
			'location' => [ [ [
				'param'    => 'post_type',
				'operator' => '==',
				'value'    => Jawnosc_Cen_Typy_Tresci::CPT_INWESTYCJA,
			] ] ],
			'fields' => [
				[ 'key' => 'f_jc_inw_woj', 'label' => 'Województwo', 'name' => 'jawcen_inw_wojewodztwo', 'type' => 'select', 'choices' => self::wojewodztwa(), 'required' => 1, 'allow_null' => 1 ],
				[ 'key' => 'f_jc_inw_pow', 'label' => 'Powiat', 'name' => 'jawcen_inw_powiat', 'type' => 'text', 'required' => 1, 'instructions' => 'Nazwa powiatu albo miasta na prawach powiatu.' ],
				[ 'key' => 'f_jc_inw_gmi', 'label' => 'Gmina', 'name' => 'jawcen_inw_gmina', 'type' => 'text', 'required' => 1 ],
				[ 'key' => 'f_jc_inw_mie', 'label' => 'Miejscowość', 'name' => 'jawcen_inw_miejscowosc', 'type' => 'text', 'required' => 1 ],
				[ 'key' => 'f_jc_inw_uli', 'label' => 'Ulica', 'name' => 'jawcen_inw_ulica', 'type' => 'text', 'instructions' => 'Pole warunkowe D5 — wypełnij, jeżeli w tej miejscowości występują nazwy ulic.' ],
				[ 'key' => 'f_jc_inw_nru', 'label' => 'Numer nieruchomości', 'name' => 'jawcen_inw_numer_nieruchomosci', 'type' => 'text', 'instructions' => 'Pole warunkowe D6 — wypełnij, jeżeli numer porządkowy został już nadany.' ],
				[ 'key' => 'f_jc_inw_kod', 'label' => 'Kod pocztowy', 'name' => 'jawcen_inw_kod_pocztowy', 'type' => 'text', 'required' => 1, 'instructions' => 'Format NN-NNN.' ],
				[
					'key'          => 'f_jc_inw_dlu',
					'label'        => 'Długość geograficzna (WGS-84)',
					'name'         => 'jawcen_inw_dlugosc_geograficzna',
					'type'         => 'text',
					'required'     => 1,
					'instructions' => 'Pole D8. Stopnie i ich części dziesiętne, kropka dziesiętna, dokładność do sześciu miejsc po przecinku. '
						. 'Dla Polski wartość mieści się w przedziale od 14 do 25, np. 19.721071.',
				],
				[
					'key'          => 'f_jc_inw_sze',
					'label'        => 'Szerokość geograficzna (WGS-84)',
					'name'         => 'jawcen_inw_szerokosc_geograficzna',
					'type'         => 'text',
					'required'     => 1,
					'instructions' => 'Pole D9. Stopnie i ich części dziesiętne, kropka dziesiętna, dokładność do sześciu miejsc po przecinku. '
						. 'Dla Polski wartość mieści się w przedziale od 49 do 55, np. 52.540385.',
				],
				[
					'key'           => 'f_jc_inw_prospekt',
					'label'         => 'Prospekt informacyjny (PDF)',
					'name'          => 'jawcen_inw_prospekt',
					'type'          => 'file',
					'return_format' => 'url',
					'mime_types'    => 'pdf',
					'instructions'  => 'Nie jest polem załącznika i nie trafia do pliku dla portalu. '
						. 'Tabela cen na stronie pokaże pod nazwą inwestycji odnośnik do tego pliku, '
						. 'jeżeli shortcode dostanie atrybut <code>prospekt="1"</code>.',
				],
				[
					'key'          => 'f_jc_inw_prefiks',
					'label'        => 'Prefiks identyfikatorów lokali',
					'name'         => 'jawcen_inw_prefiks_identyfikatora',
					'type'         => 'text',
					'instructions' => 'Doklejany z przodu przy nadawaniu identyfikatora nowemu lokalowi, '
						. 'np. wpisz <code>SP-</code>, a lokal „A1" dostanie identyfikator <code>SP-A1</code>. '
						. 'Przydaje się, gdy kilka inwestycji numeruje lokale tak samo — w jednym pliku '
						. 'identyfikator musi wskazywać jeden lokal, bo odwołują się do niego pomieszczenia '
						. 'przynależne, prawa i świadczenia. Zmiana prefiksu nie rusza identyfikatorów '
						. 'już nadanych.',
				],
				[
					'key'           => 'f_jc_inw_rodzaj',
					'label'         => 'Domyślny rodzaj nieruchomości',
					'name'          => 'jawcen_inw_rodzaj_domyslny',
					'type'          => 'select',
					'choices'       => array_combine( Jawnosc_Cen_Pola::RODZAJE_NIERUCHOMOSCI, Jawnosc_Cen_Pola::RODZAJE_NIERUCHOMOSCI ),
					'default_value' => 'lokal mieszkalny',
					'instructions'  => 'Podpowiedź dla nowych lokali w tej inwestycji. Na lokalu można ją nadpisać.',
				],
				[
					'key'           => 'f_jc_inw_raportuj',
					'label'         => 'Raportuj tę inwestycję',
					'name'          => 'jawcen_inw_raportuj',
					'type'          => 'true_false',
					'ui'            => 1,
					'ui_on_text'    => 'Tak',
					'ui_off_text'   => 'Nie',
					'default_value' => 1,
					'instructions'  => 'Wyłącz po zakończeniu sprzedaży, żeby lokale tej inwestycji przestały trafiać do pliku.',
				],
			],
		] );
	}

	// ============================================================
	// Grupa E — lokal
	// ============================================================
	protected static function grupa_lokalu() {
		acf_add_local_field_group( [
			'key'      => 'group_jawnosc_cen_lokal',
			'title'    => 'Dane lokalu mieszkalnego albo domu jednorodzinnego (grupa E)',
			'location' => [ [ [
				'param'    => 'post_type',
				'operator' => '==',
				'value'    => Jawnosc_Cen_Typy_Tresci::CPT_LOKAL,
			] ] ],
			'fields' => [
				[
					'key'          => 'f_jc_lok_rodzaj',
					'label'        => 'Rodzaj nieruchomości',
					'name'         => 'jawcen_rodzaj_nieruchomosci',
					'type'         => 'select',
					'choices'      => array_combine( Jawnosc_Cen_Pola::RODZAJE_NIERUCHOMOSCI, Jawnosc_Cen_Pola::RODZAJE_NIERUCHOMOSCI ),
					'allow_null'   => 1,
					'instructions' => 'Pole E1. Puste = domyślny rodzaj ustawiony na inwestycji.',
				],
				[
					'key'          => 'f_jc_lok_ident',
					'label'        => 'Identyfikator lokalu',
					'name'         => 'jawcen_identyfikator',
					'type'         => 'text',
					'instructions' => 'Pole E2. Nadawany raz i niezmienny przez cały proces oferowania. '
						. 'Puste = wtyczka weźmie tytuł lokalu. Po nadaniu edycja tego pola nie zmienia identyfikatora '
						. 'w pliku — służy do tego pole „Pozwól nadpisać identyfikator" poniżej.',
				],
				[
					'key'           => 'f_jc_lok_ident_force',
					'label'         => 'Pozwól nadpisać identyfikator',
					'name'          => 'jawcen_identyfikator_nadpisz',
					'type'          => 'true_false',
					'ui'            => 1,
					'ui_on_text'    => 'Nadpisz',
					'ui_off_text'   => 'Chroń',
					'default_value' => 0,
					'instructions'  => 'Włącz tylko świadomie. Rozporządzenie wymaga, by identyfikator zachowywał tę samą wartość '
						. 'przez cały proces oferowania. Zmiana zostanie zapisana w logu.',
				],
				[
					'key'          => 'f_jc_lok_kondygnacja',
					'label'        => 'Kondygnacja',
					'name'         => 'jawcen_kondygnacja',
					'type'         => 'text',
					'instructions' => 'Nie trafia do pliku — rozporządzenie nie przewiduje tego pola. '
						. 'Tabela cen na stronie pokaże je, jeżeli shortcode dostanie '
						. '<code>kolumny="…,kondygnacja,…"</code>. Np. „parter", „piętro 1".',
				],
				[
					'key'          => 'f_jc_lok_pokoje',
					'label'        => 'Liczba pokoi',
					'name'         => 'jawcen_pokoje',
					'type'         => 'number',
					'min'          => 0,
					'instructions' => 'Nie trafia do pliku. Jak wyżej: kolumna na stronie, włączana '
						. 'atrybutem <code>kolumny</code>.',
				],
				[
					'key'           => 'f_jc_lok_karta',
					'label'         => 'Karta lokalu (PDF)',
					'name'          => 'jawcen_karta_lokalu',
					'type'          => 'file',
					'return_format' => 'url',
					'mime_types'    => 'pdf',
					'instructions'  => 'Nie trafia do pliku. Odnośnik w tabeli na stronie włącza '
						. 'atrybut <code>karta="1"</code>.',
				],
				[
					'key'          => 'f_jc_lok_pow',
					'label'        => 'Powierzchnia użytkowa [m²]',
					'name'         => 'jawcen_powierzchnia',
					'type'         => 'text',
					'instructions' => 'Nie trafia do pliku — służy do przeliczenia ceny lokalu i do kontroli, '
						. 'czy cena lokalu równa się cenie za metr razy powierzchnia.',
				],
				[
					'key'          => 'f_jc_lok_cena_m2',
					'label'        => 'Cena 1 m² [zł]',
					'name'         => 'jawcen_cena_m2',
					'type'         => 'text',
					'instructions' => 'Pole E3. Kwota w złotych, kropka dziesiętna, dwa miejsca po przecinku.',
				],
				[
					'key'          => 'f_jc_lok_cena',
					'label'        => 'Cena lokalu [zł]',
					'name'         => 'jawcen_cena_lokalu',
					'type'         => 'text',
					'instructions' => 'Pole E5. Iloczyn ceny za metr i powierzchni. Puste = wtyczka policzy sama, '
						. 'jeżeli podano cenę za metr i powierzchnię.',
				],
				[
					'key'          => 'f_jc_lok_cena_m2_od',
					'label'        => 'Cena 1 m² obowiązuje od',
					'name'         => 'jawcen_cena_m2_od',
					'type'         => 'text',
					'instructions' => 'Pole E4, format RRRR-MM-DD GG:MM:SS. Puste = data i czas z historii zmian cen, '
						. 'a przy braku historii — moment pierwszego zapisu lokalu.',
				],
				[
					'key'          => 'f_jc_lok_cena_od',
					'label'        => 'Cena lokalu obowiązuje od',
					'name'         => 'jawcen_cena_lokalu_od',
					'type'         => 'text',
					'instructions' => 'Pole E6, format RRRR-MM-DD GG:MM:SS. Puste = data i czas z historii zmian cen.',
				],
				[
					'key'           => 'f_jc_lok_status',
					'label'         => 'Status',
					'name'          => 'jawcen_status_lokalu',
					'type'          => 'select',
					'choices'       => [
						'w sprzedaży'   => 'w sprzedaży',
						'zarezerwowany' => 'zarezerwowany',
						'sprzedany'     => 'sprzedany',
					],
					'default_value' => 'w sprzedaży',
					'instructions'  => 'Nie trafia do pliku — rozporządzenie nie przewiduje pola statusu. '
						. 'Zmiany statusu są zapisywane w historii.',
				],
				[
					'key'           => 'f_jc_lok_raportuj',
					'label'         => 'Raportuj ten lokal',
					'name'          => 'jawcen_raportuj',
					'type'          => 'true_false',
					'ui'            => 1,
					'ui_on_text'    => 'Tak',
					'ui_off_text'   => 'Nie',
					'default_value' => 1,
				],
			],
		] );
	}
}
