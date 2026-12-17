<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Uprawnienia wtyczki: własna zdolność, własna rola i własna mapa uprawnień typów treści.
 *
 * Do wersji 1.1.0 wszystko stało na `manage_options`, a typy treści dziedziczyły uprawnienia
 * wpisów (`capability_type => 'post'`). Wychodziła z tego niespójność: do ekranów wtyczki
 * wchodził wyłącznie administrator, a same inwestycje i lokale mógł edytować każdy redaktor,
 * bo widział je przez zwykłe ekrany edycji wpisów.
 *
 * Teraz jedno i drugie stoi na `jawnosc_cen_zarzadzaj` i na własnych uprawnieniach typów.
 * Dzięki temu konto do wpisywania cen nie musi być kontem administratora strony: obsługa
 * cennika u dewelopera nie potrzebuje wtyczek, motywu, użytkowników ani ustawień witryny.
 * To jest jednocześnie jedyny sposób, żeby pokazać komuś panel bez oddawania mu całej strony —
 * ukrycie pozycji w menu nie odbiera uprawnień, odbiera tylko link.
 */
class Jawnosc_Cen_Uprawnienia {

	/** Zdolność wymagana na wszystkich ekranach wtyczki. */
	const ZDOLNOSC = 'jawnosc_cen_zarzadzaj';

	/** Rola dla kogoś, kto ma wpisywać ceny i nic więcej. */
	const ROLA      = 'jawnosc_cen_obsluga';
	const NAZWA_ROLI = 'Obsługa cennika';

	/**
	 * Numer podbijany przy KAŻDEJ zmianie listy uprawnień niżej.
	 *
	 * Hak aktywacji nie odpala się przy podmianie plików wtyczki, więc instalacje założone
	 * wcześniej dostają uprawnienia dopiero przy pierwszym wejściu do panelu — tak samo jak
	 * .htaccess w `Jawnosc_Cen_Plugin::zadbaj_o_htaccess()`.
	 */
	const WERSJA       = 2;
	const OPCJA_WERSJI = 'jawnosc_cen_wersja_uprawnien';

	/** Para [pojedyncza, mnoga] do `capability_type` inwestycji. */
	public static function typ_inwestycji() {
		return [ 'jawcen_inwestycja', 'jawcen_inwestycje' ];
	}

	/** Para [pojedyncza, mnoga] do `capability_type` lokalu. */
	public static function typ_lokalu() {
		return [ 'jawcen_lokal', 'jawcen_lokale' ];
	}

	/**
	 * Uprawnienia podstawowe jednego typu treści.
	 *
	 * WordPress buduje je z formy mnogiej, a uprawnienia pojedyncze (`edit_jawcen_lokal`) wylicza
	 * sam przez `map_meta_cap`, więc nadawać ich nie trzeba i nie wolno.
	 *
	 * @param array $typ Para [pojedyncza, mnoga].
	 * @return string[]
	 */
	public static function zdolnosci_typu( array $typ ) {
		$mnoga = $typ[1];

		return [
			'edit_' . $mnoga,
			'edit_others_' . $mnoga,
			'edit_private_' . $mnoga,
			'edit_published_' . $mnoga,
			'publish_' . $mnoga,
			'read_private_' . $mnoga,
			'delete_' . $mnoga,
			'delete_others_' . $mnoga,
			'delete_private_' . $mnoga,
			'delete_published_' . $mnoga,
		];
	}

	/**
	 * Wszystko, co wtyczka wprowadza: własna zdolność plus uprawnienia obu typów treści.
	 *
	 * @return string[]
	 */
	public static function zdolnosci_pelne() {
		return array_merge(
			[ self::ZDOLNOSC ],
			self::zdolnosci_typu( self::typ_inwestycji() ),
			self::zdolnosci_typu( self::typ_lokalu() )
		);
	}

	public static function init() {
		// ⚠ `init`, nie `admin_init`, i to jest sprawdzone na działającej instalacji.
		//
		// WordPress odmawia dostępu do podstrony wtyczki **przed** `admin_init`: jeśli zdolności
		// jeszcze nie ma, żądanie ekranu wtyczki kończy się kodem 403, a hak samonaprawy nie
		// dostaje nawet szansy się wykonać. Czyli przy aktualizacji plików przez FTP pierwsze
		// kliknięcie w menu wtyczki dawało błąd dostępu i uprawnienia dokładały się dopiero po
		// wejściu na inny ekran panelu. `init` wykonuje się w czasie wczytywania WordPressa,
		// jeszcze przed tym sprawdzeniem.
		add_action( 'init', [ __CLASS__, 'zadbaj' ] );
	}

	/** Dokłada uprawnienia, jeśli instalacja ma starszą wersję listy. */
	public static function zadbaj() {
		if ( ! is_admin() ) {
			return; // na froncie nie ma czego naprawiać i nie ma po co pisać do bazy
		}
		if ( (int) get_option( self::OPCJA_WERSJI, 0 ) === self::WERSJA ) {
			return;
		}
		self::nadaj();
	}

	/**
	 * Nadaje uprawnienia administratorowi i zakłada rolę do obsługi cennika.
	 *
	 * Istniejącej roli nie tworzymy od zera — dokładamy jej brakujące uprawnienia. Inaczej
	 * zniknęłoby to, co administrator strony sam jej wcześniej dołożył.
	 */
	public static function nadaj() {
		$zdolnosci = self::zdolnosci_pelne();

		$admin = get_role( 'administrator' );
		if ( $admin ) {
			foreach ( $zdolnosci as $zdolnosc ) {
				$admin->add_cap( $zdolnosc );
			}
		}

		$rola = get_role( self::ROLA );
		if ( $rola ) {
			$rola->add_cap( 'read' );
			foreach ( $zdolnosci as $zdolnosc ) {
				$rola->add_cap( $zdolnosc );
			}
		} else {
			$mapa = [ 'read' => true ];
			foreach ( $zdolnosci as $zdolnosc ) {
				$mapa[ $zdolnosc ] = true;
			}
			add_role( self::ROLA, self::NAZWA_ROLI, $mapa );
		}

		update_option( self::OPCJA_WERSJI, self::WERSJA );

		// Uprawnienia zalogowanego użytkownika są policzone z roli wcześniej w tym żądaniu,
		// więc bez przeliczenia dopiero co nadana zdolność zadziałałaby od następnego kliknięcia.
		if ( function_exists( 'wp_get_current_user' ) ) {
			$uzytkownik = wp_get_current_user();
			if ( $uzytkownik && $uzytkownik->exists() ) {
				$uzytkownik->get_role_caps();
			}
		}

		if ( class_exists( 'Jawnosc_Cen_Log' ) ) {
			Jawnosc_Cen_Log::zapisz(
				'Nadano uprawnienia wtyczki (wersja listy ' . self::WERSJA . '). '
				. 'Dostęp do panelu mają teraz administrator i rola „' . self::NAZWA_ROLI . '”. '
				. 'Redaktor strony nie widzi już inwestycji ani lokali — jeśli ktoś wpisywał ceny '
				. 'z konta redaktora, trzeba mu nadać tę rolę.'
			);
		}
	}

	/**
	 * Zabiera to, co wtyczka wprowadziła. Do użycia przy odinstalowaniu, nie przy wyłączeniu:
	 * wyłączenie jest tymczasowe i nie powód, żeby komuś odbierać konto.
	 */
	public static function usun() {
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			foreach ( self::zdolnosci_pelne() as $zdolnosc ) {
				$admin->remove_cap( $zdolnosc );
			}
		}
		remove_role( self::ROLA );
		delete_option( self::OPCJA_WERSJI );
	}
}
