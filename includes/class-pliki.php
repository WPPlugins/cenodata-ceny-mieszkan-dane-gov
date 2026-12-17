<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Bezpieczny zapis pliku, który ktoś może właśnie pobierać.
 *
 * Plik z cenami leży pod stałym adresem i portal pobiera go codziennie, o porze, której nie
 * znamy. Zapis wprost do tego pliku ma dwie wady:
 *
 *   - w trakcie zapisu plik jest niekompletny, a pobierający dostaje obcięte dane;
 *   - gdy proces padnie w połowie (limit czasu, limit pamięci, błąd krytyczny), zostaje
 *     uszkodzony plik, który z zewnątrz wygląda na poprawny.
 *
 * Dlatego zapisujemy obok, do pliku tymczasowego w tym samym katalogu, i dopiero gotowy plik
 * podmieniamy. Na Linuksie — czyli na typowym hostingu — podmiana jest niepodzielna: pobierający
 * widzi albo stary plik w całości, albo nowy w całości, nigdy połowy.
 *
 * Na Windowsie podmiana potrafi się nie udać, gdy plik jest akurat otwarty do odczytu, więc
 * ponawiamy ją kilka razy, a w ostateczności kopiujemy treść. Kopiowanie nie jest niepodzielne,
 * ale i tak jest lepsze niż zostawienie pliku obciętego.
 */
class Jawnosc_Cen_Pliki {

	/** Ile razy ponawiać podmianę, zanim sięgniemy po wariant awaryjny. */
	const PROB_PODMIANY = 3;

	/** Przerwa między próbami, w mikrosekundach. */
	const PRZERWA = 100000;

	/**
	 * Usuwa plik funkcją WordPressa, jeżeli jest dostępna.
	 *
	 * `wp_delete_file()` przepuszcza usunięcie przez filtr, więc wtyczki kopii zapasowych
	 * i podobne widzą operację. Poza WordPressem — w testach jednostkowych — wracamy do unlink().
	 *
	 * @param string $sciezka
	 */
	public static function usun( $sciezka ) {
		if ( function_exists( 'wp_delete_file' ) ) {
			wp_delete_file( $sciezka );
			return;
		}
		@unlink( $sciezka ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- poza WordPressem nie ma wp_delete_file()
	}

	/**
	 * Ścieżka pliku tymczasowego — zawsze w tym samym katalogu co cel, żeby podmiana
	 * odbywała się w obrębie jednego systemu plików.
	 *
	 * @param string $cel
	 * @return string
	 */
	public static function tymczasowa( $cel ) {
		return $cel . '.' . getmypid() . '-' . substr( md5( uniqid( '', true ) ), 0, 8 ) . '.tmp';
	}

	/**
	 * Podmienia plik docelowy gotowym plikiem tymczasowym.
	 *
	 * @param string $tymczasowy
	 * @param string $cel
	 * @return bool
	 */
	public static function podmien( $tymczasowy, $cel ) {
		if ( ! file_exists( $tymczasowy ) ) {
			return false;
		}
		for ( $proba = 0; $proba < self::PROB_PODMIANY; $proba++ ) {
			if ( @rename( $tymczasowy, $cel ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- WP_Filesystem::move() nie jest niepodzielne, a o to tu chodzi
				return true;
			}
			usleep( self::PRZERWA );
		}
		// Wariant awaryjny: kopiujemy treść na miejsce. Krótka chwila niekompletnego pliku
		// jest mniejszym złem niż brak nowych danych.
		if ( @copy( $tymczasowy, $cel ) ) {
			self::usun( $tymczasowy );
			if ( class_exists( 'Jawnosc_Cen_Log' ) ) {
				Jawnosc_Cen_Log::zapisz( sprintf(
					'UWAGA: nie udało się podmienić pliku %s w sposób niepodzielny — treść skopiowano. '
					. 'Zdarza się na Windowsie, gdy plik jest akurat pobierany.',
					basename( $cel )
				) );
			}
			return true;
		}
		self::usun( $tymczasowy );
		return false;
	}

	/**
	 * Zapisuje treść do pliku, podmieniając go dopiero po zapisaniu całości.
	 *
	 * @param string $cel
	 * @param string $tresc
	 * @return bool
	 */
	public static function zapisz( $cel, $tresc ) {
		$tymczasowy = self::tymczasowa( $cel );
		if ( file_put_contents( $tymczasowy, $tresc ) === false ) {
			self::usun( $tymczasowy );
			return false;
		}
		return self::podmien( $tymczasowy, $cel );
	}

	/**
	 * Sprząta pliki tymczasowe, które zostały po przerwanej generacji.
	 * Wywoływane przed zapisem, żeby nie zbierały się bez końca.
	 *
	 * @param string $katalog
	 * @param int    $starsze_niz_sekund
	 * @return int ile usunięto
	 */
	public static function posprzataj( $katalog, $starsze_niz_sekund = 3600 ) {
		$usunieto = 0;
		foreach ( glob( trailingslashit( $katalog ) . '*.tmp' ) ?: [] as $plik ) {
			if ( time() - (int) @filemtime( $plik ) > $starsze_niz_sekund ) {
				self::usun( $plik );
				if ( ! file_exists( $plik ) ) {
					$usunieto++;
				}
			}
		}
		return $usunieto;
	}
}
