<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- komunikaty wyjątków trafiają do logu, nie do przeglądarki; zawierają wyłącznie nazwę pliku (basename), bez ścieżki na dysku.

/**
 * Zapis arkusza XLSX bez bibliotek zewnętrznych — składa paczkę Office Open XML z plików XML.
 * Bez PhpSpreadsheet, bez Composera, bez kluczy licencyjnych.
 *
 * Formaty liczb odwzorowują wzorcowy dokument XLSX ministerstwa:
 *   - tekst                  numFmtId 49
 *   - kod pocztowy           numFmtId 49 (tekst, żeby arkusz nie zrobił z „02-776" daty)
 *   - kwota                  numFmtId 2    (0.00)
 *   - współrzędna WGS-84     numFmtId 166  (00.000000)
 *   - data i czas            numFmtId 165  (yyyy-mm-dd hh:mm:ss)
 *
 * Każda komórka to para [ 'typ' => …, 'wartosc' => … ]; zwykły string jest traktowany jak tekst.
 */
class Jawnosc_Cen_Xlsx_Writer {

	/** Indeksy w cellXfs — kolejność musi odpowiadać styles_xml(). */
	const STYL_TEKST     = 0;
	const STYL_NAGLOWEK  = 1;
	const STYL_KWOTA     = 2;
	const STYL_WSPOLRZ   = 3;
	const STYL_DATACZAS  = 4;

	/** @var array[] */
	protected $wiersze = [];

	/** @var string[] */
	protected $teksty = [];

	/** @var array<string,int> */
	protected $indeks_tekstow = [];

	/** @var string */
	protected $nazwa_arkusza;

	public function __construct( $nazwa_arkusza = 'Ceny' ) {
		$this->nazwa_arkusza = $nazwa_arkusza;
	}

	/**
	 * @param array $komorki  lista stringów albo par [ 'typ', 'wartosc' ]
	 */
	public function dodaj_wiersz( array $komorki ) {
		$this->wiersze[] = $komorki;
	}

	/**
	 * @param string $sciezka
	 * @return string zapisana ścieżka
	 * @throws RuntimeException
	 */
	public function zapisz( $sciezka ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			throw new RuntimeException(
				'Rozszerzenie zip PHP (klasa ZipArchive) jest wyłączone, a bez niego nie da się złożyć pliku XLSX. '
				. 'Włącz rozszerzenie zip albo wybierz w ustawieniach format CSV, XML lub JSON.'
			);
		}

		$arkusz   = $this->arkusz_xml();
		$teksty   = $this->teksty_xml();
		$katalog  = dirname( $sciezka );
		if ( ! file_exists( $katalog ) ) {
			wp_mkdir_p( $katalog );
		}

		// Paczkę składamy obok, pod nazwą tymczasową, i dopiero gotową podmieniamy na miejsce.
		// Inaczej w trakcie składania pliku docelowego nie ma albo jest niekompletny, a portal
		// pobiera o nieznanej porze.
		$tymczasowy = Jawnosc_Cen_Pliki::tymczasowa( $sciezka );

		$zip = new ZipArchive();
		if ( $zip->open( $tymczasowy, ZipArchive::CREATE | ZipArchive::OVERWRITE ) !== true ) {
			throw new RuntimeException( 'Nie mogę otworzyć do zapisu pliku ' . basename( $tymczasowy ) );
		}
		$zip->addFromString( '[Content_Types].xml', $this->content_types_xml() );
		$zip->addFromString( '_rels/.rels', $this->rels_xml() );
		$zip->addFromString( 'xl/workbook.xml', $this->workbook_xml() );
		$zip->addFromString( 'xl/_rels/workbook.xml.rels', $this->workbook_rels_xml() );
		$zip->addFromString( 'xl/styles.xml', $this->styles_xml() );
		$zip->addFromString( 'xl/sharedStrings.xml', $teksty );
		$zip->addFromString( 'xl/worksheets/sheet1.xml', $arkusz );
		if ( $zip->close() !== true ) {
			Jawnosc_Cen_Pliki::usun( $tymczasowy );
			throw new RuntimeException( 'Nie udało się domknąć pliku ' . basename( $sciezka ) );
		}

		if ( ! Jawnosc_Cen_Pliki::podmien( $tymczasowy, $sciezka ) ) {
			throw new RuntimeException( 'Nie mogę podmienić pliku ' . basename( $sciezka ) );
		}

