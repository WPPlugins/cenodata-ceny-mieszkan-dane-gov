<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Pozycje powtarzalne lokalu — grupy F, G i H załącznika.
 *
 * F — pomieszczenia przynależne, o których mowa w art. 2 ust. 4 ustawy z dnia 24 czerwca 1994 r.
 *     o własności lokali (rodzaj, identyfikator, cena, data i czas obowiązywania ceny).
 * G — prawa niezbędne do korzystania z lokalu (wyszczególnienie, wartość, data i czas).
 * H — inne świadczenia pieniężne (rodzaj, wartość, data i czas).
 *
 * Dane leżą w post_meta jako JSON, bez pola repeater z ACF Pro. Każda pozycja ma własny
 * znacznik czasu obowiązywania kwoty; wtyczka ustawia go sama przy każdej zmianie kwoty,
 * a wpisana ręcznie wartość ma pierwszeństwo.
 */
class Jawnosc_Cen_Pozycje {

	const META_POMIESZCZENIA = '_jawnosc_cen_pomieszczenia';
	const META_PRAWA         = '_jawnosc_cen_prawa';
	const META_SWIADCZENIA   = '_jawnosc_cen_swiadczenia';

	/**
	 * Definicje trzech rodzajów pozycji: meta, pola i etykiety.
	 *
	 * @return array[]
	 */
	public static function rodzaje() {
		return [
			'pomieszczenia' => [
				'meta'      => self::META_POMIESZCZENIA,
				'grupa'     => 'F',
				'etykieta'  => 'Pomieszczenia przynależne',
				'opis'      => 'Pola F1–F5. Wypełnij, jeżeli cena pomieszczenia nie została już uwzględniona w cenie lokalu (pole E5).',
				'nazwa'     => [ 'etykieta' => 'Rodzaj pomieszczenia', 'podpowiedz' => 'np. garaż, miejsce postojowe, komórka lokatorska, piwnica, strych' ],
				'kwota'     => [ 'etykieta' => 'Cena [zł]' ],
				'ma_identyfikator' => true,
			],
			'prawa' => [
				'meta'      => self::META_PRAWA,
				'grupa'     => 'G',
				'etykieta'  => 'Prawa niezbędne do korzystania z lokalu',
				'opis'      => 'Pola G1–G4. Wypełnij, jeżeli takie prawo występuje, a jego cena nie została uwzględniona w cenie lokalu (pole E5).',
				'nazwa'     => [ 'etykieta' => 'Wyszczególnienie prawa', 'podpowiedz' => 'np. udział w prawie własności działki stanowiącej drogę dojazdową' ],
				'kwota'     => [ 'etykieta' => 'Wartość [zł]' ],
				'ma_identyfikator' => false,
			],
			'swiadczenia' => [
				'meta'      => self::META_SWIADCZENIA,
				'grupa'     => 'H',
				'etykieta'  => 'Inne świadczenia pieniężne',
				'opis'      => 'Pola H1–H4. Wypełnij, jeżeli nabywca ma spełnić inne świadczenie pieniężne w wykonaniu umowy przenoszącej własność.',
				'nazwa'     => [ 'etykieta' => 'Rodzaj świadczenia', 'podpowiedz' => 'np. wynagrodzenie za uzgodnione zmiany lokatorskie' ],
				'kwota'     => [ 'etykieta' => 'Wartość [zł]' ],
				'ma_identyfikator' => false,
			],
		];
	}

	/**
	 * @param string $rodzaj
	 * @return array|null
	 */
	public static function definicja( $rodzaj ) {
		$rodzaje = self::rodzaje();
		return $rodzaje[ $rodzaj ] ?? null;
	}

	/**
	 * Pozycje danego rodzaju zapisane na lokalu.
	 *
	 * @param int    $post_id
	 * @param string $rodzaj  pomieszczenia | prawa | swiadczenia
	 * @return array[]  każda pozycja: nazwa, identyfikator, kwota, kwota_od
	 */
	public static function pobierz( $post_id, $rodzaj ) {
		$def = self::definicja( $rodzaj );
		if ( ! $def ) {
			return [];
		}
		$raw = get_post_meta( $post_id, $def['meta'], true );
		if ( empty( $raw ) ) {
			return [];
		}
		$lista = is_array( $raw ) ? $raw : json_decode( $raw, true );
		if ( ! is_array( $lista ) ) {
			return [];
		}
		$out = [];
		foreach ( $lista as $pozycja ) {
			if ( ! is_array( $pozycja ) ) {
				continue;
			}
			$out[] = self::uzupelnij( $pozycja );
		}
		return $out;
	}

