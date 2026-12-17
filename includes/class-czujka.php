<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Czujka: pilnuje, żeby plik z cenami nie zestarzał się w ciszy.
 *
 * ⚠ Po co to jest. Generator zgłasza e-mailem każdy błąd, ale tylko wtedy, gdy **się uruchomi**.
 * Najgroźniejsza awaria wygląda inaczej: WP-Cron w WordPressie odpala się przy ruchu na stronie,
 * więc gdy ruch ustanie, gdy ktoś wpisze do `wp-config.php` `DISABLE_WP_CRON`, gdy inna wtyczka
 * przejmie harmonogram albo gdy zadanie w panelu hostingu zostanie usunięte — codzienna generacja
 * po prostu przestaje się odbywać. Nie ma błędu, nie ma e-maila, nie ma wpisu w logu. Portal
 * dalej pobiera plik, bo plik leży na miejscu; tylko ceny w nim są z zeszłego tygodnia.
 * Przy obowiązku raportowania „każdego dnia" to awaria, której nie widać gołym okiem.
 *
 * Czujka zamyka tę dziurę na trzy sposoby, w kolejności od najmniej do najbardziej potrzebnego
 * ingerowania:
 *
 * 1. **Widać w panelu** — ostrzeżenie na każdym ekranie administracyjnym, nie tylko na stronie
 *    wtyczki, bo na stronę wtyczki nikt nie wchodzi bez powodu.
 * 2. **Przychodzi e-mail** — najwyżej jeden na dobę, żeby awaria trwająca tydzień nie zasypała
 *    skrzynki siedmioma identycznymi wiadomościami.
 * 3. **Plik nadrabia się sam** — gdy portal (albo ktokolwiek) sięgnie po plik, a plik jest
 *    nieodświeżony, generujemy go w locie przed wysłaniem. Odbiorca dostaje aktualne dane nawet
 *    wtedy, gdy harmonogram nie działa od dawna. To jest siatka bezpieczeństwa, a nie zamiennik
 *    crona: e-mail i tak idzie, bo przyczynę trzeba usunąć.
 *
 * Nadrabianie jest zamykane na kłódkę (opcja ze znacznikiem czasu zapisywana PRZED generacją),
 * więc nawet seria równoległych żądań wywoła najwyżej jedną generację na kwadrans, a generacja,
 * która wysypie się w połowie, nie wpadnie w pętlę przy kolejnym żądaniu.
 */
class Jawnosc_Cen_Czujka {

	/**
	 * Po tylu godzinach bez odświeżenia plik uznajemy za nieaktualny.
	 *
	 * Codzienne zadanie chodzi raz na dobę, więc o 24 godzinach ociera się o normalny stan;
	 * 26 daje dwie godziny luzu na hosting, który odpala crona z opóźnieniem.
	 */
	const PROG_GODZIN = 26;

	/** Najkrótszy odstęp między próbami nadrobienia (sekundy). */
	const ODSTEP_NADRABIAN = 900;

	/** Najkrótszy odstęp między e-mailami o tej samej sprawie (sekundy). */
	const ODSTEP_MAILI = 86400;

	const OPCJA_NADROBIONO   = 'jawnosc_cen_czujka_nadrobiono';
	const OPCJA_POWIADOMIONO = 'jawnosc_cen_czujka_powiadomiono';

	public static function init() {
		add_action( 'admin_notices', [ __CLASS__, 'notice' ] );
		add_action( 'admin_init', [ __CLASS__, 'sprawdz_w_panelu' ] );
	}

	// -------------------- czysta logika (bez WordPressa) --------------------