		return $sciezka;
	}

	// -------------------- składanie XML --------------------

	protected function arkusz_xml() {
		$out  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
		$out .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
		foreach ( $this->wiersze as $nr => $komorki ) {
			$numer = $nr + 1;
			$out  .= '<row r="' . $numer . '">';
			$kol   = 0;
			foreach ( $komorki as $komorka ) {
				$kol++;
				$out .= $this->komorka_xml( self::litera_kolumny( $kol ) . $numer, $komorka );
			}
			$out .= '</row>';
		}
		$out .= '</sheetData></worksheet>';
		return $out;
	}

	/**
	 * @param string       $ref
	 * @param array|string $komorka
	 * @return string
	 */
	protected function komorka_xml( $ref, $komorka ) {
		if ( ! is_array( $komorka ) ) {
			$komorka = [ 'typ' => 'text', 'wartosc' => $komorka ];
		}
		$typ     = $komorka['typ'] ?? 'text';
		$wartosc = $komorka['wartosc'] ?? null;

		if ( $wartosc === null || $wartosc === '' ) {
			return '';
		}

		switch ( $typ ) {
			case 'amount':
				if ( ! is_numeric( $wartosc ) ) {
					break;
				}
				return sprintf(
					'<c r="%s" s="%d"><v>%s</v></c>',
					$ref,
					self::STYL_KWOTA,
					number_format( (float) $wartosc, 2, '.', '' )
				);

			case 'coord':
				if ( ! is_numeric( $wartosc ) ) {
					break;
				}
				return sprintf(
					'<c r="%s" s="%d"><v>%s</v></c>',
					$ref,
					self::STYL_WSPOLRZ,
					number_format( (float) $wartosc, 6, '.', '' )
				);

			case 'datetime':
				$serial = self::na_serial_excela( (string) $wartosc );
				if ( $serial === null ) {
					break;
				}
				return sprintf( '<c r="%s" s="%d"><v>%s</v></c>', $ref, self::STYL_DATACZAS, $serial );

			case 'header':
				return sprintf(
					'<c r="%s" s="%d" t="s"><v>%d</v></c>',
					$ref,
					self::STYL_NAGLOWEK,
					$this->indeks_tekstu( (string) $wartosc )
				);
		}

		// Tekst — także awaryjnie dla wartości, która nie dała się zapisać jako liczba lub data.
		return sprintf(
			'<c r="%s" s="%d" t="s"><v>%d</v></c>',
			$ref,
			self::STYL_TEKST,
			$this->indeks_tekstu( (string) $wartosc )
		);
	}

	/**
	 * Twardy limit arkusza: 32 767 znaków w komórce. Dłuższy tekst sprawia, że arkusza
	 * nie da się otworzyć, więc przycinamy go, zamiast wypuścić uszkodzony plik.
	 * Fakt przycięcia jest zapamiętany, żeby generator mógł o nim powiedzieć.
	 */
	const MAX_ZNAKOW_W_KOMORCE = 32767;

	/** @var string[] wartości przycięte przy tym zapisie */
	protected $przyciete = [];

	/**
	 * @return string[] początki przyciętych wartości
	 */
	public function przyciete() {
		return $this->przyciete;
	}

	protected function indeks_tekstu( $tekst ) {
		$dlugosc = function_exists( 'mb_strlen' ) ? mb_strlen( $tekst ) : strlen( $tekst );
		if ( $dlugosc > self::MAX_ZNAKOW_W_KOMORCE ) {
			$this->przyciete[] = function_exists( 'mb_substr' ) ? mb_substr( $tekst, 0, 60 ) : substr( $tekst, 0, 60 );
			$tekst = function_exists( 'mb_substr' )
				? mb_substr( $tekst, 0, self::MAX_ZNAKOW_W_KOMORCE - 1 ) . '…'
				: substr( $tekst, 0, self::MAX_ZNAKOW_W_KOMORCE - 1 ) . '...';
		}
		if ( isset( $this->indeks_tekstow[ $tekst ] ) ) {
			return $this->indeks_tekstow[ $tekst ];
		}
		$indeks = count( $this->teksty );
		$this->teksty[] = $tekst;
		$this->indeks_tekstow[ $tekst ] = $indeks;
		return $indeks;
	}

	protected function teksty_xml() {
		$ile  = count( $this->teksty );
		$out  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
		$out .= '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="' . $ile
			. '" uniqueCount="' . $ile . '">';
		foreach ( $this->teksty as $tekst ) {
			$out .= '<si><t xml:space="preserve">' . self::esc( $tekst ) . '</t></si>';
		}
		$out .= '</sst>';
		return $out;
	}

	protected function styles_xml() {
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
			. '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
			. '<numFmts count="2">'
			. '<numFmt numFmtId="165" formatCode="yyyy\-mm\-dd\ hh:mm:ss"/>'
			. '<numFmt numFmtId="166" formatCode="00.000000"/>'
			. '</numFmts>'
			. '<fonts count="2">'
			. '<font><sz val="11"/><name val="Calibri"/></font>'
			. '<font><b/><sz val="11"/><name val="Calibri"/></font>'
			. '</fonts>'
			. '<fills count="2"><fill><patternFill patternType="none"/></fill>'
			. '<fill><patternFill patternType="gray125"/></fill></fills>'
			. '<borders count="1"><border/></borders>'
			. '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
			. '<cellXfs count="5">'
			// 0 — tekst
			. '<xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
			// 1 — nagłówek
			. '<xf numFmtId="49" fontId="1" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1"/>'
			// 2 — kwota
			. '<xf numFmtId="2" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
			// 3 — współrzędna
			. '<xf numFmtId="166" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
			// 4 — data i czas
			. '<xf numFmtId="165" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
			. '</cellXfs>'
			. '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
			. '</styleSheet>';
	}

	protected function workbook_xml() {
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
			. '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
			. 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
			. '<sheets><sheet name="' . self::esc( $this->nazwa_arkusza ) . '" sheetId="1" r:id="rId1"/></sheets>'
			. '</workbook>';
	}

	protected function workbook_rels_xml() {
		$ns = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
			. '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			. '<Relationship Id="rId1" Type="' . $ns . '/worksheet" Target="worksheets/sheet1.xml"/>'
			. '<Relationship Id="rId2" Type="' . $ns . '/styles" Target="styles.xml"/>'
			. '<Relationship Id="rId3" Type="' . $ns . '/sharedStrings" Target="sharedStrings.xml"/>'
			. '</Relationships>';
	}

	protected function rels_xml() {
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
			. '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			. '<Relationship Id="rId1" '
			. 'Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" '
			. 'Target="xl/workbook.xml"/>'
			. '</Relationships>';
	}

	protected function content_types_xml() {
		$sml = 'application/vnd.openxmlformats-officedocument.spreadsheetml';
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
			. '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
			. '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
			. '<Default Extension="xml" ContentType="application/xml"/>'
			. '<Override PartName="/xl/workbook.xml" ContentType="' . $sml . '.sheet.main+xml"/>'
			. '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="' . $sml . '.worksheet+xml"/>'
			. '<Override PartName="/xl/styles.xml" ContentType="' . $sml . '.styles+xml"/>'
			. '<Override PartName="/xl/sharedStrings.xml" ContentType="' . $sml . '.sharedStrings+xml"/>'
			. '</Types>';
	}

	// -------------------- przeliczniki --------------------

	/**
	 * Numer kolumny → litera (1 → A, 27 → AA).
	 *
	 * @param int $n
	 * @return string
	 */
	public static function litera_kolumny( $n ) {
		$out = '';
		while ( $n > 0 ) {
			$reszta = ( $n - 1 ) % 26;
			$out    = chr( 65 + $reszta ) . $out;
			$n      = (int) ( ( $n - 1 ) / 26 );
		}
		return $out;
	}

	/**
	 * „RRRR-MM-DD GG:MM:SS" → numer seryjny arkusza (dni od 1899-12-30 plus część doby).
	 * Liczone bez stref czasowych, więc wartość nie zależy od ustawień serwera.
	 *
	 * @param string $wartosc
	 * @return string|null
	 */
	public static function na_serial_excela( $wartosc ) {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2}):(\d{2})$/', trim( $wartosc ), $m ) ) {
			return null;
		}
		$rok = (int) $m[1];
		$mc  = (int) $m[2];
		$dz  = (int) $m[3];
		if ( ! checkdate( $mc, $dz, $rok ) ) {
			return null;
		}
		$sekundy_dnia = (int) $m[4] * 3600 + (int) $m[5] * 60 + (int) $m[6];

		$dni = (int) ( ( gmmktime( 0, 0, 0, $mc, $dz, $rok ) - gmmktime( 0, 0, 0, 12, 30, 1899 ) ) / 86400 );
		$serial = $dni + $sekundy_dnia / 86400;

		return rtrim( rtrim( number_format( $serial, 10, '.', '' ), '0' ), '.' );
	}

	protected static function esc( $wartosc ) {
		return htmlspecialchars( (string) $wartosc, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
	}
}