	/**
	 * Zapisuje listę pozycji, pilnując znaczników czasu i identyfikatorów.
	 *
	 * @param int     $post_id
	 * @param string  $rodzaj
	 * @param array[] $nowe     pozycje z formularza
	 * @return array[] zapisane pozycje
	 */
	public static function zapisz( $post_id, $rodzaj, array $nowe ) {
		$def = self::definicja( $rodzaj );
		if ( ! $def ) {
			return [];
		}
		$poprzednie = self::pobierz( $post_id, $rodzaj );
		$teraz      = current_time( Jawnosc_Cen_Pola::FORMAT_DATY );
		$zapisane   = [];
		$zmiany     = [];

		foreach ( array_values( $nowe ) as $index => $pozycja ) {
			$pozycja = self::uzupelnij( $pozycja );
			if ( $pozycja['nazwa'] === '' ) {
				// Pusty wiersz formularza — pomijamy w całości.
				continue;
			}

			$poprzednia = self::dopasuj( $poprzednie, $pozycja, $index, $def['ma_identyfikator'] );

			// Identyfikator pomieszczenia: nadany raz, potem niezmienny.
			if ( $def['ma_identyfikator'] ) {
				if ( $pozycja['identyfikator'] === '' && $poprzednia && $poprzednia['identyfikator'] !== '' ) {
					$pozycja['identyfikator'] = $poprzednia['identyfikator'];
				}
				if ( $pozycja['identyfikator'] === '' ) {
					$pozycja['identyfikator'] = self::zbuduj_identyfikator( $post_id, $pozycja['nazwa'], $zapisane );
				}
			} else {
				$pozycja['identyfikator'] = '';
			}

			// Znacznik czasu: ręczny wpis ma pierwszeństwo, w przeciwnym razie
			// zostaje poprzedni (gdy kwota się nie zmieniła) albo bieżący moment.
			$kwota_sie_zmienila = ! $poprzednia || ! self::kwoty_rowne( $poprzednia['kwota'], $pozycja['kwota'] );
			$podano_recznie     = $poprzednia
				? ( $pozycja['kwota_od'] !== '' && $pozycja['kwota_od'] !== $poprzednia['kwota_od'] )
				: ( $pozycja['kwota_od'] !== '' );

			if ( ! $podano_recznie ) {
				if ( $kwota_sie_zmienila ) {
					$pozycja['kwota_od'] = $teraz;
				} elseif ( $poprzednia ) {
					$pozycja['kwota_od'] = $poprzednia['kwota_od'];
				} else {
					$pozycja['kwota_od'] = $teraz;
				}
			}

			if ( $kwota_sie_zmienila ) {
				$zmiany[] = self::opis_zmiany(
					$def['grupa'],
					$pozycja['nazwa'],
					$poprzednia ? $poprzednia['kwota'] : '',
					$pozycja['kwota']
				);
			}

			$zapisane[] = $pozycja;
		}

		update_post_meta( $post_id, $def['meta'], wp_slash( wp_json_encode( $zapisane ) ) );

		foreach ( $zmiany as $opis ) {
			Jawnosc_Cen_Historia_Cen::dodaj_wpis( $post_id, [
				'pozycja' => $opis,
				'zrodlo'  => 'pozycje',
			] );
		}

		return $zapisane;
	}

	/**
	 * Dokłada brakujące klucze i przycina wartości.
	 *
	 * @param array $pozycja
	 * @return array
	 */
	protected static function uzupelnij( array $pozycja ) {
		return [
			'nazwa'         => isset( $pozycja['nazwa'] ) ? Jawnosc_Cen_Identyfikator::normalizuj( (string) $pozycja['nazwa'] ) : '',
			'identyfikator' => isset( $pozycja['identyfikator'] ) ? Jawnosc_Cen_Identyfikator::normalizuj( (string) $pozycja['identyfikator'] ) : '',
			'kwota'         => isset( $pozycja['kwota'] ) ? trim( (string) $pozycja['kwota'] ) : '',
			'kwota_od'      => isset( $pozycja['kwota_od'] ) ? trim( (string) $pozycja['kwota_od'] ) : '',
		];
	}

	/**
	 * Szuka odpowiadającej pozycji w poprzednim zapisie — po identyfikatorze, a gdy go nie ma,
	 * po pozycji na liście.
	 *
	 * @param array[] $poprzednie
	 * @param array   $pozycja
	 * @param int     $index
	 * @param bool    $po_identyfikatorze
	 * @return array|null
	 */
	protected static function dopasuj( array $poprzednie, array $pozycja, $index, $po_identyfikatorze ) {
		if ( $po_identyfikatorze && $pozycja['identyfikator'] !== '' ) {
			foreach ( $poprzednie as $kandydat ) {
				if ( $kandydat['identyfikator'] === $pozycja['identyfikator'] ) {
					return $kandydat;
				}
			}
		}
		return $poprzednie[ $index ] ?? null;
	}

