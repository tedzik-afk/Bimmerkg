<?php
/**
 * BIMMERKINGZ — reguły „Bolączki i zalecenia” dla silnika, skrzyni i wyposażenia.
 * Treść jest wskazówką serwisową, nie diagnozą konkretnego egzemplarza.
 * Reguły można rozbudowywać: każda pozycja to [warunek, tytuł, treść, link, poziom].
 */
declare(strict_types=1);

/** Rodzina silnika na podstawie kodu (np. B47D20A -> B47, S58B30A -> S58). */
function bk_engine_family(string $engineCode): string
{
    $code = strtoupper(trim($engineCode));
    if (preg_match('/^(N47|N57|M57|M47|B47|B57|B37|B38|B48|B46|B58|N55|N54|N20|N26|N13|N63|S63|S55|S58|S65|S85|S54|N43|N46|N45|N42|N52|N53|N51|M54|M52|N74|S68|B36|S50|S62)/', $code, $m)) {
        return $m[1];
    }
    return '';
}

function bk_engine_cylinders(string $family): int
{
    return match (true) {
        in_array($family, ['N63', 'S63', 'S65', 'S68', 'S62', 'N62'], true) => 8,
        in_array($family, ['S85', 'N74'], true) => 10,
        in_array($family, ['B37', 'B38', 'B36'], true) => 3,
        in_array($family, ['N47', 'B47', 'M47', 'B48', 'B46', 'N20', 'N26', 'N13', 'N43', 'N46', 'N45', 'N42'], true) => 4,
        $family === '' => 4,
        default => 6,
    };
}

/**
 * @param array{engine_code?:string,gearbox?:string,drive?:string,production_date?:string,sa?:array} $vehicle
 * @return list<array{title:string,text:string,link:string,level:string}>
 */
