<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Walidacja rekordów przed zapisem pliku.
 *
 * Sprawdza to, co da się sprawdzić bez zgadywania: pola wymagane, zależności pól warunkowych
 * wprost opisane w załączniku, formaty (kod pocztowy NN-NNN, NIP jako 10 cyfr, data i czas
 * RRRR-MM-DD GG:MM:SS, kwoty, współrzędne), zamkniętą listę wartości rodzaju nieruchomości
 * oraz unikalność i stałość identyfikatorów.
 *
 * Błąd dyskwalifikuje rekord. Ostrzeżenie nie blokuje pliku, ale trafia do logu i do e-maila —
 * dotyczy spraw, których rozporządzenie nie rozstrzyga, a które najczęściej są pomyłką
 * (zamienione współrzędne, cena lokalu niebędąca iloczynem, puste pole warunkowe ulicy).
 *
 * Klasa nie sięga do WordPressa, więc daje się testować bez środowiska WP.
 */
class Jawnosc_Cen_Walidator {

	/** Przybliżone granice Polski — służą tylko do ostrzeżenia o zamienionych współrzędnych. */
	const POLSKA_DLUGOSC_MIN = 14.0;
	const POLSKA_DLUGOSC_MAX = 24.2;
	const POLSKA_SZEROKOSC_MIN = 49.0;
	const POLSKA_SZEROKOSC_MAX = 54.9;

	/**
	 * Zależności pól warunkowych: pole wyzwalające → pola, które wtedy trzeba podać.
	 *
	 * @return array[]
	 */
	protected static function zaleznosci() {
		return [
			[
				'grupa'     => 'F',
				'wyzwalacz' => 'pom_rodzaj',
				'zalezne'   => [ 'pom_identyfikator', 'pom_cena', 'pom_cena_od', 'pom_lokal_identyfikator' ],
			],
			[
				'grupa'     => 'G',
				'wyzwalacz' => 'prawo_wyszczegolnienie',
				'zalezne'   => [ 'prawo_wartosc', 'prawo_wartosc_od', 'prawo_lokal_identyfikator' ],
			],
			[
				'grupa'     => 'H',
				'wyzwalacz' => 'swiadczenie_rodzaj',
				'zalezne'   => [ 'swiadczenie_wartosc', 'swiadczenie_wartosc_od', 'swiadczenie_lokal_identyfikator' ],
			],
		];
	}

	/**
	 * @param array[] $rekordy
	 * @param array[] $konteksty
	 * @return array{bledy: array, ostrzezenia: array, globalne_bledy: string[], globalne_ostrzezenia: string[]}
	 */
	public static function sprawdz( array $rekordy, array $konteksty = [] ) {
		$wynik = [
			'bledy'                => [],
			'ostrzezenia'          => [],
			'globalne_bledy'       => [],
			'globalne_ostrzezenia' => [],
		];

		if ( empty( $rekordy ) ) {
			$wynik['globalne_bledy'][] = 'Brak jakichkolwiek danych do zaraportowania: '
				. 'nie ma ani jednej inwestycji z opublikowanym i włączonym do raportowania lokalem.';
			return $wynik;
		}

		foreach ( $rekordy as $i => $rekord ) {
			$kontekst = $konteksty[ $i ] ?? [];
			$bledy       = [];
			$ostrzezenia = [];

			self::sprawdz_pola( $rekord, $bledy, $ostrzezenia );
			self::sprawdz_zaleznosci( $rekord, $bledy );
			self::sprawdz_iloczyn( $rekord, $kontekst, $ostrzezenia );

			if ( $bledy ) {
				$wynik['bledy'][ $i ] = $bledy;
			}
			if ( $ostrzezenia ) {
				$wynik['ostrzezenia'][ $i ] = $ostrzezenia;
			}
		}

		self::sprawdz_miedzy_rekordami( $rekordy, $konteksty, $wynik );

		return $wynik;
	}

	// -------------------- pojedyncze pola --------------------

