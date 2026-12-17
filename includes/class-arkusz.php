<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Wczytanie arkusza z pliku: CSV i XLSX sprowadzone do jednej tablicy wierszy.
 *
 * Klient trzyma cennik w Excelu i stamtąd go wysyła. „Zapisz jako CSV" w polskim Excelu
 * daje plik, który dla czytnika pisanego na skróty jest nie do odczytania: średnik zamiast
 * przecinka, Windows-1250 zamiast UTF-8, czasem BOM. Dlatego czytnik rozpoznaje separator
 * i kodowanie sam, a XLSX czyta wprost, żeby nie kazać nikomu niczego konwertować.
 *
 * Klasa celowo nie wie nic o cenach ani o polach wtyczki — oddaje surowe komórki.
 * Co z nich wynika, rozstrzyga {@see Jawnosc_Cen_Import}.
 */
class Jawnosc_Cen_Arkusz {

	/** Więcej wierszy niż to i tak nie zmieści się rozsądnie w podglądzie przed zapisem. */
	const MAX_WIERSZY = 5000;

	/**
	 * Szersze arkusze pomijamy po stronie kolumn.
	 *
	 * Nie jest to wygoda, a ograniczenie zużycia pamięci: adres komórki w XLSX podaje kolumnę
	 * literą, więc jedna komórka w kolumnie „XFD" każe odtworzyć wiersz o 16 384 pozycjach.
	 * Przy pięciu tysiącach wierszy to dziesiątki milionów elementów z pliku, który na ekranie
	 * wygląda na pusty. Cennika o 256 kolumnach nie ma, a 48 to cały załącznik.
	 */
	const MAX_KOLUMN = 256;

	/**
	 * @param string $tresc    Zawartość pliku (bajty, nie ścieżka).
	 * @param string $nazwa    Nazwa pliku — po rozszerzeniu poznajemy format.
	 * @return array{naglowki: string[], wiersze: array[], format: string, uwagi: string[]}
	 * @throws RuntimeException gdy pliku nie da się odczytać albo nie ma w nim danych.
	 */
	public static function wczytaj( $tresc, $nazwa ) {
		$rozszerzenie = strtolower( (string) pathinfo( $nazwa, PATHINFO_EXTENSION ) );

		if ( $rozszerzenie === 'xlsx' || $rozszerzenie === 'xlsm' ) {
			$surowe = self::z_xlsx( $tresc );
			$format = 'xlsx';
			$uwagi  = [];
		} elseif ( in_array( $rozszerzenie, [ 'csv', 'txt', 'tsv' ], true ) ) {
			[ $surowe, $uwagi ] = self::z_csv( $tresc );
			$format = 'csv';
		} elseif ( $rozszerzenie === 'xls' ) {
			throw new RuntimeException(
				'Stary format XLS nie jest obsługiwany. Otwórz plik w Excelu i zapisz jako XLSX albo CSV.'
			);
		} else {
			// W komunikacie pokazujemy rozszerzenie z nazwy przesłanego pliku, czyli dane
			// od użytkownika. Nie escapujemy ich tutaj, bo ekran pokazujący ten komunikat
			// robi to u siebie — podwójne escapowanie zamieniłoby cudzysłowy na encje
			// i komunikat wyglądałby na uszkodzony. Zamiast tego przycinamy wartość do
			// znaków, które nie są groźne w żadnym kontekście: ani w HTML-u, ani w logu.
			$do_pokazania = substr( (string) preg_replace( '/[^a-z0-9]/i', '', (string) $rozszerzenie ), 0, 10 );
			throw new RuntimeException(
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- wartość przycięta wyżej do [a-z0-9]; escapowanie robi ekran, który ten komunikat wypisuje
				'Nieznane rozszerzenie pliku: „' . $do_pokazania . '". Wczytywane są pliki CSV i XLSX.'
			);
		}

		return self::uporzadkuj( $surowe, $format, $uwagi );
	}