	/**
	 * Identyfikator pomieszczenia budowany z identyfikatora lokalu i rodzaju pomieszczenia,
	 * np. „A1-GARAZ-1". Nadawany raz, przy pierwszym zapisie pozycji.
	 *
	 * @param int     $post_id
	 * @param string  $nazwa
	 * @param array[] $dotychczas  pozycje już przetworzone w tym zapisie
	 * @return string
	 */
	protected static function zbuduj_identyfikator( $post_id, $nazwa, array $dotychczas ) {
		$lokal = Jawnosc_Cen_Identyfikator::lokalu( $post_id, true );
		$lokal = $lokal !== '' ? $lokal : 'LOKAL' . (int) $post_id;

		$rdzen = remove_accents( $nazwa );
		$rdzen = strtoupper( preg_replace( '/[^A-Za-z0-9]+/', '', $rdzen ) );
		$rdzen = $rdzen !== '' ? substr( $rdzen, 0, 8 ) : 'POM';

		$zajete = wp_list_pluck( $dotychczas, 'identyfikator' );
		$n      = 1;
		do {
			$kandydat = $lokal . '-' . $rdzen . '-' . $n;
			$n++;
		} while ( in_array( $kandydat, $zajete, true ) && $n < 1000 );

		return $kandydat;
	}

	/**
	 * Porównanie kwot z tolerancją na zapis („1000", „1000.00", „1000,00").
	 *
	 * @param string $a
	 * @param string $b
	 * @return bool
	 */
	protected static function kwoty_rowne( $a, $b ) {
		$norm = function ( $v ) {
			$v = str_replace( [ ' ', ' ' ], '', (string) $v );
			$v = str_replace( ',', '.', $v );
			return is_numeric( $v ) ? round( (float) $v, 2 ) : null;
		};
		$na = $norm( $a );
		$nb = $norm( $b );
		if ( $na === null && $nb === null ) {
			return true;
		}
		if ( $na === null || $nb === null ) {
			return false;
		}
		return abs( $na - $nb ) < 0.005;
	}

	/**
	 * Opis zmiany kwoty pozycji, który trafia do wpisu historii.
	 *
	 * Czysta funkcja — nic z WordPressa — żeby dało się ją sprawdzić testem. Wydzielona
	 * z {@see self::zapisz()}, bo tam składał ją `sprintf` wstawiający **surową** zawartość
	 * pola: w historii zostawało „F „komórka lokatorska": — → 14000", podczas gdy w tej samej
	 * tabeli kolumny z ceną pokazują „14 000,00 zł".
	 *
	 * ⚠ Ten tekst jest zapisywany do bazy razem z wpisem, a nie składany przy wyświetlaniu.
	 * Dlatego poprawka działa od chwili wprowadzenia: **wpisy zrobione wcześniej zostają
	 * z surową kwotą.** Nie przepisujemy ich — historia cen jest tu tylko do dopisywania,
	 * a zmiana zapisanych wpisów, choćby kosmetyczna, przeczyłaby tej zasadzie.
	 *
	 * @param string $grupa Litera grupy z załącznika: F, G albo H.
	 * @param string $nazwa
	 * @param mixed  $przed
	 * @param mixed  $po
	 * @return string
	 */
	public static function opis_zmiany( $grupa, $nazwa, $przed, $po ) {
		return sprintf(
			'%s „%s": %s → %s',
			$grupa,
			$nazwa,
			self::kwota_opisowa( $przed ),
			self::kwota_opisowa( $po )
		);
	}

	/**
	 * Kwota w opisie zmiany — tak samo jak w kolumnach z ceną: przecinek na grosze, spacja
	 * nierozdzielająca na tysiące, żeby liczba nie łamała się na dwie linie.
	 *
	 * @param mixed $wartosc
	 * @return string znak „—", gdy pozycji nie było albo kwoty nie da się odczytać jako liczby
	 */
	protected static function kwota_opisowa( $wartosc ) {
		$liczba = Jawnosc_Cen_Rekordy::na_liczbe( $wartosc );
		if ( $liczba === null ) {
			return '—';
		}
		return number_format( $liczba, 2, ',', "\xC2\xA0" ) . "\xC2\xA0zł";
	}
}