	protected static function sprawdz_pola( array $rekord, array &$bledy, array &$ostrzezenia ) {
		foreach ( Jawnosc_Cen_Pola::mapa() as $pole ) {
			$wartosc = $rekord[ $pole['slug' ] ] ?? null;
			$etykieta = $pole['id'] . ' („' . self::skroc( $pole['kolumna'] ) . '")';

			if ( self::puste( $wartosc ) ) {
				if ( $pole['wymagane'] ) {
					$bledy[] = sprintf( 'Pole %s jest wymagane, a jest puste.', $etykieta );
				} elseif ( in_array( $pole['slug'], [ 'siedziba_ulica', 'sprzedaz_ulica', 'inwestycja_ulica' ], true ) ) {
					$ostrzezenia[] = sprintf(
						'Pole %s jest puste. Podaje się je, jeżeli w danej miejscowości występują nazwy ulic.',
						$etykieta
					);
				}
				continue;
			}

			// Komórka arkusza mieści 32 767 znaków. Dłuższa wartość nie jest błędem wobec
			// rozporządzenia — ono długości nie ogranicza — ale w formacie XLSX zostanie
			// przycięta, więc operator ma o tym wiedzieć.
			if ( is_string( $wartosc ) ) {
				$dlugosc = function_exists( 'mb_strlen' ) ? mb_strlen( $wartosc ) : strlen( $wartosc );
				if ( $dlugosc > Jawnosc_Cen_Xlsx_Writer::MAX_ZNAKOW_W_KOMORCE ) {
					$ostrzezenia[] = sprintf(
						'Pole %s ma %d znaków. W formacie XLSX zostanie przycięte do %d — tyle mieści '
						. 'komórka arkusza. Formaty CSV, XML i JSON limitu nie mają.',
						$etykieta,
						$dlugosc,
						Jawnosc_Cen_Xlsx_Writer::MAX_ZNAKOW_W_KOMORCE
					);
				}
			}

			switch ( $pole['typ'] ) {
				case 'nip':
					if ( ! preg_match( '/^\d{10}$/', (string) $wartosc ) ) {
						$bledy[] = sprintf(
							'Pole %s: NIP ma być ciągiem 10 cyfr bez spacji i łączników, a jest „%s".',
							$etykieta,
							$wartosc
						);
					} elseif ( ! self::nip_poprawny( (string) $wartosc ) ) {
						$bledy[] = sprintf( 'Pole %s: „%s" nie przechodzi kontroli sumy NIP.', $etykieta, $wartosc );
					}
					break;

				case 'postcode':
					if ( ! preg_match( '/^\d{2}-\d{3}$/', (string) $wartosc ) ) {
						$bledy[] = sprintf(
							'Pole %s: kod pocztowy ma format NN-NNN, a jest „%s".',
							$etykieta,
							$wartosc
						);
					}
					break;

				case 'amount':
					if ( ! is_numeric( $wartosc ) ) {
						$bledy[] = sprintf( 'Pole %s: „%s" nie jest kwotą.', $etykieta, $wartosc );
					} elseif ( (float) $wartosc < 0 ) {
						$bledy[] = sprintf( 'Pole %s: kwota nie może być ujemna (%s).', $etykieta, $wartosc );
					}
					break;

				case 'coord':
					self::sprawdz_wspolrzedna( $pole, $wartosc, $bledy, $ostrzezenia );
					break;

				case 'datetime':
					if ( ! self::data_poprawna( (string) $wartosc ) ) {
						$bledy[] = sprintf(
							'Pole %s: wymagany format RRRR-MM-DD GG:MM:SS, a jest „%s".',
							$etykieta,
							$wartosc
						);
					}
					break;
			}

			if ( $pole['slug'] === 'lokal_rodzaj'
				&& ! in_array( (string) $wartosc, Jawnosc_Cen_Pola::RODZAJE_NIERUCHOMOSCI, true ) ) {
				$bledy[] = sprintf(
					'Pole %s: dopuszczalne wartości to „%s", a jest „%s".',
					$etykieta,
					implode( '" albo „', Jawnosc_Cen_Pola::RODZAJE_NIERUCHOMOSCI ),
					$wartosc
				);
			}
		}
	}

	protected static function sprawdz_wspolrzedna( array $pole, $wartosc, array &$bledy, array &$ostrzezenia ) {
		if ( ! is_numeric( $wartosc ) ) {
			$bledy[] = sprintf(
				'Pole %s: współrzędna ma być liczbą dziesiętną z kropką, a jest „%s".',
				$pole['id'],
				$wartosc
			);
			return;
		}
		$v = (float) $wartosc;
		$dlugosc = ( $pole['slug'] === 'inwestycja_dlugosc_geograficzna' );

		$granica = $dlugosc ? 180.0 : 90.0;
		if ( abs( $v ) > $granica ) {
			$bledy[] = sprintf(
				'Pole %s: %s geograficzna poza zakresem (±%s): %s.',
				$pole['id'],
				$dlugosc ? 'długość' : 'szerokość',
				$granica,
				$v
			);
			return;
		}

		$min = $dlugosc ? self::POLSKA_DLUGOSC_MIN : self::POLSKA_SZEROKOSC_MIN;
		$max = $dlugosc ? self::POLSKA_DLUGOSC_MAX : self::POLSKA_SZEROKOSC_MAX;
		if ( $v < $min || $v > $max ) {
			$ostrzezenia[] = sprintf(
				'Pole %s: %s geograficzna %s wypada poza Polską (oczekiwane %s–%s). '
				. 'Najczęstsza przyczyna to zamienione miejscami długość i szerokość.',
				$pole['id'],
				$dlugosc ? 'długość' : 'szerokość',
				$v,
				$min,
				$max
			);
		}
	}