	/**
	 * Ocena stanu na podstawie samych liczb — bez sięgania do bazy i do dysku.
	 *
	 * Wydzielona, żeby dała się sprawdzić testem w każdej kombinacji, w tym takiej, której
	 * na żywej instalacji nie da się wywołać na żądanie (plik sprzed tygodnia).
	 *
	 * @param int|null $mtime          czas modyfikacji pliku albo null, gdy pliku nie ma
	 * @param bool     $byla_generacja czy wtyczka kiedykolwiek wygenerowała plik
	 * @param int      $teraz          znacznik czasu „teraz"
	 * @param int      $prog_godzin    próg w godzinach
	 * @return array{nieodswiezony: bool, wiek_godzin: int|null, powod: string, szczegol: string}
	 *         `powod` to całe zdanie z podmiotem — do logu i do e-maila, gdzie stoi samo.
	 *         `szczegol` to ta sama rzecz bez podmiotu — do ostrzeżenia w panelu, które ma
	 *         już nagłówek „Plik z cenami jest nieaktualny" i nie ma go powtarzać.
	 */
	public static function stan( $mtime, $byla_generacja, $teraz, $prog_godzin = self::PROG_GODZIN ) {
		$spokoj = [ 'nieodswiezony' => false, 'wiek_godzin' => null, 'powod' => '', 'szczegol' => '' ];

		// Świeża instalacja: nie ma pliku, bo jeszcze nie było czego generować. Nie straszymy.
		if ( ! $byla_generacja && $mtime === null ) {
			return $spokoj;
		}

		// Generacja kiedyś się odbyła, a pliku nie ma — ktoś go skasował albo katalog przepadł.
		if ( $mtime === null ) {
			return [
				'nieodswiezony' => true,
				'wiek_godzin'   => null,
				'powod'         => 'pliku z cenami nie ma w katalogu, choć był już generowany',
				'szczegol'      => 'Pliku nie ma w katalogu, choć był już generowany.',
			];
		}

		$wiek = (int) floor( max( 0, $teraz - $mtime ) / 3600 );
		if ( $wiek < $prog_godzin ) {
			return [ 'nieodswiezony' => false, 'wiek_godzin' => $wiek, 'powod' => '', 'szczegol' => '' ];
		}

		return [
			'nieodswiezony' => true,
			'wiek_godzin'   => $wiek,
			'powod'         => sprintf( 'plik z cenami nie był odświeżany od %d godzin', $wiek ),
			'szczegol'      => sprintf( 'Nie był odświeżany od %d godzin.', $wiek ),
		];
	}

	// -------------------- stan na żywej instalacji --------------------

	/**
	 * Czas modyfikacji aktualnego pliku albo null, gdy pliku nie ma.
	 *
	 * @return int|null
	 */
	public static function mtime_pliku() {
		$sciezka = Jawnosc_Cen_Generator::sciezka_aktualnego();
		if ( ! file_exists( $sciezka ) ) {
			return null;
		}
		$m = filemtime( $sciezka );
		return $m ? (int) $m : null;
	}

	/**
	 * Czy wtyczka kiedykolwiek coś wygenerowała.
	 *
	 * @return bool
	 */
	public static function byla_generacja() {
		$o = get_option( 'jawnosc_cen_ostatnia_generacja', [] );
		return is_array( $o ) && ! empty( $o['czas'] );
	}

	/**
	 * @return array{nieodswiezony: bool, wiek_godzin: int|null, powod: string}
	 */
	public static function biezacy_stan() {
		return self::stan( self::mtime_pliku(), self::byla_generacja(), time() );
	}

	// -------------------- reakcje --------------------

	/**
	 * Ostrzeżenie na każdym ekranie panelu. Świadomie nie tylko na stronie wtyczki:
	 * na stronę wtyczki wchodzi się wtedy, gdy się już coś podejrzewa.
	 */
	public static function notice() {
		if ( ! current_user_can( Jawnosc_Cen_Uprawnienia::ZDOLNOSC ) ) {
			return;
		}
		// Ten sam zakres ekranów co przy komunikacie o brakach — patrz Jawnosc_Cen_Braki.
		if ( ! Jawnosc_Cen_Braki::wlasciwy_ekran() ) {
			return;
		}
		$stan = self::biezacy_stan();
		if ( ! $stan['nieodswiezony'] ) {
			return;
		}

		printf(
			'<div class="notice notice-error"><p><strong>Plik z cenami jest nieaktualny.</strong> %s '
			. 'Obowiązek dotyczy każdego dnia, a portal pobiera to, co leży na serwerze. '
			. 'Najczęstsza przyczyna: codzienne zadanie (WP-Cron) nie odpala się, bo zależy od ruchu '
			. 'na stronie — rozwiązaniem jest zadanie w panelu hostingu. '
			. '<a href="%s">Otwórz stronę raportowania</a>.</p></div>',
			esc_html( $stan['szczegol'] ),
			esc_url( Jawnosc_Cen_Admin_Page::url_strony() )
		);
	}

	/**
	 * Wejście z panelu: sam e-mail, bez generowania. Generowanie przy kliknięciu w panelu
	 * byłoby zaskoczeniem — administrator ma do tego przycisk „Wygeneruj teraz".
	 */
	public static function sprawdz_w_panelu() {
		if ( ! is_admin() || ! current_user_can( Jawnosc_Cen_Uprawnienia::ZDOLNOSC ) ) {
			return;
		}
		$stan = self::biezacy_stan();
		if ( $stan['nieodswiezony'] ) {
			self::powiadom( $stan, false );
		}
	}

