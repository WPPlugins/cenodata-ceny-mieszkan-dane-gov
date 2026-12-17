<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Arkusz XLSX: nagłówek z 48 nazwami kolumn i po jednym wierszu na rekord.
 * Układ i formaty komórek jak we wzorcowym dokumencie XLSX ministerstwa.
 */
class Jawnosc_Cen_Writer_Xlsx extends Jawnosc_Cen_Writer_Base {

	public function klucz() {
		return 'xlsx';
	}

	public function etykieta() {
		return 'XLSX (arkusz)';
	}

	public function mime() {
		return 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
	}

	public function niedostepny_powod() {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return 'Rozszerzenie zip PHP (klasa ZipArchive) jest wyłączone — plik XLSX to paczka ZIP, '
				. 'więc bez niego trzeba wybrać format CSV, XML albo JSON.';
		}
		return null;
	}

	public function zapisz( array $rekordy, $sciezka ) {
		$this->przygotuj_katalog( $sciezka );

		$arkusz = new Jawnosc_Cen_Xlsx_Writer( 'Ceny' );

		$naglowek = [];
		foreach ( Jawnosc_Cen_Pola::kolumny() as $nazwa ) {
			$naglowek[] = [ 'typ' => 'header', 'wartosc' => $nazwa ];
		}
		$arkusz->dodaj_wiersz( $naglowek );

		foreach ( $rekordy as $rekord ) {
			$wiersz = [];
			foreach ( Jawnosc_Cen_Pola::mapa() as $pole ) {
				$wiersz[] = $this->komorka( $rekord, $pole );
			}
			$arkusz->dodaj_wiersz( $wiersz );
		}

		$wynik = $arkusz->zapisz( $sciezka );

		$przyciete = $arkusz->przyciete();
		if ( $przyciete && class_exists( 'Jawnosc_Cen_Log' ) ) {
			Jawnosc_Cen_Log::zapisz( sprintf(
				'UWAGA: %d wartość(i) przycięto do %d znaków, bo tyle mieści komórka arkusza. '
				. 'Skróć te teksty w panelu albo wybierz format CSV, XML lub JSON, który limitu nie ma. '
				. 'Początek pierwszej z nich: „%s…”.',
				count( $przyciete ),
				Jawnosc_Cen_Xlsx_Writer::MAX_ZNAKOW_W_KOMORCE,
				$przyciete[0]
			) );
		}

		return $wynik;
	}
}