	// -------------------- zależności pól warunkowych --------------------

	protected static function sprawdz_zaleznosci( array $rekord, array &$bledy ) {
		foreach ( self::zaleznosci() as $zestaw ) {
			$wyzwalacz_pusty = self::puste( $rekord[ $zestaw['wyzwalacz'] ] ?? null );

			foreach ( $zestaw['zalezne'] as $slug ) {
				$pole  = Jawnosc_Cen_Pola::pole( $slug );
				$puste = self::puste( $rekord[ $slug ] ?? null );

				if ( ! $wyzwalacz_pusty && $puste ) {
					$bledy[] = sprintf(
						'Grupa %s: podano pole %s, więc pole %s też musi być wypełnione.',
						$zestaw['grupa'],
						Jawnosc_Cen_Pola::pole( $zestaw['wyzwalacz'] )['id'],
						$pole['id']
					);
				}
				if ( $wyzwalacz_pusty && ! $puste ) {
					$bledy[] = sprintf(
						'Grupa %s: pole %s jest wypełnione, a pole %s puste — bez niego rekord grupy %s nie ma sensu.',
						$zestaw['grupa'],
						$pole['id'],
						Jawnosc_Cen_Pola::pole( $zestaw['wyzwalacz'] )['id'],
						$zestaw['grupa']
					);
				}
			}
		}
	}

	// -------------------- cena lokalu jako iloczyn --------------------

	protected static function sprawdz_iloczyn( array $rekord, array $kontekst, array &$ostrzezenia ) {
		$powierzchnia = $kontekst['powierzchnia'] ?? null;
		$cena_m2      = $rekord['lokal_cena_m2'] ?? null;
		$cena         = $rekord['lokal_cena'] ?? null;

		if ( ! is_numeric( $powierzchnia ) || ! is_numeric( $cena_m2 ) || ! is_numeric( $cena ) ) {
			return;
		}
		if ( (float) $powierzchnia <= 0 ) {
			return;
		}
		$oczekiwana = round( (float) $cena_m2 * (float) $powierzchnia, 2 );
		if ( abs( $oczekiwana - (float) $cena ) > 0.5 ) {
			$ostrzezenia[] = sprintf(
				'Cena lokalu (pole E5) wynosi %s, a iloczyn ceny za metr (%s) i powierzchni (%s) daje %s. '
				. 'Załącznik opisuje pole E5 jako ten iloczyn.',
				number_format( (float) $cena, 2, '.', '' ),
				number_format( (float) $cena_m2, 2, '.', '' ),
				$powierzchnia,
				number_format( $oczekiwana, 2, '.', '' )
			);
		}
	}

	// -------------------- spójność między rekordami --------------------

	protected static function sprawdz_miedzy_rekordami( array $rekordy, array $konteksty, array &$wynik ) {
		$bloki_e   = [];  // identyfikator lokalu → blok E z pierwszego wiersza
		$zrodla    = [];  // identyfikator lokalu → post_id
		$pom_ident = [];  // identyfikator pomieszczenia → opis pochodzenia

		foreach ( $rekordy as $i => $rekord ) {
			// Rekordy z błędami i tak wypadną — nie zaśmiecamy raportu ich wtórnymi skutkami.
			if ( isset( $wynik['bledy'][ $i ] ) ) {
				continue;
			}
			$kontekst = $konteksty[ $i ] ?? [];
			$ident    = (string) ( $rekord['lokal_identyfikator'] ?? '' );
			$post_id  = (int) ( $kontekst['post_id'] ?? 0 );

			if ( $ident === '' ) {
				continue;
			}

			$blok_e = [
				$rekord['lokal_rodzaj'] ?? null,
				$rekord['lokal_cena_m2'] ?? null,
				$rekord['lokal_cena_m2_od'] ?? null,
				$rekord['lokal_cena'] ?? null,
				$rekord['lokal_cena_od'] ?? null,
			];

			if ( isset( $zrodla[ $ident ] ) && $zrodla[ $ident ] !== $post_id ) {
				$wynik['bledy'][ $i ][] = sprintf(
					'Identyfikator lokalu „%s" jest użyty przez dwa różne lokale (#%d i #%d). '
					. 'Załącznik wymaga unikalności w ramach jednego przedsięwzięcia, ale w jednym pliku '
					. 'identyfikator musi wskazywać jeden lokal, bo odwołują się do niego pola F5, G4 i H4. '
					. 'Najprostsze wyjście: ustaw na inwestycji prefiks identyfikatorów (np. „%s-”) — '
					. 'nowe lokale dostaną go automatycznie, a już nadane identyfikatory zostaną bez zmian.',
					$ident,
					$zrodla[ $ident ],
					$post_id,
					self::skrot_inwestycji( $kontekst['inwestycja'] ?? '' )
				);
				continue;
			}
			$zrodla[ $ident ] = $post_id;

			if ( isset( $bloki_e[ $ident ] ) && $bloki_e[ $ident ] !== $blok_e ) {
				$wynik['bledy'][ $i ][] = sprintf(
					'Wiersze lokalu „%s" różnią się w grupie E, a powinny ją powtarzać bez zmian.',
					$ident
				);
				continue;
			}
			$bloki_e[ $ident ] = $blok_e;

			$pom = (string) ( $rekord['pom_identyfikator'] ?? '' );
			if ( $pom !== '' ) {
				if ( isset( $pom_ident[ $pom ] ) ) {
					$wynik['bledy'][ $i ][] = sprintf(
						'Identyfikator pomieszczenia przynależnego „%s" powtarza się (wcześniej przy lokalu „%s"). '
						. 'Pole F2 ma być oznaczeniem unikalnym.',
						$pom,
						$pom_ident[ $pom ]
					);
					continue;
				}
				$pom_ident[ $pom ] = $ident;
			}
		}
	}