	/**
	 * Wejście z publicznego adresu: jeśli plik jest nieodświeżony, generujemy go przed wysłaniem.
	 *
	 * Tu akurat generowanie jest na miejscu — to żądanie portalu albo przeglądarki po dane,
	 * a lepiej odpowiedzieć wolniej i prawdą niż szybko i ceną z zeszłego tygodnia.
	 *
	 * @return bool czy plik został nadrobiony
	 */
	public static function nadrob() {
		$stan = self::biezacy_stan();
		if ( ! $stan['nieodswiezony'] ) {
			return false;
		}

		$ostatnia_proba = (int) get_option( self::OPCJA_NADROBIONO, 0 );
		if ( $ostatnia_proba && ( time() - $ostatnia_proba ) < self::ODSTEP_NADRABIAN ) {
			return false; // próbowaliśmy niedawno — nie zarzynamy serwera przy każdym żądaniu
		}

		// Kłódka ZAWSZE przed generacją: gdyby generacja się wysypała, kolejne żądanie nie
		// wpadnie w pętlę prób.
		update_option( self::OPCJA_NADROBIONO, time(), false );

		// Kiedy ostatnio wysłaliśmy e-mail — odczytane PRZED generacją, bo udana generacja
		// zeruje ten znacznik przez zapomnij(). Bez tego limit „jeden e-mail na dobę"
		// nigdy by na tej ścieżce nie zadziałał.
		$ostatni_mail = (int) get_option( self::OPCJA_POWIADOMIONO, 0 );

		Jawnosc_Cen_Log::zapisz( sprintf(
			'Czujka: %s. Generuję plik przy żądaniu z zewnątrz.',
			$stan['powod']
		) );

		try {
			Jawnosc_Cen_Generator::generuj();
			$udane = true;
		} catch ( \Throwable $e ) {
			Jawnosc_Cen_Log::zapisz( 'Czujka: nadrobienie nie powiodło się — ' . $e->getMessage() );
			$udane = false;
		}

		self::powiadom( $stan, $udane, $ostatni_mail );
		return $udane;
	}

	/**
	 * E-mail o nieodświeżonym pliku — najwyżej jeden na dobę.
	 *
	 * @param array    $stan     wynik stan()
	 * @param bool     $nadrobil czy plik udało się przy tej okazji wygenerować
	 * @param int|null $ostatni  znacznik ostatniego e-maila; null = odczytaj z opcji
	 */
	protected static function powiadom( array $stan, $nadrobil, $ostatni = null ) {
		if ( $ostatni === null ) {
			$ostatni = (int) get_option( self::OPCJA_POWIADOMIONO, 0 );
		}
		if ( $ostatni && ( time() - $ostatni ) < self::ODSTEP_MAILI ) {
			return;
		}
		update_option( self::OPCJA_POWIADOMIONO, time(), false );

		$naglowek = $nadrobil
			? sprintf(
				'Plik z cenami był nieaktualny (%s). Został wygenerowany przy żądaniu z zewnątrz, '
				. 'więc dane są już aktualne — ale codzienne zadanie nie działa i trzeba to naprawić. '
				. 'Najpewniejsze rozwiązanie: zadanie w panelu hostingu wywołujące wp-cron.php '
				. '(opis w instrukcji technicznej wtyczki).',
				$stan['powod']
			)
			: sprintf(
				'Plik z cenami jest nieaktualny: %s. Codzienne zadanie się nie odpala, a próba '
				. 'wygenerowania pliku teraz również się nie udała. Zajrzyj na stronę raportowania '
				. 'w panelu — tam jest powód i log.',
				$stan['powod']
			);

		Jawnosc_Cen_Generator::wyslij_mail( $naglowek, [], [] );
	}

	/**
	 * Po udanej generacji czujka zapomina, że już powiadamiała — żeby następna awaria
	 * odezwała się od razu, a nie po upływie doby od poprzedniego e-maila.
	 *
	 * ⚠ Kłódki nadrabiania (OPCJA_NADROBIONO) tu świadomie NIE zdejmujemy. Ona ogranicza
	 * częstość **prób**, a nie częstość niepowodzeń: gdyby udana generacja ją zdejmowała,
	 * zniknęłaby ochrona przed serią generacji wywołanych serią żądań z zewnątrz. Kłódka
	 * wygasa sama po ODSTEP_NADRABIAN i nikomu nie szkodzi, bo świeży plik i tak zatrzymuje
	 * czujkę wcześniej.
	 */
	public static function zapomnij() {
		delete_option( self::OPCJA_POWIADOMIONO );
	}
}
