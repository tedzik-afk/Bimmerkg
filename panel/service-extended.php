<?php
/**
 * BIMMERKINGZ — rozszerzone treści podstron usługowych (sekcje HTML + dodatkowe FAQ).
 * Treść jest statyczna i zaufana (edytowana w tym pliku). Linki wewnętrzne wyłącznie względne.
 * FAQ: [pytanie PL, odpowiedź PL, pytanie EN, odpowiedź EN].
 */
declare(strict_types=1);

return [
'rozrzady' => [
'html' => <<<'HTML'
<section class="nk-section nk-light" aria-labelledby="rozrzad-silniki">
 <div class="nk-shell nk-prose">
  <span class="nk-eyebrow">Wymiana rozrządu BMW · Żory i Śląsk</span>
  <h2 id="rozrzad-silniki">Rozrządy silników N47, B47, N57, B57, N20, B48 i N43/N46</h2>
  <p>Większość współczesnych silników BMW ma rozrząd łańcuchowy, który teoretycznie nie wymaga okresowej wymiany. W praktyce łańcuch, prowadnice i napinacz zużywają się szybciej przy długich interwałach wymiany oleju, jeździe na krótkich odcinkach i zaniedbanej odmie. Zanim zaproponujemy wymianę, potwierdzamy stan układu w <a href="/serwis/diagnostyka">diagnostyce ISTA</a> (adaptacje wałków, odchyłki synchronizacji) i oględzinami — sam dźwięk nagrany telefonem nie przesądza o zakresie naprawy.</p>
  <div class="nk-table-wrap"><table class="nk-table">
   <caption>Typowe cechy układów rozrządu BMW, które serwisujemy</caption>
   <thead><tr><th scope="col">Silnik</th><th scope="col">Położenie rozrządu</th><th scope="col">Typowe objawy</th><th scope="col">Na co zwracamy uwagę</th></tr></thead>
   <tbody>
    <tr><th scope="row">N47 (2.0 diesel, 2007–2015)</th><td>Z tyłu silnika (od strony skrzyni)</td><td>Grzechot/szuranie z tyłu silnika, głośniej na zimnym i przy 1500–2500 obr./min</td><td>Wymiana wymaga wyjęcia silnika; w zestawie łańcuchy, prowadnice, napinacz i koło łańcucha pompy oleju</td></tr>
    <tr><th scope="row">B47 (2.0 diesel, od 2014)</th><td>Z tyłu silnika</td><td>Metaliczne dzwonienie przy rozruchu, błędy synchronizacji przy dużych przebiegach</td><td>Trwalszy niż N47, ale przy zaniedbanym oleju zużycie występuje; kontrola EGR</td></tr>
    <tr><th scope="row">N57 (3.0 diesel, 2008–2018)</th><td>Z tyłu silnika</td><td>Szum z tyłu silnika, rzadziej niż w N47</td><td>Diagnoza przed demontażem; często łączona z uszczelnieniem tyłu wału i miski</td></tr>
    <tr><th scope="row">B57 (3.0 diesel, od 2015)</th><td>Z tyłu silnika</td><td>Rzadkie, zwykle przy bardzo dużych przebiegach</td><td>Profilaktyka przy remoncie silnika lub wymianie sprzęgła/skrzyni</td></tr>
    <tr><th scope="row">N20 / N26 (2.0 benzyna, 2011–2017)</th><td>Z przodu silnika</td><td>Wysoki świst/gwizd narastający z obrotami</td><td>Egzemplarze sprzed ok. 2015 r. — prowadnice podatne na pękanie; nie zwlekać z diagnostyką</td></tr>
    <tr><th scope="row">B48 (2.0 benzyna, od 2014)</th><td>Z tyłu silnika</td><td>Hałas przy zimnym rozruchu, błędy adaptacji wałków</td><td>Kontrola przy dużych przebiegach; często współistnieją wycieki z obudowy filtra oleju</td></tr>
    <tr><th scope="row">N43 / N46 (benzyna 4-cyl.)</th><td>Z przodu silnika</td><td>Grzechot na zimnym, nierówna praca, zużycie oleju</td><td>Łańcuch, napinacz i Valvetronic; w N43 dodatkowo wtryskiwacze piezo</td></tr>
   </tbody>
  </table></div>
  <h3>Zakres części: oryginał OE BMW albo zamiennik pierwszego montażu OEM</h3>
  <p>Każdy zestaw kompletujemy po numerze VIN. Możesz wybrać oryginalne części <strong>OE BMW</strong> lub zamienniki <strong>pierwszego montażu OEM</strong> od producentów, którzy dostarczają je na linię fabryczną (m.in. <strong>Iwis</strong> — łańcuchy, <strong>INA</strong> — napinacze i koła, <strong>Elring / Victor Reinz</strong> — uszczelnienia). Standardowy zakres obejmuje:</p>
  <ul class="nk-list">
   <li>łańcuch(y) rozrządu z prowadnicami i ślizgami oraz hydraulicznym napinaczem,</li>
   <li>koła zębate wałków i wału — wymieniane, gdy pomiar wykaże zużycie,</li>
   <li>w N47/B47: łańcuch i koło napędu pompy oleju (wymieniamy razem z rozrządem),</li>
   <li>uszczelnienia pokryw, simmering wału, śruby jednorazowe (rozciągane),</li>
   <li>olej silnikowy BMW Longlife i filtr oleju po wykonaniu prac.</li>
  </ul>
  <h3>Ile trwa wymiana rozrządu BMW?</h3>
  <p>Najczęściej <strong>1–2 dni robocze</strong>. W silnikach z rozrządem z tyłu (N47, B47, N57, B48) wymiana wymaga wyjęcia jednostki napędowej — dlatego przy okazji warto sprawdzić sprzęgło/koło dwumasowe lub uszczelnienia, które są wtedy łatwo dostępne. Termin rezerwujemy po skompletowaniu części dobranych po VIN.</p>
  <h3>Po naprawie: adaptacja ISTA i wpis do książki serwisowej BMW (AOS)</h3>
  <p>Po montażu wykonujemy kontrolę synchronizacji, adaptacje w ISTA oraz jazdę testową. Wymianę rozrządu i oleju dokumentujemy <strong>elektronicznym wpisem do książki serwisowej BMW (AOS)</strong> — wpis jest widoczny w iDrive i w historii pojazdu, co ma znaczenie przy sprzedaży auta.</p>
  <p class="nk-inline-links">Przeczytaj też: <a href="/poradniki/bmw-n47-rozrzad-objawy">objawy rozrządu N47</a> · <a href="/poradniki/bmw-b47-diagnostyka-rozrzadu">diagnostyka rozrządu B47</a> · <a href="/dekoder-vin">wycena części po VIN</a></p>
 </div>
</section>
HTML,
'faq' => [
 ['Ile kosztuje i ile trwa wymiana rozrządu BMW N47 lub B47?', 'Prace trwają zwykle 1–2 dni robocze, bo rozrząd znajduje się z tyłu silnika i wymaga wyjęcia jednostki. Koszt zależy od wyboru części (OE BMW lub OEM Iwis/INA) i zakresu wykrytego zużycia — orientacyjne widełki zobaczysz w Dekoderze VIN, a dokładną wycenę przygotujemy po diagnostyce.', 'How long does a BMW N47/B47 timing chain job take?', 'Usually 1–2 working days, as the timing drive sits at the back of the engine and the engine must be removed. Cost depends on OE or OEM parts and the wear found.'],
 ['Czy po wymianie rozrządu robicie wpis do książki serwisowej BMW?', 'Tak. Wymianę rozrządu i oleju dokumentujemy elektronicznym wpisem w książce serwisowej BMW (AOS), widocznym w iDrive i historii pojazdu.', 'Do you record the timing job in the BMW digital service book?', 'Yes, we add an electronic entry to the BMW service history (AOS), visible in iDrive.'],
],
],

'skrzynie-biegow' => [
'html' => <<<'HTML'
<section class="nk-section nk-light" aria-labelledby="zf-serwis">
 <div class="nk-shell nk-prose">
  <span class="nk-eyebrow">Skrzynie ZF i xDrive · Żory i Śląsk</span>
  <h2 id="zf-serwis">Wymiana oleju w skrzyni automatycznej ZF 8HP / 6HP z adaptacją ISTA</h2>
  <p>BMW deklaruje olej w automatycznych skrzyniach ZF jako „na cały okres eksploatacji”, jednak ZF — producent skrzyń — zaleca wymianę oleju i filtra. W praktyce serwisowej wymieniamy olej <strong>co 80–120 tys. km</strong> (wcześniej przy holowaniu przyczepy, jeździe sportowej lub w ruchu miejskim). Świeży olej przywraca płynność zmian biegów i chroni sprzęgła oraz mechatronikę.</p>
  <div class="nk-table-wrap"><table class="nk-table">
   <caption>Serwis skrzyń automatycznych ZF w BMW</caption>
   <thead><tr><th scope="col">Skrzynia</th><th scope="col">Przykładowe modele</th><th scope="col">Zakres serwisu</th></tr></thead>
   <tbody>
    <tr><th scope="row">ZF 6HP (6-biegowa)</th><td>E60/E61, E90/E91/E92, E70, E83, E65</td><td>Miska z filtrem, olej ZF Lifeguard 6, kontrola tulejki mechatroniki i wycieków, adaptacja ISTA</td></tr>
    <tr><th scope="row">ZF 8HP (8-biegowa)</th><td>F10/F11, F30/F31, G20/G21, G30/G31, F15, G05, G01</td><td>Miska z filtrem i uszczelką (zintegrowana), olej ZF Lifeguard 8, kontrola temperatury napełnienia, reset adaptacji ISTA</td></tr>
    <tr><th scope="row">Kody SA: S205A / S2TBA</th><td>Automat Steptronic / Steptronic Sport</td><td>Rozpoznajemy wersję skrzyni po VIN i dobieramy właściwy olej oraz ilość</td></tr>
   </tbody>
  </table></div>
  <h3>Jak wygląda wymiana oleju ZF w BIMMERKINGZ?</h3>
  <ol class="nk-list">
   <li>Odczyt błędów i parametrów skrzyni w ISTA (temperatura, adaptacje, historia usterek).</li>
   <li>Wymiana miski olejowej z filtrem i napełnienie olejem ZF przy kontrolowanej temperaturze oleju (zgodnie z procedurą).</li>
   <li>Reset i ponowna adaptacja skrzyni w ISTA, jazda testowa z kontrolą zmian 1-2-3.</li>
   <li>Wpis wykonanej usługi do elektronicznej książki serwisowej BMW (AOS).</li>
  </ol>
  <h2>Serwis skrzynek rozdzielczych xDrive (VTG / ATC)</h2>
  <p>Szarpanie przy ciasnym skręcaniu, „przeskakiwanie” napędu, buczenie lub komunikat <em>Napęd na cztery koła</em> w modelach xDrive najczęściej wynikają ze zużytego oleju w skrzynce rozdzielczej albo z uszkodzonego koła zębatego serwomotoru VTG. Zakres serwisu:</p>
  <ul class="nk-list">
   <li>wymiana oleju w skrzynce rozdzielczej (olej wg specyfikacji BMW dla danej skrzynki ATC),</li>
   <li>kontrola i — w razie potrzeby — wymiana serwomotoru lub jego koła zębatego,</li>
   <li>kalibracja/adaptacja skrzynki rozdzielczej w ISTA i jazda testowa,</li>
   <li>kontrola rozmiarów i stopnia zużycia opon (różnice obwodów obciążają napęd xDrive).</li>
  </ul>
  <p>Części dobieramy po VIN w dwóch wariantach: <strong>oryginał OE BMW</strong> lub <strong>OEM</strong> (m.in. <strong>ZF</strong> — miski i oleje, <strong>Lemförder</strong> — elementy zawieszenia i łączniki). Większość serwisów olejowych skrzyń wykonujemy w ciągu jednego dnia.</p>
  <p class="nk-inline-links">Zobacz też: <a href="/serwis/diagnostyka">diagnostyka ISTA</a> · <a href="/dekoder-vin">wycena serwisu ZF po VIN</a></p>
 </div>
</section>
HTML,
'faq' => [
 ['Co ile wymieniać olej w skrzyni automatycznej ZF 8HP w BMW?', 'Zalecamy wymianę oleju z miską i filtrem co 80–120 tys. km, a przy intensywnej eksploatacji wcześniej. Po wymianie wykonujemy reset i adaptację skrzyni w ISTA.', 'How often should ZF 8HP fluid be changed in a BMW?', 'We recommend every 80,000–120,000 km including the pan and filter, followed by an ISTA adaptation reset.'],
 ['Dlaczego BMW xDrive szarpie na ciasnych zakrętach?', 'Najczęstsze przyczyny to zużyty olej w skrzynce rozdzielczej VTG lub uszkodzone koło serwomotoru. Pomaga wymiana oleju i kalibracja w ISTA, a przy uszkodzeniu — wymiana serwomotoru.', 'Why does my BMW xDrive judder in tight turns?', 'Usually worn transfer case oil or a failing VTG actuator gear. An oil change and ISTA calibration typically help.'],
],
],
];
