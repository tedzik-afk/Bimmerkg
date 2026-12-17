<?php
require __DIR__.'/panel/gallery-data.php';
require __DIR__.'/panel/posts-data.php';
require __DIR__.'/panel/cms-lib.php';
$bkCMS=bk_cms_load();
$bkSeoDefaults=json_decode((string)file_get_contents(__DIR__.'/panel/seo-defaults.json'),true) ?: [];
$bkLocalCities=require __DIR__.'/panel/local-seo.php';
$bkLocalExtra=json_decode((string)file_get_contents(__DIR__.'/panel/local-seo-extra.json'),true) ?: [];
$bkLocalEditorial=require __DIR__.'/panel/local-seo-editorial.php';

$bkPhoneDigits = preg_replace('/\D/', '', (string)($bkCMS['contact']['phone'] ?? '883133330'));
if (strlen($bkPhoneDigits)!==9) $bkPhoneDigits='883133330';
$bkPhoneText = substr($bkPhoneDigits,0,3).' '.substr($bkPhoneDigits,3,3).' '.substr($bkPhoneDigits,6,3);
$bkPhoneTel = '+48'.$bkPhoneDigits;
$bkWaDigits = preg_replace('/\D/', '', (string)($bkCMS['contact']['whatsapp'] ?? '883133330'));
if (strlen($bkWaDigits)!==9) $bkWaDigits='883133330';
$bkWaUrl='https://wa.me/48'.$bkWaDigits;
$bkFbUrl=(string)($bkCMS['contact']['facebook']??'https://www.facebook.com/bimmerkingz44');
if(!preg_match('~^https://(?:www\.)?facebook\.com/[A-Za-z0-9._/-]+/?$~D',$bkFbUrl))$bkFbUrl='https://www.facebook.com/bimmerkingz44';
$bkMapsUrl='https://maps.app.goo.gl/xSjbC2R5UNsBhAKN7';
$bkStreet='Folwarecka 44';$bkPostal='44-240';$bkCity='Żory';
$bkFullAddress=trim((string)($bkCMS['contact']['address']??''));
if($bkFullAddress==='')$bkFullAddress='Folwarecka 44, 44-240 Żory';
// Oddziel dane do schematu od wyświetlanego pełnego adresu.
$bkSchemaStreet=$bkStreet;
$bkSchemaCity=$bkCity;
$bkSchemaPostal=$bkPostal;

ob_start(function($html) use (&$bkCMS) {return bk_cms_render($html,$bkCMS);});