	// -------------------- drobnica --------------------

	/**
	 * @param mixed $v
	 * @return bool
	 */
	public static function puste( $v ) {
		if ( $v === null || $v === false ) {
			return true;
		}
		if ( is_string( $v ) ) {
			return trim( $v ) === '';
		}
		return false;
	}

	/**
	 * @param string $wartosc
	 * @return bool
	 */
	public static function data_poprawna( $wartosc ) {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2}):(\d{2})$/', $wartosc, $m ) ) {
			return false;
		}
		if ( ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return false;
		}
		return (int) $m[4] < 24 && (int) $m[5] < 60 && (int) $m[6] < 60;
	}

	/**
	 * Suma kontrolna NIP.
	 *
	 * @param string $nip 10 cyfr
	 * @return bool
	 */
	public static function nip_poprawny( $nip ) {
		$wagi = [ 6, 5, 7, 2, 3, 4, 5, 6, 7 ];
		$suma = 0;
		for ( $i = 0; $i < 9; $i++ ) {
			$suma += $wagi[ $i ] * (int) $nip[ $i ];
		}
		$reszta = $suma % 11;
		if ( $reszta === 10 ) {
			return false;
		}
		return $reszta === (int) $nip[9];
	}

	/**
	 * Pierwsze litery słów nazwy inwestycji — podpowiedź prefiksu w komunikacie o kolizji.
	 *
	 * @param string $nazwa
	 * @return string
	 */
	protected static function skrot_inwestycji( $nazwa ) {
		$nazwa = function_exists( 'remove_accents' ) ? remove_accents( (string) $nazwa ) : (string) $nazwa;
		$slowa = preg_split( '/[^A-Za-z0-9]+/', $nazwa, -1, PREG_SPLIT_NO_EMPTY );
		if ( empty( $slowa ) ) {
			return 'INW';
		}
		$skrot = '';
		foreach ( array_slice( $slowa, 0, 3 ) as $slowo ) {
			$skrot .= strtoupper( substr( $slowo, 0, 1 ) );
		}
		return $skrot;
	}

	protected static function skroc( $tekst, $dlugosc = 60 ) {
		$tekst = (string) $tekst;
		if ( function_exists( 'mb_strlen' ) ) {
			return mb_strlen( $tekst ) <= $dlugosc ? $tekst : mb_substr( $tekst, 0, $dlugosc - 1 ) . '…';
		}
		return strlen( $tekst ) <= $dlugosc ? $tekst : substr( $tekst, 0, $dlugosc - 1 ) . '...';
	}

	/**
	 * Zwięzły opis rekordu do logu i e-maila.
	 *
	 * @param array $kontekst
	 * @return string
	 */
	public static function opis_kontekstu( array $kontekst ) {
		$czesci = [];
		if ( ! empty( $kontekst['inwestycja'] ) ) {
			$czesci[] = 'inwestycja „' . $kontekst['inwestycja'] . '"';
		}
		if ( ! empty( $kontekst['lokal'] ) ) {
			$czesci[] = 'lokal „' . $kontekst['lokal'] . '"';
		}
		if ( ! empty( $kontekst['post_id'] ) ) {
			$czesci[] = '#' . (int) $kontekst['post_id'];
		}
		if ( ! empty( $kontekst['wierszy'] ) && (int) $kontekst['wierszy'] > 1 ) {
			$czesci[] = sprintf( 'wiersz %d z %d', (int) $kontekst['wiersz'], (int) $kontekst['wierszy'] );
		}
		return $czesci ? implode( ', ', $czesci ) : 'rekord bez opisu';
	}
}