function bk_vehicle_advice(array $vehicle): array
{
    $engine = strtoupper((string) ($vehicle['engine_code'] ?? ''));
    $family = bk_engine_family($engine);
    $year = (int) substr((string) ($vehicle['production_date'] ?? ''), 0, 4);
    $gearbox = strtolower((string) ($vehicle['gearbox'] ?? ''));
    $drive = strtolower((string) ($vehicle['drive'] ?? ''));
    $saCodes = array_map(static fn($s) => strtoupper((string) ($s['code'] ?? '')), (array) ($vehicle['sa'] ?? []));
    $hasSa = static function (array $codes) use ($saCodes): bool {
        foreach ($saCodes as $c) {
            $plain = preg_replace('/^S/', '', $c);
            foreach ($codes as $want) {
                if ($c === $want || $plain === $want || $plain === preg_replace('/^S/', '', $want)) {
                    return true;
                }
            }
        }
        return false;
    };

    $out = [];
    $add = static function (string $title, string $text, string $link = '', string $level = 'info') use (&$out): void {
        $out[] = ['title' => $title, 'text' => $text, 'link' => $link, 'level' => $level];
    };

    switch ($family) {
        case 'N47':
            $add('N47: rozrząd z tyłu silnika', 'Łańcuch, prowadnice i napinacz N47 zużywają się szybciej przy długich interwałach wymiany oleju. Grzechotanie z tyłu silnika (szczególnie na zimnym) wymaga pomiaru i oględzin — wymiana wymaga wyjęcia silnika, dlatego kompletujemy cały zestaw OE/OEM z kołem pompy oleju.', '/serwis/rozrzady', 'warning');
            $add('N47: chłodnica i zawór EGR', 'Sprawdź w ISTA, czy auto przeszło akcję serwisową dot. chłodnicy EGR. Nieszczelna chłodnica to ubytek płynu i zapach spalin z komory silnika.', '/serwis/diagnostyka');
            break;
        case 'B47':
            $add('B47: kontrola rozrządu', 'Konstrukcja jest trwalsza niż w N47, ale przy przebiegach powyżej 200 tys. km i zaniedbanych wymianach oleju zdarzają się rozciągnięte łańcuchy. Rozrząd także z tyłu silnika — diagnozujemy przed decyzją o wymianie.', '/poradniki/bmw-b47-diagnostyka-rozrzadu', 'warning');
            $add('B47: EGR i akcja serwisowa', 'Wcześniejsze roczniki B47 objęte były akcją dot. chłodnicy EGR. Weryfikujemy status w systemie i stan zaworu EGR.', '/serwis/diagnostyka');
            break;
        case 'N57':
        case 'B57':
            $add($family . ': układ EGR i odma', 'Przy dużych przebiegach kontrolujemy chłodnicę EGR (akcja serwisowa), odmę i szczelność turbosprężarki. Rozrząd z tyłu silnika — przy hałasach diagnoza przed demontażem.', '/serwis/diagnostyka', 'warning');
            break;
        case 'M57':
        case 'M47':
            $add($family . ': klapy wirowe i dolot', 'Starsze wersje miały klapy wirowe w kolektorze ssącym — ich uszkodzenie grozi poważną awarią silnika. Sprawdzamy, czy zostały zabezpieczone, oraz stan turbosprężarki i wtryskiwaczy.', '/serwis/remonty-silnikow', 'warning');
            break;
        case 'B58':
            if ($year >= 2018 && $year <= 2021) {
                $add('B58TU (2018–2021): ciśnienie oleju i pompa', 'W tej generacji zalecamy kontrolę ciśnienia oleju i komunikatów pompy oleju w ISTA oraz sprawdzenie akcji serwisowych dla VIN. Nie bagatelizuj żółtych/czerwonych komunikatów ciśnienia oleju.', '/serwis/diagnostyka', 'warning');
            }
            $add('B58: obudowa filtra oleju i chłodzenie', 'Typowe wycieki z uszczelki obudowy filtra/chłodnicy oleju oraz ze zbiorniczka wyrównawczego. Elektryczna pompa wody — kontrola przy objawach przegrzewania.', '/serwis/remonty-silnikow');
            break;
        case 'B48':
        case 'B46':
        case 'B38':
            $add($family . ': uszczelnienia i chłodzenie', 'Kontrolujemy obudowę filtra oleju, termostat i pompę wody. Przy niskich przebiegach miejskich warto skrócić interwał wymiany oleju i świec zapłonowych.', '/serwis/zawieszenie');
            break;
        case 'N55':
        case 'N54':
            $add($family . ': VANOS, pompa wody, wycieki', 'Elektromagnesy VANOS, elektryczna pompa wody, uszczelka obudowy filtra oleju i pokrywy zaworów to najczęstsze tematy. ' . ($family === 'N54' ? 'Dodatkowo kontrola pompy wysokiego ciśnienia i wastegate w turbosprężarkach.' : 'Grzechot wastegate przy odpuszczaniu gazu — diagnoza turbosprężarki.'), '/poradniki/bmw-n55-objawy-awarii', 'warning');
            break;
        case 'N20':
        case 'N26':
        case 'N13':
            $add($family . ': prowadnice rozrządu', 'Egzemplarze sprzed ok. 2015 r. mają podatne na zużycie prowadnice łańcucha. Wysoki gwizd/świst z przodu silnika to sygnał do pilnej diagnostyki — zerwanie łańcucha niszczy silnik.', '/serwis/rozrzady', 'danger');
            break;
        case 'N63':
        case 'S63':
            $add($family . ' V8: zużycie oleju i rozrząd', 'Zwiększone zużycie oleju (uszczelniacze zaworów), łańcuchy rozrządu, wtryskiwacze i chłodzenie turbosprężarek w „gorącym V”. Bezwzględnie krótsze interwały olejowe i regularna diagnostyka.', '/serwis/remonty-silnikow', 'danger');
            break;
        case 'N43':
        case 'N46':
        case 'N45':
        case 'N42':
            $add($family . ': łańcuch i zużycie oleju', 'Hałaśliwy łańcuch rozrządu, Valvetronic oraz zużycie oleju przez uszczelniacze zaworów. ' . ($family === 'N43' ? 'Wtryskiwacze piezo i czujnik NOx — kontrola przy nierównej pracy.' : 'Odma i pokrywa zaworów — sprawdzamy przy wyciekach.'), '/serwis/rozrzady', 'warning');
            break;
        case 'N52':
        case 'N53':
        case 'N51':
            $add($family . ': VANOS, pompa wody, filtr oleju', 'Elektryczna pompa wody i termostat, uszczelka obudowy filtra oleju, pokrywa zaworów. ' . ($family === 'N53' ? 'W N53 wtryskiwacze piezo, cewki i czujnik NOx.' : 'Hydrauliczne popychacze — stuki na zimnym.'), '/serwis/diagnostyka');
            break;
        case 'M54':
        case 'M52':
            $add($family . ': odma i chłodzenie', 'Odma (CCV), termostat, pompa wody i plastikowe elementy układu chłodzenia. Zużycie oleju często wynika z niesprawnej odmy.', '/serwis/remonty-silnikow');
            break;
        case 'S55':
            $add('S55: piasta wału i chłodzenie', 'Kontrola piasty koła pasowego wału (crank hub) przy modyfikacjach mocy oraz wydajności chłodzenia. Serwis olejowy co maks. 10 tys. km.', '/serwis/m-power', 'warning');
            break;
        case 'S58':
            $add('S58: serwis wyczynowy', 'Jednostka wysilona — krótkie interwały olejowe, kontrola chłodzenia i świec, serwis dyferencjału M. Przy torze — przegląd po każdym sezonie.', '/serwis/m-power');
            break;
        case 'S65':
        case 'S85':
            $add($family . ': panewki korbowodowe', 'Profilaktyczna wymiana panewek korbowodowych to standard w tych silnikach. Dodatkowo przepustnice (S65/S85) i VANOS (S85).', '/serwis/m-power', 'danger');
            break;
        default:
            if ($engine !== '') {
                $add('Silnik ' . $engine, 'Indywidualne zalecenia ustalamy po odczycie ISTA i historii serwisowej. Skontaktuj się z doradcą, aby omówić typowe usterki tej jednostki.', '/serwis/diagnostyka');
            }
    }

    $isAuto = str_contains($gearbox, 'automat') || str_contains($gearbox, 'steptronic') || str_contains($gearbox, 'hp')
        || $hasSa(['S205A', 'S2TBA', 'S2TB', 'S205', '205', '2TB', '2TBA']);
    if ($isAuto) {
        $add('Automatyczna skrzynia ZF (8HP / 6HP)', 'Mimo „oleju na całe życie” zalecamy wymianę oleju ZF z miską/filtrem co 80–120 tys. km oraz adaptację w ISTA. Szarpnięcia przy zmianie 1-2-3 to typowy sygnał do serwisu.', '/serwis/skrzynie-biegow', 'warning');
    }
    $isXdrive = str_contains($drive, 'xdrive') || str_contains($drive, '4x4') || str_contains($drive, 'awd');
    if ($isXdrive) {
        $add('xDrive: skrzynka rozdzielcza VTG/ATC', 'Szarpanie, „skakanie” na ciasnych zakrętach lub komunikat napędu to najczęściej olej w skrzynce rozdzielczej i serwomotor VTG. Wymiana oleju + kalibracja w ISTA zwykle rozwiązuje problem.', '/serwis/skrzynie-biegow', 'warning');
    }
    $add('Przegląd z wpisem do książki BMW (AOS)', 'Po każdym serwisie olejowym i przeglądzie wykonujemy elektroniczny wpis do książki serwisowej BMW (AOS) — widoczny w iDrive i w historii pojazdu, co podnosi wartość auta przy sprzedaży.', '/serwis/zawieszenie');
    return $out;
}