$bkFaq=require __DIR__.'/panel/service-faq.php';
$bkServiceExtended=is_file(__DIR__.'/panel/service-extended.php')?(require __DIR__.'/panel/service-extended.php'):[];
foreach($bkServiceExtended as $bkExtSlug=>$bkExt){foreach(($bkExt['faq']??[]) as $bkExtQa){$bkFaq[$bkExtSlug][]=$bkExtQa;}}
unset($bkExtSlug,$bkExt,$bkExtQa);
$bkContent=json_decode('{"remonty-silnikow": {"pl_h1": "Kiedy silnik BMW wymaga remontu?", "pl_p1": "Nadmierne zużycie oleju, niepokojące odgłosy, spadki ciśnienia oleju lub utrata kompresji wymagają diagnostyki, zanim ustalimy zakres naprawy.", "pl_h2": "Jak podchodzimy do naprawy", "pl_p2": "Rozpoznajemy przyczynę uszkodzenia, oceniamy stan elementów i dobieramy zakres remontu do konkretnej jednostki. Nie obiecujemy remontu bez wcześniejszych pomiarów.", "en_h1": "When is a BMW engine rebuild needed?", "en_p1": "Oil consumption, unusual noises, low oil pressure or compression issues should be diagnosed before defining the repair.", "en_h2": "Our approach", "en_p2": "We investigate damage, assess components and agree the scope of repair based on inspection and measurements."}, "diagnostyka": {"pl_h1": "Diagnostyka to więcej niż kasowanie błędów", "pl_p1": "Odczyt usterek jest początkiem. Analizujemy parametry pracy, objawy oraz powiązania między układami, aby znaleźć rzeczywistą przyczynę problemu.", "pl_h2": "Diagnostyka BMW ISTA", "pl_p2": "Wykorzystujemy narzędzia diagnostyczne BMW do testów, pomiarów i sprawdzenia działania podzespołów. Zakres badania zależy od zgłoszonych objawów.", "en_h1": "More than clearing fault codes", "en_p1": "Reading faults is only the beginning. We analyse operating data and symptoms to identify the underlying issue.", "en_h2": "BMW ISTA diagnostics", "en_p2": "We use BMW diagnostic tools for guided tests and system checks according to the symptoms."}, "elektronika-kodowanie": {"pl_h1": "Elektronika i sterowniki BMW", "pl_p1": "Błędy komunikacji, niedziałające wyposażenie lub nieprawidłowa praca modułów wymagają weryfikacji instalacji oraz konfiguracji.", "pl_h2": "Kodowanie i programowanie", "pl_p2": "Dobieramy działania do modelu, wyposażenia i sterowników samochodu. Przed zmianami sprawdzamy zgodność i stan systemów.", "en_h1": "BMW electrical systems", "en_p1": "Communication issues, faulty features and control modules require diagnosis of wiring and system configuration.", "en_h2": "Coding and programming", "en_p2": "Changes depend on vehicle generation, equipment and module compatibility."}, "skrzynie-biegow": {"pl_h1": "Objawy problemów ze skrzynią BMW", "pl_p1": "Szarpanie, opóźnione zmiany przełożeń lub komunikaty o awarii mogą mieć różne przyczyny. Diagnostyka pozwala określić dalszy plan naprawy.", "pl_h2": "Skrzynia i napęd", "pl_p2": "Sprawdzamy działanie przekładni i powiązanych układów napędowych, a zakres serwisu ustalamy po rozpoznaniu usterki.", "en_h1": "BMW transmission symptoms", "en_p1": "Jerks, shift delays and transmission warnings can have several causes. Diagnosis comes first.", "en_h2": "Gearbox and drivetrain", "en_p2": "We check the transmission and related drivetrain components before recommending a repair."}, "zawieszenie": {"pl_h1": "Precyzja prowadzenia BMW", "pl_p1": "Stuki, luzy, nierównomierne zużycie opon i pogorszenie prowadzenia mogą wynikać z wielu elementów układu jezdnego.", "pl_h2": "Co sprawdzamy", "pl_p2": "Weryfikujemy elementy zawieszenia, połączenia i stan mechaniczny samochodu, aby ustalić uzasadniony zakres prac.", "en_h1": "BMW driving dynamics", "en_p1": "Knocks, play and poor handling can result from wear across several suspension components.", "en_h2": "What we inspect", "en_p2": "We identify worn parts and recommend repairs based on the vehicle condition."}, "m-power": {"pl_h1": "BMW M wymaga precyzyjnego podejścia", "pl_p1": "Samochody M i mocne wersje silnikowe stawiają szczególne wymagania diagnostyce, chłodzeniu, smarowaniu i jakości serwisu.", "pl_h2": "Serwis i modyfikacje", "pl_p2": "Zakres prac dobieramy do konkretnego modelu, jego historii oraz przeznaczenia. Najpierw oceniamy stan techniczny.", "en_h1": "Precision for BMW M", "en_p1": "M cars and high-output engines require careful diagnostics and maintenance.", "en_h2": "Service and upgrades", "en_p2": "We assess the vehicle and its condition before defining repairs or modifications."}, "rozrzady": {"pl_h1": "Kiedy sprawdzić rozrząd BMW?", "pl_p1": "Nietypowe odgłosy z okolic rozrządu i nieprawidłowa praca silnika wymagają oceny. Sam dźwięk nie przesądza o przyczynie.", "pl_h2": "Diagnostyka i wymiana", "pl_p2": "Sprawdzamy objawy i stan układu, a następnie ustalamy potrzebny zakres prac zgodnie z konstrukcją silnika.", "en_h1": "When to check BMW timing components", "en_p1": "Unusual timing-chain sounds and running issues warrant inspection; symptoms alone do not determine the cause.", "en_h2": "Diagnosis and replacement", "en_p2": "We inspect the system and define appropriate work for the specific BMW engine."}}',true);
$services=[
 'remonty-silnikow'=>['REMONTY SILNIKÓW','ENGINE REBUILDS','Kompleksowe remonty, odbudowy i modernizacje jednostek.','Complete engine rebuilds, repairs and upgrades.','service-1.webp','engine'],
 'rozrzady'=>['ROZRZĄDY BMW','BMW TIMING SYSTEMS','Diagnostyka i wymiana elementów układu rozrządu w BMW.','Timing chain diagnostics and replacement.','editorial-detail.webp','engine'],
 'diagnostyka'=>['DIAGNOSTYKA KOMPUTEROWA','COMPUTER DIAGNOSTICS','Pełna diagnostyka, identyfikacja usterek i optymalizacja działania.','In-depth diagnostics and root-cause analysis.','service-2.webp','laptop'],
 'elektronika-kodowanie'=>['KODOWANIE I ELEKTRONIKA','CODING & ELECTRONICS','Programowanie, kodowanie wyposażenia i zaawansowana elektronika.','Coding, programming and advanced electronics.','service-3.webp','code'],
 'skrzynie-biegow'=>['SKRZYNIE I NAPĘD','TRANSMISSIONS','Serwis, naprawy i regeneracje skrzyń biegów oraz układu napędowego.','Service and repair of gearboxes and drivetrains.','service-4.webp','settings'],
 'zawieszenie'=>['ZAWIESZENIE I SERWIS','SUSPENSION & SERVICE','Diagnostyka, naprawy oraz kompleksowy serwis zawieszenia.','Diagnostics, repairs and suspension servicing.','service-5.webp','wrench'],
 'm-power'=>['SERWIS BMW M POWER','BMW M POWER SERVICE','Zaawansowany serwis jednostek sportowych i modyfikacje.','Advanced servicing of performance models.','service-6.webp','award'],
];
foreach($services as $bkSlug=>&$bkService){foreach([0,1,2,3] as $bkI){$bkKey='svc:'.$bkSlug.':'.$bkI;if(isset($bkCMS['services'][$bkKey]))$bkService[$bkI]=$bkCMS['services'][$bkKey];}}unset($bkService);
function e($s){return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function ico($name){
 $paths=[
 'phone'=>'<path d="M22 16.9v3a2 2 0 0 1-2.2 2 2 2 0 0 1-1.1-.3A19.8 19.8 0 0 1 2.4 5.3 2 2 0 0 1 2 4.2 2 2 0 0 1 4 2h3a2 2 0 0 1 2 1.7l.4 2.8a2 2 0 0 1-.6 1.7L7 10a16 16 0 0 0 7 7l1.8-1.8a2 2 0 0 1 1.7-.6l2.8.4a2 2 0 0 1 1.7 1.9z"/>',
 'map'=>'<path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/>',
 'crown'=>'<path d="m2 8 5 4 5-8 5 8 5-4-2 12H4L2 8Z"/><path d="M4 17h16"/>',
 'calendar'=>'<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4M17 3v4M3 10h18"/>',
 'laptop'=>'<rect x="4" y="3" width="16" height="13" rx="1.5"/><path d="M2 20h20M4 16l-2 4M20 16l2 4"/>',
 'engine'=>'<path d="M6 7h12v12H6zM9 7V4h6v3M10 19v2M14 19v2M3 10h3M3 16h3M18 10h3M18 16h3"/>',
 'code'=>'<path d="m8 5-6 7 6 7M16 5l6 7-6 7M14 3l-4 18"/>',
 'settings'=>'<circle cx="12" cy="12" r="3"/><path d="m19.4 15 .9 1.6-2 2-1.6-.9a8 8 0 0 1-2 .8l-.4 1.9h-2.8l-.4-1.9a8 8 0 0 1-2-.8l-1.6.9-2-2 .9-1.6a8 8 0 0 1-.8-2L3.7 12l1.9-.4a8 8 0 0 1 .8-2L5.5 8l2-2 1.6.9a8 8 0 0 1 2-.8l.4-1.9h2.8l.4 1.9a8 8 0 0 1 2 .8l1.6-.9 2 2-.9 1.6a8 8 0 0 1 .8 2l1.9.4-.4 2.8-1.9.4a8 8 0 0 1-.4 1.8Z"/>',
 'wrench'=>'<path d="M14 7a5 5 0 0 1 6-5l-3 3 2 2 3-3a5 5 0 0 1-5 6L7 20a3 3 0 0 1-4-4L14 7Z"/>',
 'award'=>'<path d="m12 2 2.7 5.5 6 .9-4.4 4.3 1 6-5.3-2.8-5.3 2.8 1-6L3.3 8.4l6-.9z"/>',
 'layers'=>'<path d="m12 2 10 6-10 6L2 8l10-6Zm-10 11 10 6 10-6M2 18l10 6 10-6"/>',
 'pulse'=>'<path d="M2 12h5l3-8 4 16 3-8h5"/>',
 'arrow'=>'<path d="M5 12h14M13 6l6 6-6 6"/>',
 'box'=>'<path d="m12 2 9 5-9 5-9-5 9-5Zm-9 5v10l9 5 9-5V7M12 12v10"/>',
 'check'=>'<path d="m4 12 5 5L20 6"/>',
 'message'=>'<path d="M21 12a8.5 8.5 0 0 1-12.4 7.6L3 21l1.4-5.4A8.5 8.5 0 1 1 21 12Z"/>',
 'search'=>'<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
 'doc'=>'<path d="M14 3H6v18h12V7l-4-4Z"/><path d="M14 3v4h4M9 13h6M9 17h6"/>',
 'chat'=>'<path d="M4 5h16v11H9l-5 4V5Z"/><path d="M8 10h8M8 13h5"/>',
 ];return '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round">'.($paths[$name]??$paths['arrow']).'</svg>';
}
// Jedna kanoniczna postać każdego URL: bez końcowego ukośnika (oprócz / i /en/).
$requestedPath=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH) ?: '/';
$normalizedPath='/'.trim(preg_replace('~/+~','/',$requestedPath),'/');
if($normalizedPath==='/index.php') $normalizedPath='/';
if($normalizedPath==='/en/index.php') $normalizedPath='/en/';
if($normalizedPath==='/en') $normalizedPath='/en/';
if($normalizedPath!==$requestedPath && in_array($_SERVER['REQUEST_METHOD']??'GET',['GET','HEAD'],true)){
    $query=$_SERVER['QUERY_STRING']??'';
    header('Location: '.$normalizedPath.($query!==''?'?'.$query:''),true,301);
    exit;
}
// Przeniesienie katalogu regionalnego na stronę docelową frazy głównej.
if($normalizedPath==='/obszar-obslugi'){
    header('Location: https://bimmerkingz.pl/serwis-bmw-slask'.(!empty($_SERVER['QUERY_STRING'])?'?'.$_SERVER['QUERY_STRING']:''),true,301);
    exit;
}
$path=$normalizedPath;$segments=array_values(array_filter(explode('/',$path)));$en=($segments[0]??'')==='en';if($en)array_shift($segments);$page=$segments[0]??'home';$slug=$segments[1]??'';
$bkLocalCity=($page==='serwis-bmw'&&isset($bkLocalCities[$slug]))?$bkLocalCities[$slug]:null;
$bkCityEditorial=$bkLocalCity?($bkLocalEditorial[$slug]??null):null;
$valid=['home','serwis','realizacje','poradniki','o-nas','kontakt','serwis-bmw-slask','serwis-bmw','dekoder-vin','polityka-prywatnosci'];if(!in_array($page,$valid)||count($segments)>2||(count($segments)>1&&!in_array($page,['serwis','realizacje','poradniki','serwis-bmw'],true))||($page==='serwis'&&$slug&&!isset($services[$slug]))||($page==='serwis-bmw'&&!$bkLocalCity)||($en&&in_array($page,['serwis-bmw-slask','serwis-bmw','dekoder-vin','polityka-prywatnosci'],true))){http_response_code(404);$page='404';}
$article=($page==='poradniki'&&$slug)?bk_post_find($slug):null; if($page==='poradniki'&&$slug&&!$article){http_response_code(404);$page='404';}
$project=($page==='realizacje'&&$slug)?bk_gallery_find($slug):null;if($page==='realizacje'&&$slug&&!$project){http_response_code(404);$page='404';}
// Nieistniejące tłumaczenia nie mogą odpowiadać HTTP 200: brak treści EN = prawdziwe 404.
if($en && $article && (trim((string)($article['title_en']??''))==='' || trim((string)($article['content_en']??''))==='')){http_response_code(404);$page='404';$article=null;}
if($en && $project && (trim((string)($project['title_en']??''))==='' || trim((string)($project['description_en']??''))==='')){http_response_code(404);$page='404';$project=null;}
$t=static function($pl,$eng) use ($en,&$bkCMS){$k=substr(sha1($pl),0,16);$lang=$en?'en':'pl';return (string)($bkCMS['texts'][$k][$lang]??($en?$eng:$pl));};$url=fn($s='')=>($en?'/en':'').'/'.ltrim($s,'/');$projects=bk_gallery_all();$articles=bk_posts_all();if($en){$projects=array_values(array_filter($projects,static fn($p)=>trim((string)($p['title_en']??''))!==''&&trim((string)($p['description_en']??''))!==''));$articles=array_values(array_filter($articles,static fn($a)=>trim((string)($a['title_en']??''))!==''&&trim((string)($a['content_en']??''))!==''));}$safePath='/'.implode('/',$segments);if($safePath==='/')$safePath='/';
$title=match($page){'home'=>$t('Specjalistyczny Serwis BMW Żory | BIMMERKINGZ','BMW Specialist Workshop Żory | BIMMERKINGZ'),'serwis'=> $slug ? ($services[$slug][$en?1:0].' | BIMMERKINGZ'): $t('Serwis BMW Żory, Śląsk | BIMMERKINGZ','BMW Service Żory | BIMMERKINGZ'),'realizacje'=>$t('Realizacje serwisu BMW Żory | BIMMERKINGZ','BMW Workshop Projects | BIMMERKINGZ'),'poradniki'=>$en?'BMW Guides & Technical Articles | BIMMERKINGZ':'Poradniki BMW – wiedza techniczna | BIMMERKINGZ','o-nas'=>$t('O nas — BIMMERKINGZ Serwis BMW','About BIMMERKINGZ'),'kontakt'=>$t('Kontakt Serwis BMW Żory | BIMMERKINGZ','Contact BIMMERKINGZ'),'serwis-bmw-slask'=>'Serwis BMW Śląsk | Remonty, diagnostyka — BIMMERKINGZ Żory','serwis-bmw'=>'Serwis BMW '.$bkLocalCity['name'].' — warsztat w Żorach | BIMMERKINGZ','dekoder-vin'=>'Dekoder VIN BMW i wycena serwisu po VIN | BIMMERKINGZ Żory','polityka-prywatnosci'=>'Polityka prywatności i cookies | BIMMERKINGZ',default=>'404 — BIMMERKINGZ'};
if($article)$title=($en?($article['title_en']?:$article['title']):$article['title']).' | BIMMERKINGZ';
if($project)$title=($en?($project['title_en']?:$project['title']):$project['title']).' | BIMMERKINGZ';
$description=$t('Specjalistyczny Serwis BMW w Żorach. Remonty silników, diagnostyka ISTA, skrzynie biegów, mechanika, elektronika i M Power. Tel. 883 133 330.','Independent BMW specialist workshop in Żory, Poland. Engine rebuilds, ISTA diagnostics, transmissions and BMW M service. Call +48 883 133 330.');if($page==='serwis'&&$slug)$description=$services[$slug][$en?3:2];
if($page==='dekoder-vin')$description='Bezpłatny dekoder VIN BMW: seria, model, silnik, wyposażenie seryjne i opcje SA/FA, ilości płynów, typowe usterki i orientacyjna wycena części OE/OEM z montażem w Żorach lub wysyłką.';
if($page==='polityka-prywatnosci')$description='Polityka prywatności i plików cookies serwisu BIMMERKINGZ w Żorach: administrator danych, cele przetwarzania, konto w dekoderze VIN i Twoje prawa.';
if($page==='serwis-bmw-slask')$description='Serwis BMW Śląsk — BIMMERKINGZ w Żorach. Diagnostyka ISTA, remonty silników, rozrządy, skrzynie, elektronika i BMW M. Umów wizytę: 883 133 330.';
if($page==='serwis-bmw')$description='BMW '.$bkLocalCity['name'].' — '.$bkCityEditorial['heading'].'. Serwis BIMMERKINGZ w Żorach, Folwarecka 44. Diagnostyka i naprawy po umówieniu terminu.';
if($article){$ad=$en?($article['seo_description_en']?:($article['excerpt_en']?:$article['excerpt'])):($article['seo_description']?:$article['excerpt']);$description=bk_article_excerpt($ad?:$article['content']);}
if($page==='poradniki'&&!$slug)$description=$en?'Practical BMW diagnostics, repair and maintenance guides by BIMMERKINGZ workshop in Żory.':'Poradniki BMW: diagnostyka, remonty silników, rozrządy i eksploatacja. Wiedza techniczna serwisu BIMMERKINGZ w Żorach.';
if($project){$pd=$en?($project['description_en']?:$project['description']):$project['description'];if($pd)$description=bk_excerpt($pd,155);}
$bkSeoKey=$page.($slug?'-'.$slug:'');
// Artykuły z panelu są niezależne od domyślnych metadanych działu.
$bkIsContentDetail=(bool)($article||$project);
$bkEnglishMissing=($en&&(($article&&(!trim((string)($article['title_en']??''))||!trim((string)($article['content_en']??''))))||($project&&(!trim((string)($project['title_en']??''))||!trim((string)($project['description_en']??''))))));
$bkLang=$en?'en':'pl';
if(!$bkIsContentDetail && isset($bkSeoDefaults[$bkSeoKey][$bkLang])) {
  $title=$bkSeoDefaults[$bkSeoKey][$bkLang]['title'];
  $description=$bkSeoDefaults[$bkSeoKey][$bkLang]['description'];
}
// CMS overrides are optional; empty values never erase the complete SEO defaults.
if(!$bkIsContentDetail && !empty($bkCMS['seo'][$bkSeoKey][$bkLang]['title']))$title=$bkCMS['seo'][$bkSeoKey][$bkLang]['title'];
if(!$bkIsContentDetail && !empty($bkCMS['seo'][$bkSeoKey][$bkLang]['description']))$description=$bkCMS['seo'][$bkSeoKey][$bkLang]['description'];
$host=strtolower(explode(':',$_SERVER['HTTP_HOST']??'')[0]);
$staging=!in_array($host,['bimmerkingz.pl','www.bimmerkingz.pl'],true);
$sitePath='/'.implode('/',$segments);
if($sitePath==='')$sitePath='/';
$plPath=$sitePath;
$enPath=($sitePath==='/'?'/en/':'/en'.$sitePath);
$canonical='https://bimmerkingz.pl'.(($en&&!$bkEnglishMissing)?$enPath:$plPath);
$plCanonical='https://bimmerkingz.pl'.$plPath;
$enCanonical='https://bimmerkingz.pl'.$enPath;
$bkHasEnglishDetail=!in_array($page,['serwis-bmw-slask','serwis-bmw','dekoder-vin','polityka-prywatnosci'],true)&&(!$bkIsContentDetail||($article?(!empty($article['title_en'])&&!empty($article['content_en'])):(!empty($project['title_en'])&&!empty($project['description_en']))));
// Jedno źródło prawdy: lokalizacje podstron SEO + Żory, bez duplikatów.
$bkAreaCities=array_values(array_unique(array_merge(['Żory'],array_column($bkLocalCities,'name'))));
$bkAreaServed=array_map(static fn(string $city):array=>['@type'=>'City','name'=>$city],$bkAreaCities);
$bkAreaServed[]=['@type'=>'AdministrativeArea','name'=>'województwo śląskie'];
$schema=['@context'=>'https://schema.org','@type'=>'AutoRepair','@id'=>'https://bimmerkingz.pl/#business','name'=>'BIMMERKINGZ','url'=>'https://bimmerkingz.pl/','telephone'=>$bkPhoneTel,'hasMap'=>$bkMapsUrl,'contactPoint'=>['@type'=>'ContactPoint','telephone'=>$bkPhoneTel,'contactType'=>'customer service','availableLanguage'=>['Polish','English']],'image'=>'https://bimmerkingz.pl/assets/editorial-cars.webp','address'=>['@type'=>'PostalAddress','streetAddress'=>$bkSchemaStreet,'addressLocality'=>$bkSchemaCity,'postalCode'=>$bkSchemaPostal,'addressCountry'=>'PL'],'sameAs'=>[$bkFbUrl],'areaServed'=>$bkAreaServed,'foundingDate'=>'2010','priceRange'=>'$$','description'=>'Niezależny, specjalistyczny serwis BMW w Żorach: diagnostyka ISTA, remonty silników, rozrządy, serwis skrzyń ZF i xDrive, elektronika i kodowanie, przeglądy z wpisem do elektronicznej książki serwisowej BMW (AOS).','knowsAbout'=>['BMW','Diagnostyka BMW ISTA','Wymiana rozrządu BMW N47, B47, N57','Serwis skrzyń ZF 8HP','xDrive VTG','Wpis do książki serwisowej BMW AOS'],'makesOffer'=>array_values(array_map(static fn(array $s,string $k):array=>['@type'=>'Offer','itemOffered'=>['@type'=>'Service','name'=>$s[0],'url'=>'https://bimmerkingz.pl/serwis/'.$k]],$services,array_keys($services)))];
$graph=[$schema];
if($page==='serwis-bmw')$graph[]=['@type'=>'Service','name'=>'Serwis BMW dla kierowców z '.$bkLocalCity['from'],'serviceType'=>'Specjalistyczny serwis BMW','provider'=>['@id'=>'https://bimmerkingz.pl/#business'],'areaServed'=>['@type'=>'City','name'=>$bkLocalCity['name']],'availableChannel'=>['@type'=>'ServiceChannel','serviceLocation'=>['@id'=>'https://bimmerkingz.pl/#business']]];
$graph[]=['@type'=>'WebSite','@id'=>'https://bimmerkingz.pl/#website','name'=>'BIMMERKINGZ','url'=>'https://bimmerkingz.pl/','inLanguage'=>['pl','en'],'publisher'=>['@id'=>'https://bimmerkingz.pl/#business']];
$graph[]=['@type'=>'WebPage','@id'=>$canonical.'#webpage','url'=>$canonical,'name'=>$title,'description'=>$description,'inLanguage'=>$en?'en':'pl','isPartOf'=>['@id'=>'https://bimmerkingz.pl/#website']];
if($page!=='home' && $page!=='404'){
  $crumb=[['@type'=>'ListItem','position'=>1,'name'=>$en?'Home':'Strona główna','item'=>'https://bimmerkingz.pl'.($en?'/en/':'/')]];
  if($page==='serwis-bmw')$crumb[]=['@type'=>'ListItem','position'=>2,'name'=>'Obszar obsługi','item'=>'https://bimmerkingz.pl/serwis-bmw-slask'];
  if($slug && in_array($page,['serwis','realizacje','poradniki'],true))$crumb[]=['@type'=>'ListItem','position'=>2,'name'=>($en?['serwis'=>'Services','realizacje'=>'Projects','poradniki'=>'Guides'][$page]:['serwis'=>'Serwis','realizacje'=>'Realizacje','poradniki'=>'Poradniki'][$page]),'item'=>'https://bimmerkingz.pl'.($en?'/en':'').'/'.$page];
  $crumb[]=['@type'=>'ListItem','position'=>count($crumb)+1,'name'=>$title,'item'=>$canonical];
  $graph[]=['@type'=>'BreadcrumbList','itemListElement'=>$crumb];
}
if($page==='serwis'&&$slug){$graph[]=['@type'=>'Service','name'=>$services[$slug][$en?1:0],'description'=>$services[$slug][$en?3:2],'serviceType'=>$services[$slug][$en?1:0],'provider'=>['@id'=>'https://bimmerkingz.pl/#business'],'areaServed'=>['@type'=>'AdministrativeArea','name'=>'województwo śląskie']];}
if($page==='serwis'&&$slug&&!empty($bkFaq[$slug])){$fa=[];foreach($bkFaq[$slug] as $qa){$fa[]=['@type'=>'Question','name'=>$qa[$en?2:0],'acceptedAnswer'=>['@type'=>'Answer','text'=>$qa[$en?3:1]]];}$graph[]=['@type'=>'FAQPage','mainEntity'=>$fa];}
$bkPageFaq=[];
if($page==='serwis-bmw-slask')$bkPageFaq=[
 ['Czy BIMMERKINGZ ma oddział w Katowicach, Gliwicach albo Rybniku?','Nie. Jedyny warsztat znajduje się w Żorach przy Folwareckiej 44. Miasta wymienione na stronie oznaczają obszar, z którego przyjeżdżają klienci.'],
 ['Czy przed przyjazdem trzeba umówić termin?','Tak, najlepiej wcześniej zadzwonić pod numer 883 133 330 lub napisać na WhatsApp, opisać problem i podać VIN.'],
 ['Czy można otrzymać wycenę remontu silnika przez telefon?','Możemy wstępnie omówić zakres prac i podać orientacyjne widełki, ale dokładna diagnoza i kosztorys zależą od pomiarów i oględzin silnika.'],
 ['Czy wykonujecie przeglądy z wpisem do książki serwisowej BMW?','Tak. Po przeglądzie i wymianie oleju wykonujemy elektroniczny wpis do książki serwisowej BMW (AOS), widoczny w iDrive i historii pojazdu.'],
];
if($page==='dekoder-vin')$bkPageFaq=[
 ['Skąd wziąć numer VIN BMW?','17-znakowy VIN znajdziesz w dowodzie rejestracyjnym (pole E), pod przednią szybą po stronie kierowcy, na słupku drzwi oraz w menu iDrive (Informacje o pojeździe). Do dekodera wystarczy 7 ostatnich znaków (np. D967945) — po nich auto rozpoznaje katalog części BMW i pokazuje oryginalne dane fabryczne: serię, typ, model, nadwozie, przekładnię, silnik, datę produkcji, wyposażenie seryjne, opcje SA/FA i ilości płynów.'],
 ['Czy dekoder VIN BMW jest bezpłatny?','Tak. Po założeniu konta (e-mail, telefon, hasło) możesz sprawdzić do 3 nowych numerów VIN dziennie. Wcześniej sprawdzone VIN-y otwierasz bez limitu.'],
 ['Czym różnią się części OE od OEM?','OE to oryginalne części z logo BMW. OEM to części tych samych producentów, którzy dostarczają je na linię fabryczną (np. ZF, Iwis, INA, Mahle, Mann, Lemförder), sprzedawane pod własną marką — zwykle taniej przy tej samej specyfikacji.'],
 ['Czy mogę kupić same części dobrane po VIN?','Tak. Wybierz tryb „Sam zestaw części” — skompletujemy części OE lub OEM po VIN do odbioru w Żorach lub z wysyłką.'],
];
if($bkPageFaq){$fa=[];foreach($bkPageFaq as $qa){$fa[]=['@type'=>'Question','name'=>$qa[0],'acceptedAnswer'=>['@type'=>'Answer','text'=>$qa[1]]];}$graph[]=['@type'=>'FAQPage','mainEntity'=>$fa];}
if($page==='dekoder-vin')$graph[]=['@type'=>'WebApplication','name'=>'Dekoder VIN BMW i wycena serwisu — BIMMERKINGZ','url'=>'https://bimmerkingz.pl/dekoder-vin','applicationCategory'=>'UtilitiesApplication','operatingSystem'=>'Any','offers'=>['@type'=>'Offer','price'=>'0','priceCurrency'=>'PLN'],'provider'=>['@id'=>'https://bimmerkingz.pl/#business']];
if($article){$graph[]=['@type'=>'Article','@id'=>$canonical.'#article','headline'=>$en?($article['title_en']?:$article['title']):$article['title'],'description'=>$description,'datePublished'=>$article['created']??null,'dateModified'=>$article['modified']??($article['created']??null),'inLanguage'=>$en?'en':'pl','author'=>['@id'=>'https://bimmerkingz.pl/#business'],'publisher'=>['@id'=>'https://bimmerkingz.pl/#business'],'mainEntityOfPage'=>['@id'=>$canonical.'#webpage']];}
if($project){$graph[]=['@type'=>'Article','headline'=>$en?($project['title_en']?:$project['title']):$project['title'],'description'=>$description,'datePublished'=>$project['created']??null,'inLanguage'=>$en?'en':'pl','author'=>['@id'=>'https://bimmerkingz.pl/#business'],'mainEntityOfPage'=>$canonical];}
// Nie publikujemy fałszywych dat artykułów ani tłumaczeń, których nie ma.
foreach($graph as &$bkNode){foreach(['datePublished','dateModified'] as $bkDateKey){if(array_key_exists($bkDateKey,$bkNode)&&(!is_string($bkNode[$bkDateKey])||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$bkNode[$bkDateKey])))unset($bkNode[$bkDateKey]);}}unset($bkNode);
// Odpowiedni obraz Open Graph dla usługi, artykułu lub realizacji — zamiast jednego ogólnego zdjęcia.
$bkOgImage='https://bimmerkingz.pl/assets/editorial-cars.webp';
if($page==='serwis' && $slug && isset($services[$slug][4])) $bkOgImage='https://bimmerkingz.pl/assets/'.$services[$slug][4];
if($project && !empty($project['photos'][0]) && preg_match('/^[a-zA-Z0-9._-]+$/D',(string)$project['photos'][0])) $bkOgImage='https://bimmerkingz.pl/media/realizacje/'.rawurlencode((string)$project['photos'][0]);
if($article && !empty($article['image']) && preg_match('/^[a-zA-Z0-9._-]+$/D',(string)$article['image'])) $bkOgImage='https://bimmerkingz.pl/media/poradniki/'.rawurlencode((string)$article['image']);
$seoGraph=['@context'=>'https://schema.org','@graph'=>($page==='404'?[]:$graph)];

