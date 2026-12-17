<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Writer zapisuje gotowe rekordy do pliku w jednym formacie.
 *
 * Rozporządzenie określa strukturę danych, nie format pliku („separator dziesiętny stosuje się
 * zgodnie z wymaganiami zastosowanego formatu danych"), a ministerstwo opublikowało wzorcowe
 * dokumenty w czterech formatach. Dlatego mapa pól jest jedna, a writerów jest kilku
 * i da się dołożyć kolejnego bez ruszania generatora.
 */
interface Jawnosc_Cen_Writer {

	/** Klucz formatu, jednocześnie rozszerzenie pliku, np. „xlsx". */
	public function klucz();

	/** Nazwa formatu dla panelu i logu. */
	public function etykieta();

	/** Typ MIME wysyłany przy pobieraniu pliku. */
	public function mime();

	/**
	 * Powód, dla którego format jest niedostępny na tym serwerze, albo null.
	 *
	 * @return string|null
	 */
	public function niedostepny_powod();

	/**
	 * @param array[] $rekordy  rekordy po walidacji, każdy z 48 kluczami z mapy pól
	 * @param string  $sciezka  docelowa ścieżka pliku
	 * @return string zapisana ścieżka
	 */
	public function zapisz( array $rekordy, $sciezka );
}