	/**
	 * Pierwszy niepusty wiersz to nagłówek; reszta to dane. Wiersze krótsze od nagłówka
	 * dopełniamy pustymi komórkami, żeby dalszy kod mógł sięgać po indeks kolumny bez sprawdzania.
	 *
	 * @param array[]  $surowe
	 * @param string   $format
	 * @param string[] $uwagi
	 * @return array{naglowki: string[], wiersze: array[], format: string, uwagi: string[]}
	 */
	protected static function uporzadkuj( array $surowe, $format, array $uwagi ) {
		$naglowki = null;
		$wiersze  = [];
		$numer    = 0;

		foreach ( $surowe as $wiersz ) {
			$numer++;
			$wiersz = array_map( static function ( $v ) {
				// Twarda spacja z Excela i spacje po bokach psują i dopasowanie nagłówków,
				// i liczby — zdejmujemy je raz, tutaj.
				return trim( str_replace( [ "\xC2\xA0", "\xEF\xBB\xBF" ], ' ', (string) $v ) );
			}, (array) $wiersz );

			if ( implode( '', $wiersz ) === '' ) {
				continue; // pusty wiersz — także ten na końcu pliku
			}

			if ( $naglowki === null ) {
				$naglowki = $wiersz;
				continue;
			}

			$wiersze[] = [ 'numer' => $numer, 'komorki' => $wiersz ];

			if ( count( $wiersze ) >= self::MAX_WIERSZY ) {
				$uwagi[] = sprintf(
					'Plik ma więcej niż %d wierszy — wczytane zostały pierwsze %d.',
					self::MAX_WIERSZY,
					self::MAX_WIERSZY
				);
				break;
			}
		}

		if ( $naglowki === null ) {
			throw new RuntimeException( 'Plik jest pusty — nie ma w nim nawet wiersza nagłówka.' );
		}
		if ( ! $wiersze ) {
			throw new RuntimeException( 'Plik ma nagłówek, ale ani jednego wiersza z danymi.' );
		}

		$ile = count( $naglowki );
		foreach ( $wiersze as &$w ) {
			$w['komorki'] = array_slice( array_pad( $w['komorki'], $ile, '' ), 0, $ile );
		}
		unset( $w );

		return [ 'naglowki' => $naglowki, 'wiersze' => $wiersze, 'format' => $format, 'uwagi' => $uwagi ];
	}

	// -------------------- CSV --------------------