/** Lekki renderer treści poradników: ## nagłówki, listy, tabele |a|b|, **pogrubienie**, [link](/ścieżka). Najpierw escapowanie. */
function bk_md_inline(string $s): string {
  $s=e($s);
  $s=preg_replace('/\*\*(.+?)\*\*/u','<strong>$1</strong>',$s)??$s;
  return preg_replace_callback('/\[([^\]]+)\]\((\/[A-Za-z0-9\/._#?=&;-]*|https:\/\/bimmerkingz\.pl\/[A-Za-z0-9\/._#?=&;-]*)\)/u',static fn($m)=>'<a href="'.$m[2].'">'.$m[1].'</a>',$s)??$s;
}
function bk_codes(string $html): string {
  // Kody silników BMW (N47, B47D20B, B58TU, S58…) w JetBrains Mono — tylko w tekście, nigdy w atrybutach tagów.
  return preg_replace_callback('/>([^<]+)</u',static fn($m)=>'>'.(preg_replace('/(?<![\\w-])([NBMS]\d{2}(?:TU\d?|[A-Z]\d{2}[A-Z]?)?)(?![\\w-])/u','<span class="nk-code">$1</span>',$m[1])??$m[1]).'<',$html)??$html;
}
function bk_md(string $text): string {
  $blocks=preg_split('/\n\s*\n/u',str_replace("\r\n","\n",trim($text)))?:[];$out='';
  foreach($blocks as $block){
    $lines=array_values(array_filter(array_map('trim',explode("\n",$block)),static fn($l)=>$l!==''));
    if(!$lines)continue;
    if(count($lines)===1&&preg_match('/^(#{2,3})\s+(.+)$/u',$lines[0],$m)){$tag=strlen($m[1])===2?'h2':'h3';$out.='<'.$tag.'>'.bk_md_inline($m[2]).'</'.$tag.'>';continue;}
    if(str_starts_with($lines[0],'|')){
      $rows=[];foreach($lines as $l){if(preg_match('/^\|\s*:?-{2,}/',$l))continue;$rows[]=array_map('trim',explode('|',trim($l,'| ')));}
      $html='<div class="nk-table-wrap"><table class="nk-table"><thead><tr>';foreach(array_shift($rows) as $c)$html.='<th scope="col">'.bk_md_inline($c).'</th>';$html.='</tr></thead><tbody>';
      foreach($rows as $r){$html.='<tr>';foreach($r as $i=>$c)$html.=($i===0?'<th scope="row">':'<td>').bk_md_inline($c).($i===0?'</th>':'</td>');$html.='</tr>';}
      $out.=$html.'</tbody></table></div>';continue;
    }
    if(preg_match('/^- /',$lines[0])){$out.='<ul class="nk-list">';foreach($lines as $l)$out.='<li>'.bk_md_inline(preg_replace('/^- /','',$l)??$l).'</li>';$out.='</ul>';continue;}
    if(preg_match('/^\d+\. /',$lines[0])){$out.='<ol class="nk-list">';foreach($lines as $l)$out.='<li>'.bk_md_inline(preg_replace('/^\d+\. /','',$l)??$l).'</li>';$out.='</ol>';continue;}
    $out.='<p>'.implode('<br>',array_map('bk_md_inline',$lines)).'</p>';
  }
  return bk_codes($out);
}
/** Widoczne okruszki (breadcrumbs). $items: [[etykieta, url|null], ...] */
function nk_crumbs(array $items): string {
  $h='<nav class="nk-crumbs" aria-label="Ścieżka nawigacji"><ol>';
  foreach($items as $i=>[$label,$href]){$h.='<li>'.($href&&$i<count($items)-1?'<a href="'.e($href).'">'.e($label).'</a>':'<span aria-current="page">'.e($label).'</span>').'</li>';}
  return $h.'</ol></nav>';
}
$bkHome=$en?'Home':'Strona główna';
$bkSvcLabel=$en?'BMW Service':'Serwis BMW';
$bkWaQuote=$bkWaUrl.'?text='.rawurlencode($en?'Hello, I would like a BMW quote. My VIN: ':'Dzień dobry, proszę o wycenę serwisu BMW. Mój numer VIN: ');
$bkNav=[
  ['serwis',$t('SERWIS BMW','BMW SERVICE'),$url('serwis')],
  ['dekoder-vin',$en?'VIN DECODER':'DEKODER VIN I WYCENA','/dekoder-vin'],
  ['realizacje',$t('REALIZACJE','PROJECTS'),$url('realizacje')],
  ['poradniki',$en?'GUIDES':'PORADNIKI',$url('poradniki')],
  ['o-nas',$t('O NAS','ABOUT'),$url('o-nas')],
  ['kontakt',$t('KONTAKT','CONTACT'),$url('kontakt')],
];
$bkNavActive=in_array($page,['serwis-bmw','serwis-bmw-slask'],true)?'serwis':$page;
/** Blok: przeglądy i wymiana oleju z wpisem do książki serwisowej BMW (AOS). */
$bkAos=static function(string $tone='nk-light') use ($en,$t,$bkWaQuote,$url,$bkPhoneTel,$bkPhoneText): string {
  ob_start();?>
<section class="nk-section <?=e($tone)?> nk-aos" aria-labelledby="nk-aos-title">
 <div class="nk-shell nk-aos-grid">
  <div>
   <span class="nk-eyebrow"><?=$t('Przeglądy okresowe i wymiana oleju','Scheduled servicing & oil changes')?></span>
   <h2 id="nk-aos-title"><?=$t('Przegląd z wpisem do elektronicznej książki serwisowej BMW (AOS)','Servicing with an entry in the BMW digital service book (AOS)')?></h2>
   <p><?=$t('Wykonujemy wymiany oleju i przeglądy okresowe zgodnie z normami BMW, a każdą usługę dokumentujemy oficjalnym wpisem do elektronicznej książki serwisowej BMW (AOS). Wpis jest widoczny w iDrive i w historii pojazdu — tak samo jak po wizycie w ASO — co chroni wartość Twojego BMW przy sprzedaży.','We carry out oil changes and scheduled maintenance to BMW standards and record every job in the official BMW digital service book (AOS). The entry is visible in iDrive and in the vehicle history, just like after a dealer visit.')?></p>
   <div class="nk-actions"><a class="nk-btn nk-btn-primary" href="/dekoder-vin"><?=$t('Wycena serwisu olejowego po VIN','Oil service quote by VIN')?></a><a class="nk-btn nk-btn-outline" href="<?=e($bkWaQuote)?>" target="_blank" rel="noopener noreferrer"><?=ico('message')?> <?=$t('Umów przegląd na WhatsApp','Book via WhatsApp')?></a></div>
  </div>
  <ol class="nk-steps">
   <li><strong><?=$t('Olej i filtry wg normy BMW','Oil & filters to BMW spec')?></strong><span><?=$t('Olej Longlife właściwy dla silnika, filtr oleju, w razie potrzeby filtry powietrza, kabinowy i paliwa, świece.','Correct Longlife oil for the engine, oil filter and, if due, air, cabin and fuel filters, spark plugs.')?></span></li>
   <li><strong><?=$t('Kontrola w ISTA i reset CBS','ISTA check & CBS reset')?></strong><span><?=$t('Odczyt pamięci błędów, kontrola terminów CBS i ich reset po wykonanych czynnościach.','Fault memory read-out, CBS due dates checked and reset after the work.')?></span></li>
   <li><strong><?=$t('Wpis AOS widoczny w iDrive','AOS entry visible in iDrive')?></strong><span><?=$t('Elektroniczny wpis do książki serwisowej BMW z datą, przebiegiem i zakresem prac.','Digital BMW service book entry with date, mileage and scope of work.')?></span></li>
  </ol>
 </div>
</section>
<?php return (string)ob_get_clean();};
$bkFaqBlock=static function(array $faq,string $title) use ($en): string {
  if(!$faq)return '';ob_start();?>
<section class="nk-section nk-white" aria-labelledby="nk-faq-title"><div class="nk-shell nk-narrow"><span class="nk-eyebrow"><?=$en?'Frequent questions':'Najczęstsze pytania'?></span><h2 id="nk-faq-title"><?=e($title)?></h2><div class="nk-faq"><?php foreach($faq as $qa):?><details><summary><?=e($qa[0])?></summary><p><?=e($qa[1])?></p></details><?php endforeach;?></div></div></section>
<?php return (string)ob_get_clean();};
?><!doctype html><html lang="<?=$en?'en':'pl'?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#0B0C0E"><meta name="color-scheme" content="dark"><title><?=e($title)?></title><meta name="description" content="<?=e($description)?>"><meta name="robots" content="<?=($staging||$page==='404'||$bkEnglishMissing)?'noindex,follow':'index,follow'?>"><?php if($page!=='404'):?><link rel="canonical" href="<?=e($canonical)?>"><link rel="alternate" hreflang="pl" href="<?=e($plCanonical)?>"><?php if($bkHasEnglishDetail):?><link rel="alternate" hreflang="en" href="<?=e($enCanonical)?>"><?php endif;?><link rel="alternate" hreflang="x-default" href="<?=e($plCanonical)?>"><?php endif;?><meta property="og:type" content="<?=($article||$project)?'article':'website'?>"><meta property="og:locale" content="<?=$en?'en_GB':'pl_PL'?>"><meta property="og:url" content="<?=e($canonical)?>"><meta property="og:title" content="<?=e($title)?>"><meta property="og:description" content="<?=e($description)?>"><meta property="og:image" content="<?=e($bkOgImage)?>"><meta name="twitter:card" content="summary_large_image"><meta property="og:image:alt" content="BIMMERKINGZ — <?=$en?'BMW specialist workshop in Żory':'specjalistyczny serwis BMW w Żorach'?>"><meta property="og:site_name" content="BIMMERKINGZ"><link rel="icon" href="/assets/favicon.svg" type="image/svg+xml"><link rel="preload" href="/assets/fonts/plus-jakarta-sans-latin-700-normal.woff2" as="font" type="font/woff2" crossorigin><link rel="preload" href="/assets/fonts/plus-jakarta-sans-latin-400-normal.woff2" as="font" type="font/woff2" crossorigin><?php if($page==='home'):?><link rel="preload" as="image" href="/assets/hero-warsztat.webp" media="(min-width:701px)"><?php endif;?><link rel="stylesheet" href="/assets/bk-motorsport.css?v=20261219"><script type="application/ld+json"><?=json_encode($seoGraph,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?></script></head>
<body class="nk page-<?=e($page)?><?=$slug?' detail-view service-'.e($slug):''?>">
<a class="nk-skip" href="#main"><?=$en?'Skip to content':'Przejdź do treści'?></a>
<header class="nk-header"><div class="nk-shell nk-header-inner">
 <a class="nk-brand" href="<?=$url()?>" aria-label="BIMMERKINGZ — <?=$en?'home page':'strona główna'?>"><strong>BIMMERKINGZ</strong><span><?=$t('Specjalistyczny Serwis BMW • Żory','BMW Specialist Workshop • Żory')?></span></a>
 <nav id="nk-nav" class="nk-nav" data-nav aria-label="<?=$en?'Main menu':'Menu główne'?>"><?php foreach($bkNav as [$key,$label,$href]):?><a href="<?=e($href)?>"<?=$bkNavActive===$key?' aria-current="page"':''?><?=$key==='dekoder-vin'?' class="nk-nav-accent"':''?>><?=e($label)?></a><?php endforeach;?><a class="nk-nav-phone" href="<?=e('tel:'.$bkPhoneTel)?>"><?=ico('phone')?> <?=e($bkPhoneText)?></a></nav>
 <div class="nk-header-tools"><a class="nk-call" href="<?=e('tel:'.$bkPhoneTel)?>"><?=ico('phone')?> <span><?=e($bkPhoneText)?></span></a><div class="nk-lang"><a class="<?=$en?'':'is-current'?>" href="<?=e($sitePath)?>" hreflang="pl">PL</a> <span aria-hidden="true">|</span> <a class="<?=$en?'is-current':''?>" href="<?=e(in_array($page,['serwis-bmw-slask','serwis-bmw','dekoder-vin','polityka-prywatnosci'],true)?'/en/':'/en'.($safePath==='/'?'/':$safePath))?>" hreflang="en">EN</a></div><button class="nk-burger" type="button" data-menu aria-controls="nk-nav" aria-expanded="false" aria-label="<?=$t('Otwórz menu','Open menu')?>"><span></span><span></span><span></span></button></div>
</div></header>
<?php if($page==='home'): ?>
<main id="main">
<section class="nk-hero" aria-labelledby="nk-hero-title"><div class="nk-shell nk-hero-grid">
 <div class="nk-hero-copy">
  <span class="nk-eyebrow"><?=$t('Specjalistyczny Serwis BMW • Od 2010 roku','BMW Specialist Workshop • Since 2010')?></span>
  <h1 id="nk-hero-title"><?=$t('SPECJALISTYCZNY SERWIS I REMONTY SILNIKÓW BMW','SPECIALIST BMW SERVICE AND ENGINE REBUILDS')?></h1>
  <p class="nk-lead"><?=$t('Diagnostyka ISTA, rozrządy i remonty silników, dekoder wyposażenia po VIN, dobór części OE/OEM oraz wpisy do elektronicznej książki serwisowej BMW (AOS). Niezależny warsztat w Żorach dla kierowców z całego Śląska.','ISTA diagnostics, timing chains and engine rebuilds, VIN equipment decoding, OE/OEM parts sourcing and entries in the BMW digital service book (AOS). An independent workshop in Żory, Silesia.')?></p>
  <div class="nk-actions"><a class="nk-btn nk-btn-primary" href="/dekoder-vin"><?=ico('search')?> <?=$t('Dekoder VIN i Wycena Serwisu','VIN Decoder & Service Quote')?></a><button type="button" class="nk-btn nk-btn-outline-light" data-advisor-open><?=ico('chat')?> <?=$t('Porozmawiaj z Doradcą AI','Talk to the AI Advisor')?></button></div>
  <ul class="nk-hero-facts"><li><strong>2010</strong> <span><?=$t('od tego roku tylko BMW','BMW only since then')?></span></li><li><strong>ISTA</strong> <span><?=$t('diagnostyka fabryczna','factory diagnostics')?></span></li><li><strong>AOS</strong> <span><?=$t('wpis do książki BMW','BMW service book entry')?></span></li></ul>
 </div>
 <figure class="nk-hero-media"><picture><source media="(max-width:700px)" srcset="/assets/hero-warsztat-600.webp"><img src="/assets/hero-warsztat.webp" width="928" height="1131" alt="<?=$t('BMW X5 M50d na podnośniku w warsztacie BIMMERKINGZ w Żorach','BMW X5 M50d on a lift at the BIMMERKINGZ workshop in Żory')?>" fetchpriority="high"></picture><figcaption><?=$t('Warsztat BIMMERKINGZ','BIMMERKINGZ workshop')?> · <?=e($bkFullAddress)?></figcaption></figure>
</div></section>
<section class="nk-strip" aria-label="<?=$t('Najważniejsze informacje','Key facts')?>"><div class="nk-shell nk-strip-grid">
 <div><?=ico('map')?> <span><strong><?=$t('Żory, woj. śląskie','Żory, Silesia')?></strong> <a href="<?=e($bkMapsUrl)?>" target="_blank" rel="noopener noreferrer"><?=e($bkFullAddress)?> ↗</a></span></div>
 <div><?=ico('award')?> <span><strong><?=$t('Od 2010 roku','Since 2010')?></strong> <small><?=$t('Wyłącznie samochody BMW','BMW vehicles only')?></small></span></div>
 <div><?=ico('laptop')?> <span><strong><?=$t('Diagnostyka ISTA','ISTA diagnostics')?></strong> <small><?=$t('Testy, pomiary, kodowanie','Tests, measurements, coding')?></small></span></div>
 <div><?=ico('doc')?> <span><strong><?=$t('Wpis AOS','AOS entry')?></strong> <small><?=$t('Elektroniczna książka BMW','BMW digital service book')?></small></span></div>
</div></section>
<section id="serwis" class="nk-section nk-white" aria-labelledby="nk-services-title"><div class="nk-shell">
 <div class="nk-section-head"><div><span class="nk-eyebrow"><?=$t('Oferta serwisu','What we do')?></span><h2 id="nk-services-title"><?=$t('Kompleksowy serwis BMW w Żorach','Complete BMW service in Żory')?></h2></div><p><?=$t('Od diagnostyki ISTA po remonty silników i serwis skrzyń. Części dobieramy po VIN — oryginał OE BMW lub zamiennik pierwszego montażu OEM.','From ISTA diagnostics to engine rebuilds and gearbox service. Parts matched by VIN — genuine OE BMW or OEM first-fit.')?></p></div>
 <div class="nk-service-grid"><?php foreach($services as $key=>$s):?><a class="nk-service" href="<?=$url('serwis/'.$key)?>"><img src="/assets/<?=e($s[4])?>?v=audyt3" loading="lazy" width="502" height="502" alt=""><span class="nk-service-body"><?=ico($s[5])?> <h3><?=e($s[$en?1:0])?></h3> <span class="nk-service-desc"><?=e($s[$en?3:2])?></span> <span class="nk-more"><?=$t('Zobacz zakres','View details')?> →</span></span></a><?php endforeach;?></div>
</div></section>
<?=$bkAos()?>
<section class="nk-section nk-dark" aria-labelledby="nk-vin-title"><div class="nk-shell nk-split">
 <div><span class="nk-eyebrow"><?=$t('Narzędzie online','Online tool')?></span><h2 id="nk-vin-title"><?=$t('Dekoder VIN i wycena serwisu','VIN decoder & service quote')?></h2><p><?=$t('Wpisz 7 ostatnich znaków VIN lub pełny 17-znakowy VIN, a zobaczysz oryginalne dane z katalogu BMW: serię, typ, model, nadwozie, przekładnię, silnik, datę produkcji, wyposażenie seryjne, opcje SA/FA i ilości płynów — z możliwością pobrania specyfikacji w PDF. Do tego bolączki Twojego silnika i orientacyjne widełki cen: oryginał OE BMW lub zamiennik OEM, z montażem w Żorach albo jako sam zestaw części.','Enter the last 7 VIN characters or the full 17-character VIN to see original BMW catalogue data — series, type, model, body, gearbox, engine, build date, standard equipment, SA/FA options and fluid capacities — with a PDF download — plus known engine issues and indicative price ranges for OE or OEM parts, fitted in Żory or shipped.')?></p><form class="nk-vin-quick" action="/dekoder-vin" method="get" role="search"><label for="nk-home-vin" class="nk-sr"><?=$t('Numer VIN','VIN number')?></label><input id="nk-home-vin" name="vin" maxlength="17" autocomplete="off" spellcheck="false" placeholder="<?=$t('Np. D967945 lub WBA…','E.g. D967945 or WBA…')?>" pattern="(?:[A-HJ-NPR-Za-hj-npr-z0-9]{7}|[A-HJ-NPR-Za-hj-npr-z0-9]{17})" title="<?=$t('7 ostatnich znaków VIN lub pełny 17-znakowy VIN','Last 7 VIN characters or full 17-character VIN')?>" required><button class="nk-btn nk-btn-primary" type="submit"><?=ico('search')?> <?=$t('Sprawdź VIN','Check VIN')?></button></form><p class="nk-vin-hint"><?=$t('Wpisz 7 ostatnich znaków VIN lub pełny 17-znakowy VIN (dowód rejestracyjny, pole E).','Enter the last 7 VIN characters or the full 17-character VIN (registration document, field E).')?></p></div>
 <ul class="nk-checklist"><li><?=ico('check')?> <?=$t('Seria, typ, model, nadwozie, przekładnia, silnik, data produkcji','Series, type, model, body, gearbox, engine, build date')?></li><li><?=ico('check')?> <?=$t('Wyposażenie seryjne, opcje SA/FA i ilości płynów — z wyszukiwarką i PDF','Standard equipment, SA/FA options and fluid capacities — with search and PDF')?></li><li><?=ico('check')?> <?=$t('Bolączki i zalecenia dla silnika i skrzyni','Known issues for your engine and gearbox')?></li><li><?=ico('check')?> <?=$t('Widełki: części + montaż lub same części','Price ranges: parts + fitting or parts only')?></li></ul>
</div></section>
<?php if($projects): ?><section id="realizacje" class="nk-section nk-white" aria-labelledby="nk-projects-title"><div class="nk-shell"><div class="nk-section-head"><div><span class="nk-eyebrow"><?=$t('Realizacje','Projects')?></span><h2 id="nk-projects-title"><?=$t('Prace z naszego warsztatu','Work from our workshop')?></h2></div><a class="nk-btn nk-btn-outline" href="<?=$url('realizacje')?>"><?=$t('Wszystkie realizacje','All projects')?> →</a></div>
<div class="nk-project-grid"><?php foreach(array_slice($projects,0,4) as $item):$ph=$item['photos'][0]??'';if(!$ph)continue;?><a href="<?=e(bk_project_url($item,$en))?>" class="nk-project"><img src="/media/realizacje/<?=e(rawurlencode($ph))?>" loading="lazy" alt=""><span><?=e($en?($item['title_en']?:$item['title']):$item['title'])?> →</span></a><?php endforeach;?></div></div></section><?php endif; ?>
<section class="nk-section nk-light" aria-labelledby="nk-why-title"><div class="nk-shell"><span class="nk-eyebrow"><?=$t('Nasze podejście','Our approach')?></span><h2 id="nk-why-title"><?=$t('Dlaczego BIMMERKINGZ?','Why BIMMERKINGZ?')?></h2><div class="nk-why-grid">
 <article><?=ico('settings')?> <h3><?=$t('Jedna marka — pełne skupienie','One brand — total focus')?></h3> <p><?=$t('Od 2010 roku zajmujemy się wyłącznie BMW. Znamy typowe usterki silników N, B i M oraz skrzyń ZF i xDrive.','Since 2010 we have worked on BMW only, from N and B engines to M models, ZF gearboxes and xDrive.')?></p></article>
 <article><?=ico('pulse')?> <h3><?=$t('Realna diagnostyka','Proper diagnostics')?></h3> <p><?=$t('Diagnostyka ISTA, pomiary i testy prowadzone — szukamy przyczyny, a nie wymieniamy części na próbę.','ISTA diagnostics, measurements and guided tests — we find the cause instead of guessing with parts.')?></p></article>
 <article><?=ico('doc')?> <h3><?=$t('Dokumentacja i wpis AOS','Documentation & AOS entry')?></h3> <p><?=$t('Przejrzysty zakres prac, części OE lub OEM dobrane po VIN i elektroniczny wpis do książki serwisowej BMW.','Clear scope of work, OE or OEM parts matched by VIN and a digital BMW service book entry.')?></p></article>
</div></div></section>
<?php if($articles):?><section class="nk-section nk-white" aria-labelledby="nk-guides-title"><div class="nk-shell"><div class="nk-section-head"><div><span class="nk-eyebrow"><?=$t('Wiedza techniczna','Technical knowledge')?></span><h2 id="nk-guides-title"><?=$t('Poradniki BMW','BMW guides')?></h2></div><a href="<?=$url('poradniki')?>" class="nk-btn nk-btn-outline"><?=$t('Wszystkie poradniki','All guides')?> →</a></div><div class="nk-article-grid"><?php foreach(array_slice($articles,0,3) as $item):?><a class="nk-article-card" href="<?=e(bk_article_url($item,$en))?>"><small><?=e($item['created']??'')?></small> <h3><?=e($en?($item['title_en']?:$item['title']):$item['title'])?></h3> <p><?=e($en?($item['excerpt_en']?:$item['excerpt']):$item['excerpt'])?></p> <span class="nk-more"><?=$t('Czytaj poradnik','Read guide')?> →</span></a><?php endforeach;?></div></div></section><?php endif;?>
<section class="nk-section nk-light" aria-labelledby="nk-about-title"><div class="nk-shell nk-split">
 <div><span class="nk-eyebrow"><?=$t('O nas','About us')?></span><h2 id="nk-about-title"><?=$t('Niezależny serwis BMW w Żorach','Independent BMW workshop in Żory')?></h2><p><?=$t('BIMMERKINGZ to niezależny, specjalistyczny serwis BMW. Od 2010 roku zajmujemy się diagnostyką, naprawami i wymagającymi remontami silników. Stawiamy na wiedzę techniczną, rzetelną diagnozę i konkretną rozmowę z klientem.','BIMMERKINGZ is an independent BMW specialist. Since 2010 we have focused on diagnostics, repairs and complex engine rebuilds.')?></p><div class="nk-actions"><a class="nk-btn nk-btn-outline" href="<?=$url('o-nas')?>"><?=$t('Poznaj nas','About BIMMERKINGZ')?> →</a><a class="nk-btn nk-btn-ghost-dark" href="<?=e($bkFbUrl)?>" target="_blank" rel="noopener noreferrer"><?=$t('Warsztat na Facebooku','Workshop on Facebook')?> ↗</a></div></div>
 <img class="nk-rounded-none" src="/assets/editorial-cars.webp" loading="lazy" width="1290" height="550" alt="<?=$t('Samochody BMW w serwisie BIMMERKINGZ','BMW cars at BIMMERKINGZ')?>">
</div></section>
<?php elseif($page==='serwis'&&!$slug): ?>
<main id="main">
<section class="nk-pagehead"><div class="nk-shell"><?=nk_crumbs([[$bkHome,$url()],[$bkSvcLabel,null]])?><span class="nk-eyebrow"><?=$t('Serwis BMW • Żory i Śląsk','BMW service • Żory, Silesia')?></span><h1><?=$t('KOMPLEKSOWY SERWIS BMW — ŻORY I ŚLĄSK','COMPLETE BMW SERVICE — ŻORY, SILESIA')?></h1><p class="nk-lead"><?=$t('Diagnoza, naprawa i obsługa BMW: od przeglądu z wpisem AOS po remont silnika. Wszystkie prace wykonujemy w warsztacie przy ul. Folwareckiej 44 w Żorach.','Diagnosis, repair and maintenance for BMW, from AOS-recorded servicing to engine rebuilds — all at our workshop in Żory.')?></p></div></section>
<section class="nk-section nk-white"><div class="nk-shell"><div class="nk-service-grid"><?php foreach($services as $key=>$s):?><a class="nk-service" href="<?=$url('serwis/'.$key)?>"><img src="/assets/<?=e($s[4])?>?v=audyt3" alt="" loading="lazy" width="502" height="502"><span class="nk-service-body"><?=ico($s[5])?> <h2><?=e($s[$en?1:0])?></h2> <span class="nk-service-desc"><?=e($s[$en?3:2])?></span> <span class="nk-more"><?=$t('Zobacz zakres','View details')?> →</span></span></a><?php endforeach;?></div></div></section>
<?=$bkAos()?>
<?php elseif($page==='serwis'&&$slug): $s=$services[$slug];$bkSvcName=$s[$en?1:0];?>
<main id="main">
<section class="nk-pagehead"><div class="nk-shell"><?=nk_crumbs([[$bkHome,$url()],[$bkSvcLabel,$url('serwis')],[$bkSvcName,null]])?><span class="nk-eyebrow"><?=$t('Specjalistyczny Serwis BMW • Żory i Śląsk','BMW specialist • Żory, Silesia')?></span><h1><?=e($bkSvcName)?> — <?=$t('ŻORY I ŚLĄSK','ŻORY, SILESIA')?></h1><p class="nk-lead"><?=e($s[$en?3:2])?> <?=$t('Obsługujemy kierowców z Żor, Rybnika, Katowic, Gliwic, Tychów i całego Śląska.','We serve drivers from Żory and the whole Silesia region.')?></p><div class="nk-actions"><a class="nk-btn nk-btn-primary" href="/dekoder-vin"><?=ico('search')?> <?=$t('Wycena po VIN','Quote by VIN')?></a><a class="nk-btn nk-btn-outline-light" href="<?=e($bkWaQuote)?>" target="_blank" rel="noopener noreferrer"><?=ico('message')?> WhatsApp</a><a class="nk-btn nk-btn-outline-light" href="<?=e('tel:'.$bkPhoneTel)?>"><?=ico('phone')?> <?=e($bkPhoneText)?></a></div></div></section>
<section class="nk-section nk-white"><div class="nk-shell nk-detail">
 <img src="/assets/<?=e($s[4])?>?v=audyt3" alt="<?=e($bkSvcName)?> — BIMMERKINGZ Żory" width="502" height="502" loading="lazy">
 <div class="nk-prose"><h2><?=e($bkContent[$slug][$en?'en_h1':'pl_h1'])?></h2><p><?=e($bkContent[$slug][$en?'en_p1':'pl_p1'])?></p><h2><?=e($bkContent[$slug][$en?'en_h2':'pl_h2'])?></h2><p><?=e($bkContent[$slug][$en?'en_p2':'pl_p2'])?></p><p><?=$t('Każdą naprawę rozpoczynamy od ustalenia przyczyny usterki i dobieramy zakres prac do rzeczywistego stanu samochodu. Części kompletujemy po VIN w dwóch wariantach: oryginał OE BMW albo zamiennik pierwszego montażu OEM.','We start every repair by finding the cause and match the scope to the actual condition of the car. Parts are matched by VIN: genuine OE BMW or OEM first-fit.')?></p></div>
</div></section>
<?php if(!$en&&!empty($bkServiceExtended[$slug]['html']))echo bk_codes($bkServiceExtended[$slug]['html']);?>
<?=$bkAos($en||empty($bkServiceExtended[$slug]['html'])?'nk-light':'nk-white')?>
<?=$bkFaqBlock(array_map(static fn($qa)=>[$qa[$en?2:0],$qa[$en?3:1]],$bkFaq[$slug]??[]),$en?'BMW service — questions':'Pytania o usługę: '.$s[0])?>
<?php if(!$en):?><section class="nk-band"><div class="nk-shell nk-band-inner"><span>Obsługujemy kierowców z całego województwa śląskiego — Rybnik, Katowice, Gliwice, Tychy, Jastrzębie-Zdrój, Bielsko-Biała.</span><a class="nk-btn nk-btn-outline-light" href="/serwis-bmw-slask">Miasta i dojazd do Żor →</a></div></section><?php endif;?>
<?php elseif($page==='realizacje'): ?>
<main id="main">
<section class="nk-pagehead"><div class="nk-shell"><?=nk_crumbs($project?[[$bkHome,$url()],[$t('Realizacje','Projects'),$url('realizacje')],[$en?($project['title_en']?:$project['title']):$project['title'],null]]:[[$bkHome,$url()],[$t('Realizacje','Projects'),null]])?><span class="nk-eyebrow"><?=$t('Realizacje serwisu BMW • Żory','BMW workshop projects • Żory')?></span><h1><?=$project?e($en?($project['title_en']?:$project['title']):$project['title']):$t('NASZE REALIZACJE','OUR PROJECTS')?></h1><?php if(!$project):?><p class="nk-lead"><?=$t('Dokumentujemy prawdziwe naprawy, remonty i projekty BMW z naszego warsztatu.','Real BMW repairs, rebuilds and projects from our workshop.')?></p><?php endif;?></div></section>
<section class="nk-section nk-white"><div class="nk-shell"><?php if($project):?><article class="nk-prose nk-narrow"><p><?=nl2br(e($en?($project['description_en']?:$project['description']):$project['description']))?></p></article><div class="nk-photo-grid"><?php foreach(($project['photos']??[]) as $ph):?><img loading="lazy" src="/media/realizacje/<?=e(rawurlencode($ph))?>" alt="<?=e($project['title'])?>"><?php endforeach;?></div><p><a class="nk-btn nk-btn-outline" href="<?=$url('realizacje')?>">← <?=$t('Wszystkie realizacje','All projects')?></a></p><?php elseif($projects):?><div class="nk-project-grid"><?php foreach($projects as $item):if(empty($item['photos'][0]))continue;?><a class="nk-project" href="<?=e(bk_project_url($item,$en))?>"><img loading="lazy" src="/media/realizacje/<?=e(rawurlencode($item['photos'][0]))?>" alt=""><span><?=e($en?($item['title_en']?:$item['title']):$item['title'])?> →</span></a><?php endforeach;?></div><?php else:?><div class="nk-empty"><h2><?=$t('Nasza praca mówi za nas','Our work speaks for itself')?></h2><p><?=$t('Dokumentację z warsztatu publikujemy sukcesywnie. Jeśli chcesz omówić podobną naprawę, skontaktuj się bezpośrednio.','Workshop documentation is being added. Contact us to discuss your repair.')?></p><div class="nk-actions"><a class="nk-btn nk-btn-primary" href="<?=e('tel:'.$bkPhoneTel)?>"><?=ico('phone')?> <?=e($bkPhoneText)?></a><a class="nk-btn nk-btn-outline" href="<?=e($bkWaUrl)?>" target="_blank" rel="noopener">WhatsApp</a></div></div><?php endif;?></div></section>
<?php elseif($page==='poradniki'): ?>
<main id="main">
<?php if($article): $bkArtTitle=$en?($article['title_en']?:$article['title']):$article['title'];$intro=$en?($article['excerpt_en']?:$article['excerpt']):$article['excerpt'];$body=$en?($article['content_en']?:$article['content']):$article['content'];?>
<section class="nk-pagehead"><div class="nk-shell nk-narrow"><?=nk_crumbs([[$bkHome,$url()],[$en?'Guides':'Poradniki',$url('poradniki')],[$bkArtTitle,null]])?><span class="nk-eyebrow"><?=$en?'BMW guide':'Poradnik BMW'?> · <?=e($article['modified']??($article['created']??''))?></span><h1><?=e($bkArtTitle)?></h1><p class="nk-lead"><?=e($intro)?></p></div></section>
<article class="nk-section nk-white"><div class="nk-shell nk-narrow nk-prose nk-article-body"><?php if(!empty($article['image'])&&preg_match('/^[a-zA-Z0-9._-]+$/D',(string)$article['image'])):?><img class="nk-article-image" src="/media/poradniki/<?=e($article['image'])?>" alt="<?=e($bkArtTitle)?>" loading="lazy"><?php endif;?><?=bk_md((string)$body)?>
<aside class="nk-cta-box" aria-label="<?=$en?'Get a quote':'Wycena i kontakt'?>"><span class="nk-eyebrow"><?=$en?'BIMMERKINGZ Żory':'BIMMERKINGZ Żory · od 2010 r.'?></span><h2><?=$en?'Check your BMW by VIN':'Sprawdź swoje BMW po VIN i umów diagnostykę'?></h2><p><?=$en?'See your engine code, factory options and indicative OE/OEM prices, or talk to us directly.':'Zobacz kod silnika, wyposażenie fabryczne i orientacyjne widełki cen części OE/OEM — albo opisz objawy Doradcy AI. Diagnostyka ISTA i naprawy w Żorach, ul. Folwarecka 44.'?></p><div class="nk-actions"><a class="nk-btn nk-btn-primary" href="/dekoder-vin"><?=ico('search')?> <?=$en?'VIN decoder & quote':'Dekoder VIN i Wycena'?></a><button type="button" class="nk-btn nk-btn-outline" data-advisor-open><?=ico('chat')?> <?=$en?'AI Advisor':'Doradca AI'?></button><a class="nk-btn nk-btn-outline" href="<?=e('tel:'.$bkPhoneTel)?>"><?=ico('phone')?> <?=e($bkPhoneText)?></a></div></aside>
<p><a href="<?=$url('poradniki')?>">← <?=$en?'All guides':'Wszystkie poradniki'?></a></p></div></article>
<?php else:?>
<section class="nk-pagehead"><div class="nk-shell"><?=nk_crumbs([[$bkHome,$url()],[$en?'Guides':'Poradniki',null]])?><span class="nk-eyebrow"><?=$en?'Technical knowledge':'Wiedza techniczna'?></span><h1><?=$en?'BMW TECHNICAL GUIDES':'PORADNIKI BMW'?></h1><p class="nk-lead"><?=$en?'Practical workshop knowledge about BMW diagnostics, repairs and maintenance.':'Praktyczna wiedza o diagnostyce, naprawach i eksploatacji BMW — od rozrządów N47 i B47 po typowe usterki N55.'?></p></div></section>
<section class="nk-section nk-white"><div class="nk-shell"><?php if($articles):?><div class="nk-article-grid"><?php foreach($articles as $item):?><a class="nk-article-card" href="<?=e(bk_article_url($item,$en))?>"><?php if(!empty($item['image'])):?><img loading="lazy" src="/media/poradniki/<?=e($item['image'])?>" alt=""><?php endif;?><small><?=e($item['created']??'')?></small> <h2><?=e($en?($item['title_en']?:$item['title']):$item['title'])?></h2> <p><?=e($en?($item['excerpt_en']?:$item['excerpt']):$item['excerpt'])?></p> <span class="nk-more"><?=$en?'Read guide':'Czytaj poradnik'?> →</span></a><?php endforeach;?></div><?php else:?><div class="nk-empty"><h2><?=$en?'Guides coming soon':'Poradniki w przygotowaniu'?></h2></div><?php endif;?></div></section>
<?php endif;?>
<?php elseif($page==='o-nas'): ?>
<main id="main">
<section class="nk-pagehead"><div class="nk-shell"><?=nk_crumbs([[$bkHome,$url()],[$t('O nas','About'),null]])?><span class="nk-eyebrow"><?=$t('Od 2010 roku • Jedna marka','Since 2010 • One marque')?></span><h1><?=$t('SPECJALISTYCZNY SERWIS BMW W ŻORACH','INDEPENDENT BMW SPECIALISTS IN ŻORY')?></h1><p class="nk-lead"><?=$t('Od 2010 roku. Jedna marka. Pełne skupienie.','Since 2010. One marque. Total dedication.')?></p></div></section>
<section class="nk-section nk-white"><div class="nk-shell nk-split"><div class="nk-prose"><h2><?=$t('BMW to nasza specjalizacja','BMW is our speciality')?></h2><p><?=$t('BIMMERKINGZ to niezależny serwis w Żorach. Zajmujemy się samochodami BMW: od diagnostyki ISTA przez codzienny serwis z wpisem do książki serwisowej BMW (AOS) po skomplikowane remonty silników i prace przy modelach M. Stawiamy na rzetelną diagnostykę i konkretną rozmowę z klientem.','BIMMERKINGZ is an independent BMW workshop in Żory, Poland. We focus on precise diagnostics, AOS-recorded servicing, complex engine repairs and performance models.')?></p><div class="nk-actions"><a class="nk-btn nk-btn-primary" href="<?=e('tel:'.$bkPhoneTel)?>"><?=ico('phone')?> <?=e($bkPhoneText)?></a><a class="nk-btn nk-btn-outline" href="<?=$url('kontakt')?>"><?=$t('Kontakt i dojazd','Contact & directions')?> →</a></div></div><img src="/assets/editorial-cars.webp" alt="<?=$t('Samochody BMW w serwisie BIMMERKINGZ','BMW cars at BIMMERKINGZ')?>" loading="lazy" width="1290" height="550"></div></section>
<?=$bkAos()?>
<?php elseif($page==='serwis-bmw-slask'): ?>
<main id="main">
<section class="nk-pagehead"><div class="nk-shell"><?=nk_crumbs([[$bkHome,'/'],['Serwis BMW Śląsk',null]])?><span class="nk-eyebrow">Obszar obsługi • Województwo śląskie</span><h1>SERWIS BMW ŚLĄSK</h1><p class="nk-lead">Specjalistyczny serwis jednej marki. Warsztat BIMMERKINGZ znajduje się w Żorach przy ul. Folwareckiej 44. Obsługujemy kierowców z całego województwa śląskiego — po wcześniejszym ustaleniu terminu.</p></div></section>
<section class="nk-section nk-white"><div class="nk-shell"><span class="nk-eyebrow">Jeden warsztat · cały region</span><h2>Do naszego serwisu przyjeżdżasz z całego Śląska</h2><p>Nie prowadzimy oddziałów w wymienionych miastach. Wszystkie naprawy i diagnostykę wykonujemy w naszym warsztacie w Żorach. Przed przyjazdem skontaktuj się z nami, podaj VIN, model BMW i objawy — ustalimy, jaki rodzaj wizyty będzie odpowiedni.</p><div class="nk-city-grid"><?php foreach($bkLocalCities as $bkCitySlug=>$bkC):?><a class="nk-city" href="/serwis-bmw/<?=e($bkCitySlug)?>"><small>Serwis BMW</small> <strong><?=e($bkC['name'])?></strong> <span>Warsztat w Żorach · szczegóły →</span></a><?php endforeach;?></div></div></section>
<section class="nk-section nk-light" aria-labelledby="bk-region-heading"><div class="nk-shell nk-prose">
<span class="nk-eyebrow">Specjalizacja BMW · Żory</span><h2 id="bk-region-heading">Serwis BMW na Śląsku — jakie naprawy wykonujemy?</h2>
<p>BIMMERKINGZ to jeden niezależny warsztat wyspecjalizowany w samochodach BMW. Zgłaszają się do nas kierowcy z Żor oraz pozostałych miast województwa śląskiego. Wszystkie prace przeprowadzamy przy ul. Folwareckiej 44 w Żorach, nie w oddziałach terenowych.</p>
<ul class="nk-link-list"><?php foreach($services as $sSlug=>$svc):?><li><a href="/serwis/<?=e($sSlug)?>"><?=e($svc[0])?> — <?=e($svc[2])?></a></li><?php endforeach;?><li><a href="/dekoder-vin">Dekoder VIN i wycena serwisu — części OE/OEM po VIN</a></li></ul>
<h2>Jak umówić BMW do warsztatu z innego miasta?</h2>
<p><strong>1. Przygotuj VIN i opis objawów.</strong> Pomagają nam informacje o silniku, przebiegu, komunikatach, poprzednich naprawach i tym, czy problem pojawia się na zimnym czy ciepłym aucie.</p>
<p><strong>2. Skontaktuj się przed przyjazdem.</strong> Potwierdzimy termin diagnostyki oraz powiemy, jakie informacje lub dokumentację warto przywieźć. Wstępna rozmowa nie jest diagnozą ani wiążącą wyceną remontu.</p>
<p><strong>3. Zaplanuj bezpieczny transport.</strong> Przy przegrzewaniu, spadku ciśnienia oleju, metalicznych stukach lub poważnych błędach układu napędowego nie ryzykuj dalszej jazdy. Sposób dostarczenia auta omów z warsztatem.</p>
<h2>Pozostałe miejscowości</h2><p>Pozostałe miasta województwa śląskiego: <?=e(implode(', ',$bkLocalExtra))?>. Dla wszystkich miejscem wykonania usługi pozostaje warsztat w Żorach.</p>
<div class="nk-actions"><a class="nk-btn nk-btn-primary" href="<?=e('tel:'.$bkPhoneTel)?>"><?=ico('phone')?> <?=e($bkPhoneText)?></a><a class="nk-btn nk-btn-outline" href="<?=e($bkWaUrl)?>" target="_blank" rel="noopener">Umów wizytę na WhatsApp →</a><a class="nk-btn nk-btn-outline" href="<?=e($bkMapsUrl)?>" target="_blank" rel="noopener">Dojazd do Żor ↗</a></div>
</div></section>
<?=$bkAos('nk-white')?>
<?=$bkFaqBlock($bkPageFaq,'Najczęstsze pytania o serwis BMW Śląsk')?>
<?php elseif($page==='serwis-bmw'): ?>
<main id="main">
<section class="nk-pagehead"><div class="nk-shell"><?=nk_crumbs([[$bkHome,'/'],['Serwis BMW Śląsk','/serwis-bmw-slask'],['Serwis BMW '.$bkLocalCity['name'],null]])?><span class="nk-eyebrow">Warsztat w Żorach · dla kierowców z <?=e($bkLocalCity['from'])?></span><h1>SERWIS BMW <?=e(function_exists('mb_strtoupper')?mb_strtoupper($bkLocalCity['name'],'UTF-8'):$bkLocalCity['name'])?></h1><p class="nk-lead">Jesteś z <?=e($bkLocalCity['from'])?> i szukasz specjalistycznego warsztatu BMW? BIMMERKINGZ znajduje się w Żorach, przy ul. Folwareckiej 44. Nie prowadzimy oddziału w tej miejscowości — wszystkie prace wykonujemy na miejscu w Żorach.</p></div></section>
<?php if(!empty($bkLocalCity['route'])):?><section class="nk-section nk-white" aria-labelledby="nk-route"><div class="nk-shell nk-split"><div class="nk-prose"><span class="nk-eyebrow">Dojazd</span><h2 id="nk-route">Dojazd z <?=e($bkLocalCity['from'])?> do ul. Folwareckiej 44 w Żorach</h2><p><?=e($bkLocalCity['route'])?></p><div class="nk-actions"><a class="nk-btn nk-btn-primary" href="<?=e($bkMapsUrl)?>" target="_blank" rel="noopener noreferrer"><?=ico('map')?> Trasa w Google Maps</a><a class="nk-btn nk-btn-outline" href="<?=e('tel:'.$bkPhoneTel)?>"><?=ico('phone')?> <?=e($bkPhoneText)?></a></div></div><div class="nk-route-card"><strong>BIMMERKINGZ</strong><span><?=e($bkFullAddress)?></span><small>Wizyty po wcześniejszym ustaleniu terminu</small></div></div></section><?php endif;?>
<section class="nk-section <?=!empty($bkLocalCity['route'])?'nk-light':'nk-white'?>"><div class="nk-shell"><span class="nk-eyebrow">Diagnostyka · naprawy · BMW</span><h2>Jak przygotować BMW do wizyty?</h2><p><?=e($bkLocalCity['intro'])?></p><p><strong>Wskazówka przed kontaktem:</strong> <?=e($bkLocalCity['tip'])?></p><div class="nk-detail nk-detail-compact"><img loading="lazy" src="/assets/<?=e($services[$bkLocalCity['focus']][4])?>" alt="<?=e($services[$bkLocalCity['focus']][0])?> — BIMMERKINGZ Żory" width="502" height="502"><div><span class="nk-eyebrow">Powiązana usługa</span><h3><?=e($services[$bkLocalCity['focus']][0])?></h3><p><?=e($services[$bkLocalCity['focus']][2])?></p><a class="nk-btn nk-btn-outline" href="/serwis/<?=e($bkLocalCity['focus'])?>">Zobacz zakres prac →</a></div></div></div></section>
<section class="nk-section nk-white" aria-label="Praktyczne wskazówki techniczne"><div class="nk-shell nk-prose"><span class="nk-eyebrow">Wiedza techniczna BIMMERKINGZ</span><h2><?=e($bkCityEditorial['heading'])?></h2><p><?=e($bkCityEditorial['detail'])?></p><h3>Co przekazać serwisowi przed wizytą?</h3><p><?=e($bkCityEditorial['prep'])?></p><p>Wszystkie oględziny, diagnostykę i naprawy wykonujemy w <strong>BIMMERKINGZ, ul. Folwarecka 44 w Żorach</strong>. Wstępna rozmowa nie zastępuje sprawdzenia samochodu na stanowisku.</p><div class="nk-actions"><a class="nk-btn nk-btn-primary" href="/dekoder-vin"><?=ico('search')?> Wycena po VIN</a><a class="nk-btn nk-btn-outline" href="<?=e($bkWaUrl)?>" target="_blank" rel="noopener">Napisz na WhatsApp →</a></div><p class="nk-inline-links"><a href="/serwis-bmw-slask">← Wszystkie miejscowości na Śląsku</a> · <a href="/serwis">Pełna oferta serwisu BMW</a></p></div></section>
<?=$bkAos('nk-light')?>
<?php elseif($page==='kontakt'): ?>
<main id="main">
<section class="nk-pagehead"><div class="nk-shell"><?=nk_crumbs([[$bkHome,$url()],[$t('Kontakt','Contact'),null]])?><span class="nk-eyebrow"><?=$t('Kontakt • Serwis BMW Żory','Contact • BMW workshop Żory')?></span><h1><?=$t('POROZMAWIAJMY O TWOIM BMW','LET’S TALK ABOUT YOUR BMW')?></h1><p class="nk-lead"><?=$t('Potrzebujesz diagnostyki, remontu lub przeglądu z wpisem AOS? Zadzwoń albo napisz — porozmawiamy o Twoim samochodzie.','Need diagnostics, a rebuild or routine servicing? Call or message us to discuss your BMW.')?></p></div></section>
<section class="nk-section nk-white"><div class="nk-shell nk-contact-grid">
 <div class="nk-contact-card"><span class="nk-eyebrow"><?=$t('Bezpośredni kontakt','Direct contact')?></span><a class="nk-contact-number" href="<?=e('tel:'.$bkPhoneTel)?>"><?=e($bkPhoneText)?></a><p><?=$t('Zadzwoń do serwisu lub napisz na WhatsApp. Najszybciej pomożemy, gdy podasz VIN, przebieg i opis objawów.','Call the workshop or message us on WhatsApp — the VIN, mileage and symptoms help us most.')?></p><div class="nk-actions"><a class="nk-btn nk-btn-primary" href="<?=e('tel:'.$bkPhoneTel)?>"><?=ico('phone')?> <?=$t('Zadzwoń','Call now')?></a><a class="nk-btn nk-btn-outline" href="<?=e($bkWaUrl)?>" target="_blank" rel="noopener noreferrer"><?=ico('message')?> WhatsApp</a></div></div>
 <div class="nk-contact-card nk-contact-dark"><span class="nk-eyebrow"><?=$t('Serwis BMW w Żorach','BMW workshop in Żory')?></span><h2><?=$t('Znajdziesz nas w Żorach','Find us in Żory')?></h2><address><?=e($bkFullAddress)?></address><a class="nk-btn nk-btn-outline-light" href="<?=e($bkMapsUrl)?>" target="_blank" rel="noopener noreferrer"><?=ico('map')?> <?=$t('Wyznacz trasę w Google Maps','Directions in Google Maps')?> ↗</a><p class="nk-muted-light">BIMMERKINGZ · <?=$t('Specjalistyczny Serwis BMW','BMW Specialist Workshop')?> · <a href="<?=e($bkFbUrl)?>" target="_blank" rel="noopener noreferrer">Facebook ↗</a></p></div>
</div></section>
<?php elseif($page==='dekoder-vin'): ?>
<main id="main">
<section class="nk-pagehead"><div class="nk-shell"><?=nk_crumbs([['Strona główna','/'],['Dekoder VIN i wycena',null]])?><span class="nk-eyebrow">Dekoder wyposażenia BMW po VIN • Wycena OE/OEM</span><h1>DEKODER VIN BMW I WYCENA SERWISU</h1><p class="nk-lead">Wpisz 7 ostatnich znaków VIN lub pełny 17-znakowy VIN i sprawdź oryginalne dane z katalogu BMW (model, silnik, przekładnię, datę produkcji, wyposażenie seryjne, opcje SA/FA, ilości płynów), typowe bolączki oraz orientacyjne widełki cen: części + montaż w BIMMERKINGZ Żory albo sam zestaw części dobranych po VIN.</p></div></section>
<section class="nk-section nk-white"><div class="nk-shell">
 <div class="nk-vin-app" id="vin-app" data-vin-app>
  <noscript><p class="nk-alert nk-alert-error">Dekoder wymaga włączonej obsługi JavaScript. Możesz też wysłać VIN na WhatsApp: <a href="<?=e($bkWaQuote)?>">883 133 330</a>.</p></noscript>
  <div class="nk-vin-auth" data-vin-auth hidden>
   <div class="nk-vin-auth-intro"><span class="nk-eyebrow">Szybkie konto</span><h2>Zaloguj się lub załóż konto</h2><p>Wystarczy e-mail, numer telefonu i hasło. Konto chroni bazę wycen przed automatami — możesz sprawdzić do <strong>3 nowych numerów VIN dziennie</strong>, a wcześniej sprawdzone otwierasz bez limitu.</p><ul class="nk-checklist nk-checklist-dark"><li><?=ico('check')?> Pełne dane pojazdu i wyposażenie SA</li><li><?=ico('check')?> Specyfikacja do pobrania w PDF</li><li><?=ico('check')?> Wycena OE BMW vs OEM</li></ul></div>
   <div class="nk-card nk-vin-auth-card">
    <div class="nk-tabs" role="tablist"><button type="button" role="tab" aria-selected="true" data-auth-tab="login">Logowanie</button><button type="button" role="tab" aria-selected="false" data-auth-tab="register">Rejestracja</button></div>
    <form class="nk-form" data-auth-form="login" novalidate><label>E-mail<input type="email" name="email" autocomplete="email" required></label><label>Hasło<input type="password" name="password" autocomplete="current-password" required minlength="8"></label><button class="nk-btn nk-btn-primary" type="submit">Zaloguj się</button></form>
    <form class="nk-form" data-auth-form="register" hidden novalidate><label>E-mail<input type="email" name="email" autocomplete="email" required></label><label>Numer telefonu<input type="tel" name="phone" autocomplete="tel" inputmode="tel" placeholder="np. 600 700 800" required></label><label>Hasło (min. 8 znaków)<input type="password" name="password" autocomplete="new-password" required minlength="8"></label><label class="nk-check"><input type="checkbox" name="consent" value="1" required> <span>Wyrażam zgodę na przetwarzanie e-maila, telefonu i sprawdzonych numerów VIN przez BIMMERKINGZ w celu obsługi konta, wyceny i kontaktu w sprawie serwisu. <a href="/polityka-prywatnosci" target="_blank">Polityka prywatności</a></span></label><button class="nk-btn nk-btn-primary" type="submit">Załóż konto</button></form>
    <p class="nk-form-msg" data-auth-msg role="alert"></p>
   </div>
  </div>
  <div class="nk-vin-main" data-vin-main hidden>
   <div class="nk-vin-bar"><form class="nk-vin-form" data-vin-form novalidate><label for="vin-input" class="nk-sr">Numer VIN</label><input id="vin-input" name="vin" maxlength="17" autocomplete="off" spellcheck="false" placeholder="Wpisz 7 ostatnich znaków VIN lub pełny 17-znakowy VIN" pattern="(?:[A-HJ-NPR-Za-hj-npr-z0-9]{7}|[A-HJ-NPR-Za-hj-npr-z0-9]{17})" title="7 ostatnich znaków VIN (np. D967945) lub pełny 17-znakowy VIN" required><button class="nk-btn nk-btn-primary" type="submit"><?=ico('search')?> Dekoduj VIN</button></form><div class="nk-vin-account"><span data-vin-user></span> <span class="nk-pill" data-vin-limit></span> <button type="button" class="nk-link-btn" data-auth-logout>Wyloguj</button></div></div><p class="nk-vin-hint">Wpisz 7 ostatnich znaków VIN lub pełny 17-znakowy VIN (dowód rejestracyjny, pole E). Po 7 znakach auto rozpoznaje katalog BMW.</p>
   <div class="nk-vin-history" data-vin-history hidden></div>
   <p class="nk-form-msg" data-vin-msg role="alert"></p>
   <div data-vin-result></div>
  </div>
 </div>
</div></section>
<section class="nk-section nk-light" aria-labelledby="nk-how"><div class="nk-shell"><span class="nk-eyebrow">Jak to działa</span><h2 id="nk-how">Od numeru VIN do wyceny w trzech krokach</h2><ol class="nk-steps nk-steps-row"><li><strong>Wpisz VIN</strong><span>7 ostatnich znaków lub pełny 17-znakowy VIN z dowodu rejestracyjnego (pole E) lub spod szyby. Odczytujemy z katalogu BMW serię, typ, model, nadwozie, przekładnię, silnik, datę produkcji, wyposażenie seryjne, opcje SA/FA i ilości płynów.</span></li><li><strong>Sprawdź zalecenia</strong><span>Automatyczne podpowiedzi dla Twojego silnika i wyposażenia — np. serwis oleju ZF przy S2TBA, olej VTG przy xDrive, rozrząd N47/B47.</span></li><li><strong>Wybierz wariant wyceny</strong><span>Części + montaż w BIMMERKINGZ Żory lub sam zestaw części. Porównaj oryginał OE BMW z zamiennikiem pierwszego montażu OEM.</span></li></ol></div></section>
<?=$bkFaqBlock($bkPageFaq,'Pytania o dekoder VIN BMW')?>
<?php elseif($page==='polityka-prywatnosci'): ?>
<main id="main">
<section class="nk-pagehead"><div class="nk-shell nk-narrow"><?=nk_crumbs([['Strona główna','/'],['Polityka prywatności',null]])?><span class="nk-eyebrow">RODO • Cookies</span><h1>POLITYKA PRYWATNOŚCI I COOKIES</h1></div></section>
<section class="nk-section nk-white"><div class="nk-shell nk-narrow nk-prose">
<h2>Administrator danych</h2><p>Administratorem danych osobowych jest BIMMERKINGZ — specjalistyczny serwis BMW, <?=e($bkFullAddress)?>, tel. <?=e($bkPhoneText)?>. W sprawach danych osobowych skontaktuj się telefonicznie lub przez WhatsApp.</p>
<h2>Jakie dane przetwarzamy i w jakim celu?</h2>
<ul class="nk-list"><li><strong>Konto w Dekoderze VIN</strong> — e-mail, numer telefonu, hasło (przechowywane wyłącznie w postaci kryptograficznego skrótu), sprawdzone numery VIN wraz z modelem i kodem silnika. Cel: obsługa konta, przygotowanie wyceny i kontakt w sprawie serwisu (art. 6 ust. 1 lit. a i b RODO).</li><li><strong>Doradca BMW AI</strong> — treść wiadomości przekazywana jest do dostawcy modelu językowego (Anthropic lub OpenAI) wyłącznie w celu wygenerowania odpowiedzi. Nie wpisuj w czacie danych wrażliwych.</li><li><strong>Kontakt telefoniczny i WhatsApp</strong> — dane, które sam przekażesz, w celu obsługi zapytania (art. 6 ust. 1 lit. b i f RODO).</li></ul>
<h2>Jak długo przechowujemy dane?</h2><p>Dane konta przechowujemy do czasu jego usunięcia na Twoją prośbę lub do upływu okresu przedawnienia ewentualnych roszczeń. Pamięć podręczna wyników dekodowania VIN jest automatycznie czyszczona po 30 dniach.</p>
<h2>Twoje prawa</h2><p>Masz prawo dostępu do danych, ich sprostowania, usunięcia, ograniczenia przetwarzania, przenoszenia, wniesienia sprzeciwu oraz cofnięcia zgody w dowolnym momencie, a także prawo skargi do Prezesa UODO.</p>
<h2>Pliki cookies</h2><p>Stosujemy niezbędne pliki cookies: sesję logowania (<code>bk_sid</code>) oraz zapis Twojej decyzji dotyczącej cookies (<code>bk_consent</code>). Cookies analityczne i marketingowe zostaną użyte wyłącznie po wyrażeniu zgody w banerze. Czcionki i skrypty strony ładujemy z naszego serwera — bez przekazywania adresu IP do zewnętrznych dostawców czcionek.</p>
<p><button type="button" class="nk-btn nk-btn-outline" data-cookie-open>Zmień ustawienia cookies</button></p>
<p class="nk-muted">Treść polityki ma charakter informacyjny — przed publikacją warto ją zweryfikować z doradcą prawnym pod kątem faktycznych narzędzi używanych na stronie.</p>
</div></section>
<?php else:?><main id="main"><section class="nk-pagehead"><div class="nk-shell"><span class="nk-eyebrow">404</span><h1><?=$en?'PAGE NOT FOUND':'NIE ZNALEZIONO STRONY'?></h1><p class="nk-lead"><?=$en?'The page does not exist or has been moved.':'Strona nie istnieje lub została przeniesiona.'?></p><div class="nk-actions"><a href="<?=$url()?>" class="nk-btn nk-btn-primary"><?=$en?'Home page':'Strona główna'?></a><a href="/dekoder-vin" class="nk-btn nk-btn-outline-light"><?=$en?'VIN decoder':'Dekoder VIN'?></a></div></div></section><?php endif;?>
<section class="nk-contact-band" aria-labelledby="nk-contact-band-title"><div class="nk-shell nk-contact-band-inner"><div><span class="nk-eyebrow"><?=$t('Kontakt','Contact')?></span><h2 id="nk-contact-band-title"><?=$t('Umów diagnostykę lub serwis BMW','Book BMW diagnostics or service')?></h2><p><?=$t('Zadzwoń, napisz na WhatsApp albo opisz problem Doradcy AI — przygotujemy wycenę części OE/OEM i termin w Żorach.','Call, message us on WhatsApp or describe the issue to the AI Advisor.')?></p></div><div class="nk-actions"><a class="nk-btn nk-btn-primary" href="<?=e('tel:'.$bkPhoneTel)?>"><?=ico('phone')?> <?=e($bkPhoneText)?></a><a class="nk-btn nk-btn-outline-light" href="<?=e($bkWaUrl)?>" target="_blank" rel="noopener noreferrer"><?=ico('message')?> WhatsApp</a></div></div></section>
</main>
<footer class="nk-footer"><div class="nk-shell nk-footer-grid">
 <div><a class="nk-brand nk-brand-footer" href="<?=$url()?>"><strong>BIMMERKINGZ</strong><span><?=$t('Specjalistyczny Serwis BMW • Żory','BMW Specialist Workshop • Żory')?></span></a><p><?=$t('Niezależny serwis BMW od 2010 roku. Diagnostyka ISTA, remonty silników, rozrządy, skrzynie ZF i xDrive, przeglądy z wpisem AOS.','Independent BMW workshop since 2010.')?></p></div>
 <nav aria-label="<?=$en?'Footer menu':'Menu w stopce'?>"><strong><?=$t('Serwis','Service')?></strong><?php foreach($services as $key=>$s):?><a href="<?=$url('serwis/'.$key)?>"><?=e($s[$en?1:0])?></a><?php endforeach;?></nav>
 <nav aria-label="<?=$en?'Site':'Strona'?>"><strong>BIMMERKINGZ</strong><a href="/dekoder-vin"><?=$en?'VIN decoder & quote':'Dekoder VIN i wycena'?></a><a href="<?=$url('realizacje')?>"><?=$t('Realizacje','Projects')?></a><a href="<?=$url('poradniki')?>"><?=$en?'Guides':'Poradniki'?></a><a href="<?=$url('o-nas')?>"><?=$t('O nas','About')?></a><?php if(!$en):?><a href="/serwis-bmw-slask">Serwis BMW Śląsk</a><?php endif;?><a href="<?=$url('kontakt')?>"><?=$t('Kontakt','Contact')?></a></nav>
 <address><strong><?=$t('Kontakt','Contact')?></strong><a href="<?=e('tel:'.$bkPhoneTel)?>"><?=ico('phone')?> <?=e($bkPhoneText)?></a><a href="<?=e($bkWaUrl)?>" target="_blank" rel="noopener noreferrer"><?=ico('message')?> WhatsApp</a><a href="<?=e($bkFbUrl)?>" target="_blank" rel="noopener noreferrer">Facebook ↗</a><a href="<?=e($bkMapsUrl)?>" target="_blank" rel="noopener noreferrer"><?=ico('map')?> <?=e($bkFullAddress)?> ↗</a></address>
</div><div class="nk-shell nk-legal"><span>© <?=date('Y')?> BIMMERKINGZ</span><span><?=$t('Niezależny serwis BMW. Nie jesteśmy autoryzowanym serwisem producenta. BMW jest znakiem towarowym BMW AG.','Independent BMW workshop, not an authorised dealer. BMW is a trademark of BMW AG.')?></span><span><a href="/polityka-prywatnosci"><?=$en?'Privacy':'Prywatność'?></a> · <button type="button" class="nk-link-btn" data-cookie-open><?=$en?'Cookie settings':'Ustawienia cookies'?></button></span></div></footer>
<div class="nk-advisor" data-advisor>
 <button class="nk-advisor-fab" type="button" data-advisor-toggle aria-expanded="false" aria-controls="nk-advisor-panel" aria-label="Doradca BMW AI – wycena części i serwisu"><span class="nk-advisor-dot" aria-hidden="true"></span><span class="nk-advisor-fab-text"><strong>Doradca BMW AI</strong> <small>Wycena Części i Serwisu</small></span></button>
 <section id="nk-advisor-panel" class="nk-advisor-panel" role="dialog" aria-modal="false" aria-labelledby="nk-advisor-title" hidden>
  <header class="nk-advisor-head"><div><strong id="nk-advisor-title">Doradca BMW AI</strong> <small>Wycena Części i Serwisu · BIMMERKINGZ Żory</small></div><button type="button" class="nk-advisor-close" data-advisor-close aria-label="Zamknij doradcę">×</button></header>
  <div class="nk-advisor-log" data-advisor-log aria-live="polite"></div>
  <div class="nk-advisor-tiles" data-advisor-tiles></div>
  <form class="nk-advisor-form" data-advisor-form><label for="nk-advisor-input" class="nk-sr">Wiadomość do doradcy</label><input id="nk-advisor-input" name="message" maxlength="1200" autocomplete="off" placeholder="Napisz pytanie lub wklej VIN (7 lub 17 znaków)"><button type="submit" class="nk-btn nk-btn-primary" aria-label="Wyślij">→</button></form>
  <p class="nk-advisor-legal">Odpowiedzi AI są orientacyjne — diagnozę potwierdzamy w warsztacie. <a href="/polityka-prywatnosci">Prywatność</a></p>
 </section>
</div>
<div class="nk-cookie" data-cookie hidden role="dialog" aria-labelledby="nk-cookie-title" aria-describedby="nk-cookie-text">
 <div class="nk-cookie-card">
  <strong id="nk-cookie-title"><?=$en?'Your privacy':'Szanujemy Twoją prywatność'?></strong>
  <p id="nk-cookie-text"><?=$en?'We use essential cookies to run the site, the VIN decoder account and the AI Advisor. With your consent we may also use analytics and marketing cookies.':'Używamy niezbędnych plików cookies do działania strony, konta w dekoderze VIN i Doradcy AI. Za Twoją zgodą możemy używać także cookies analitycznych i marketingowych.'?> <a href="/polityka-prywatnosci"><?=$en?'Privacy policy':'Polityka prywatności'?></a></p>
  <div class="nk-cookie-prefs" data-cookie-prefs hidden>
   <label class="nk-check"><input type="checkbox" checked disabled> <span><strong><?=$en?'Essential':'Niezbędne'?></strong> — <?=$en?'session, security, your choice':'sesja, bezpieczeństwo, zapis wyboru'?></span></label>
   <label class="nk-check"><input type="checkbox" data-cookie-cat="analytics"> <span><strong><?=$en?'Analytics':'Analityczne'?></strong> — <?=$en?'anonymous traffic statistics':'anonimowe statystyki odwiedzin'?></span></label>
   <label class="nk-check"><input type="checkbox" data-cookie-cat="marketing"> <span><strong><?=$en?'Marketing':'Marketingowe'?></strong> — <?=$en?'ad measurement':'pomiar skuteczności reklam'?></span></label>
  </div>
  <div class="nk-cookie-actions"><button type="button" class="nk-btn nk-btn-ghost-dark" data-cookie-customize><?=$en?'Customise':'Dostosuj'?></button><button type="button" class="nk-btn nk-btn-ghost-dark" data-cookie-reject><?=$en?'Reject':'Odrzuć'?></button><button type="button" class="nk-btn nk-btn-primary" data-cookie-accept><?=$en?'Accept all':'Akceptuj wszystkie'?></button></div>
 </div>
</div>
<script src="/assets/bk-app.js?v=20261217" defer></script><?php if($page==='dekoder-vin'):?><script src="/assets/vin-decoder.js?v=20261219" defer></script><?php endif;?></body></html>