	/**
	 * @param string $tresc
	 * @return array{0: array[], 1: string[]}
	 */
	protected static function z_csv( $tresc ) {
		$uwagi = [];

		// BOM zdejmujemy zawsze: zostawiony, wchodzi w pierwszy nagłówek i psuje dopasowanie.
		if ( strncmp( $tresc, "\xEF\xBB\xBF", 3 ) === 0 ) {
			$tresc = substr( $tresc, 3 );
		}

		if ( ! self::czy_utf8( $tresc ) ) {
			$przed = $tresc;
			$tresc = self::na_utf8( $tresc );
			if ( $tresc !== $przed ) {
				$uwagi[] = 'Plik nie był w UTF-8 — przeczytany jako Windows-1250 (tak zapisuje Excel).';
			}
		}

		$separator = self::separator( $tresc );

		// Trzy operacje niżej idą na `php://temp`, czyli strumień w pamięci, a nie na plik
		// w systemie plików. WP_Filesystem nie ma do tego odpowiednika — jego API operuje
		// na ścieżkach — więc nie ma tu czego zamienić. Bufor jest potrzebny, bo `fgetcsv`
		// wymaga uchwytu, a tylko ono poprawnie czyta wartość w cudzysłowie z końcem linii
		// w środku; `str_getcsv` po liniach rozsypuje taki wiersz.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- strumień w pamięci (php://temp), nie plik; WP_Filesystem nie ma odpowiednika
		$uchwyt = fopen( 'php://temp', 'r+' );
		if ( ! $uchwyt ) {
			throw new RuntimeException( 'Nie udało się otworzyć bufora na zawartość pliku.' );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- zapis do strumienia w pamięci otwartego wyżej
		fwrite( $uchwyt, $tresc );
		rewind( $uchwyt );

		$surowe = [];
		// fgetcsv, a nie str_getcsv po liniach — inaczej rozsypuje się wartość w cudzysłowie,
		// w której jest znak końca linii (np. adres w dwóch liniach).
		//
		// Piąty argument (znak ucieczki) celowo pusty. Domyślny backslash to pułapka: komórka
		// kończąca się na „\" zjada następny cudzysłów i od tego miejsca cały wiersz rozsypuje
		// się po cichu — bez błędu, z przesuniętymi kolumnami, czyli z ceną wpisaną w nie to
		// pole. Puste znaczy zachowanie zgodne z RFC 4180, takie samo, jakiego trzyma się Excel
		// i jakim zapisujemy wzór cennika. (W PHP 8.4 domyślny backslash jest zresztą wycofywany.)
		while ( ( $wiersz = fgetcsv( $uchwyt, 0, $separator, '"', '' ) ) !== false ) {
			if ( $wiersz === [ null ] ) {
				continue;
			}
			$surowe[] = $wiersz;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- zamknięcie strumienia w pamięci otwartego wyżej
		fclose( $uchwyt );

		return [ $surowe, $uwagi ];
	}

	/**
	 * Separatora nie zgadujemy po kraju ani po ustawieniach serwera, tylko liczymy wystąpienia
	 * w pierwszym niepustym wierszu. Polski Excel daje średnik, angielski przecinek.
	 *
	 * @param string $tresc
	 * @return string
	 */
	public static function separator( $tresc ) {
		$linia = '';
		foreach ( preg_split( '/\r\n|\r|\n/', $tresc ) as $kandydat ) {
			if ( trim( $kandydat ) !== '' ) {
				$linia = $kandydat;
				break;
			}
		}

		$ile = [
			';'    => substr_count( $linia, ';' ),
			','    => substr_count( $linia, ',' ),
			"\t"   => substr_count( $linia, "\t" ),
			'|'    => substr_count( $linia, '|' ),
		];
		arsort( $ile );
		$najczestszy = key( $ile );

		return $ile[ $najczestszy ] > 0 ? $najczestszy : ';';
	}

	/**
	 * @param string $tresc
	 * @return bool
	 */
	protected static function czy_utf8( $tresc ) {
		if ( function_exists( 'mb_check_encoding' ) ) {
			return mb_check_encoding( $tresc, 'UTF-8' );
		}
		return (bool) preg_match( '//u', $tresc );
	}

	/**
	 * @param string $tresc
	 * @return string
	 */
	protected static function na_utf8( $tresc ) {
		// Kodowanie nazywa się tu „CP1250", nie „Windows-1250": tej drugiej nazwy mbstring nie zna
		// i w PHP 8 rzuca ValueError zamiast zwrócić false. iconv rozumie obie, więc idzie pierwszy.
		if ( function_exists( 'iconv' ) ) {
			$wynik = @iconv( 'CP1250', 'UTF-8//IGNORE', $tresc );
			if ( is_string( $wynik ) && $wynik !== '' ) {
				return $wynik;
			}
		}
		if ( function_exists( 'mb_convert_encoding' ) ) {
			try {
				return (string) mb_convert_encoding( $tresc, 'UTF-8', 'CP1250' );
			} catch ( \Throwable $e ) {
				// Instalacja bez tego kodowania — lepiej oddać plik bez zmian niż przerwać import.
				return $tresc;
			}
		}
		return $tresc;
	}

	// -------------------- XLSX --------------------

	/**
	 * Czytamy sam arkusz, bez biblioteki — tak samo jak piszemy XLSX bez biblioteki.
	 * Interesują nas wyłącznie wartości komórek: formatów, scaleń i formuł nie ruszamy
	 * (formuła ma w pliku zapisany ostatni wynik i on właśnie jest czytany).
	 *
	 * @param string $tresc
	 * @return array[]
	 */
	protected static function z_xlsx( $tresc ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			throw new RuntimeException(
				'Do czytania plików XLSX potrzebne jest rozszerzenie PHP „zip". '
				. 'Bez niego zapisz cennik jako CSV.'
			);
		}

		$plik = wp_tempnam( 'jawnosc-cen-import' );
		if ( ! $plik || file_put_contents( $plik, $tresc ) === false ) {
			throw new RuntimeException( 'Nie udało się zapisać pliku tymczasowego do odczytu arkusza.' );
		}

		$zip = new ZipArchive();
		if ( $zip->open( $plik ) !== true ) {
			Jawnosc_Cen_Pliki::usun( $plik );
			throw new RuntimeException( 'Plik nie jest poprawnym arkuszem XLSX (nie da się go rozpakować).' );
		}

		try {
			$teksty  = self::xlsx_teksty( $zip );
			$arkusz  = self::xlsx_pierwszy_arkusz( $zip );
			$surowe  = self::xlsx_wiersze( $arkusz, $teksty );
		} finally {
			$zip->close();
			Jawnosc_Cen_Pliki::usun( $plik );
		}

		return $surowe;
	}

	/**
	 * @param ZipArchive $zip
	 * @return string[]
	 */
	protected static function xlsx_teksty( ZipArchive $zip ) {
		$xml = $zip->getFromName( 'xl/sharedStrings.xml' );
		if ( $xml === false || $xml === '' ) {
			return [];
		}

		$dokument = self::xml( $xml );
		$teksty   = [];
		foreach ( $dokument->si as $si ) {
			// Tekst bywa pocięty na kawałki <r><t>, gdy część znaków ma inny format.
			$teksty[] = count( $si->r )
				? implode( '', array_map( 'strval', (array) $si->xpath( './/*[local-name()="t"]' ) ) )
				: (string) $si->t;
		}
		return $teksty;
	}

	/**
	 * @param ZipArchive $zip
	 * @return string
	 */
	protected static function xlsx_pierwszy_arkusz( ZipArchive $zip ) {
		$xml = $zip->getFromName( 'xl/worksheets/sheet1.xml' );
		if ( $xml !== false && $xml !== '' ) {
			return $xml;
		}

		// Nie każdy program nazywa pierwszy arkusz „sheet1" — bierzemy pierwszy, jaki jest.
		for ( $i = 0; $i < $zip->numFiles; $i++ ) {
			$nazwa = $zip->getNameIndex( $i );
			if ( strpos( $nazwa, 'xl/worksheets/' ) === 0 && substr( $nazwa, -4 ) === '.xml' ) {
				return (string) $zip->getFromIndex( $i );
			}
		}

		throw new RuntimeException( 'W pliku XLSX nie ma żadnego arkusza.' );
	}

	/**
	 * @param string   $xml
	 * @param string[] $teksty
	 * @return array[]
	 */
	protected static function xlsx_wiersze( $xml, array $teksty ) {
		$dokument = self::xml( $xml );
		$surowe   = [];

		foreach ( $dokument->sheetData->row as $row ) {
			// Arkusz zapisany przez Excela pomija wiersze bez treści: wiersz 5. może być trzecim
			// elementem w pliku. Bez odtworzenia pustych numer w komunikacie („wiersz 5 odrzucony")
			// wskazywałby inną linię niż ta, którą klient ma przed oczami w Excelu — a po takiej
			// podpowiedzi szuka się błędu w złym miejscu. Puste wiersze i tak wypadają dalej.
			$numer_wiersza = (int) $row['r'];
			if ( $numer_wiersza > 0 && $numer_wiersza - 1 <= count( $surowe ) + self::MAX_WIERSZY ) {
				while ( count( $surowe ) < $numer_wiersza - 1 ) {
					$surowe[] = [];
				}
			}
			if ( count( $surowe ) > self::MAX_WIERSZY * 2 ) {
				break;
			}

			$wiersz = [];
			foreach ( $row->c as $c ) {
				// Atrybut „r" jest w arkuszach Excela zawsze, ale formalnie jest opcjonalny —
				// wtedy komórka stoi po prostu za poprzednią. Dlatego brak adresu liczymy
				// z pozycji, a nie wrzucamy do kolumny zerowej, gdzie nadpisałby identyfikator.
				$adres   = (string) $c['r'];
				$kolumna = $adres !== ''
					? self::numer_kolumny( $adres )
					: ( $wiersz ? max( array_keys( $wiersz ) ) + 1 : 0 );

				if ( $kolumna < 0 || $kolumna >= self::MAX_KOLUMN ) {
					continue;
				}

				$typ = (string) $c['t'];

				if ( $typ === 'inlineStr' ) {
					$wartosc = (string) $c->is->t;
				} elseif ( $typ === 's' ) {
					$wartosc = $teksty[ (int) $c->v ] ?? '';
				} else {
					$wartosc = (string) $c->v;
				}

				// Komórki puste w środku wiersza nie mają własnego elementu, a mimo to
				// przesuwają kolejne o jedną pozycję — stąd indeksowanie po literze kolumny.
				$wiersz[ $kolumna ] = $wartosc;
			}

			if ( ! $wiersz ) {
				$surowe[] = [];
				continue;
			}

			$surowe[] = array_values( array_replace( array_fill( 0, max( array_keys( $wiersz ) ) + 1, '' ), $wiersz ) );
		}

		return $surowe;
	}

	/**
	 * „C" → 2, „AB" → 27. Numer liczony od zera, bo tak indeksowane są kolumny nagłówka.
	 *
	 * @param string $adres np. „AB12"
	 * @return int
	 */
	public static function numer_kolumny( $adres ) {
		if ( ! preg_match( '/^([A-Z]+)/i', (string) $adres, $m ) ) {
			return 0;
		}
		$litery = strtoupper( $m[1] );
		$numer  = 0;
		$dlugosc = strlen( $litery );
		for ( $i = 0; $i < $dlugosc; $i++ ) {
			$numer = $numer * 26 + ( ord( $litery[ $i ] ) - 64 );
		}
		return $numer - 1;
	}

	/**
	 * @param string $xml
	 * @return SimpleXMLElement
	 */
	protected static function xml( $xml ) {
		$poprzednie = libxml_use_internal_errors( true );
		// LIBXML_NONET odcina pobieranie czegokolwiek z sieci przy parsowaniu. Celowo NIE ma tu
		// LIBXML_NOENT: ta flaga nie wyłącza encji, tylko je podstawia, czyli robi dokładnie to,
		// czego przy pliku od klienta nie chcemy. Bez niej encje zostają nierozwinięte.
		$dokument = simplexml_load_string( $xml, 'SimpleXMLElement', LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $poprzednie );

		if ( ! $dokument ) {
			throw new RuntimeException( 'Arkusza w pliku XLSX nie da się odczytać — uszkodzony XML.' );
		}
		return $dokument;
	}
}
