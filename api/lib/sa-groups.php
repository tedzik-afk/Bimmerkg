<?php
/**
 * Grupowanie kodów wyposażenia SA/FA do czytelnej prezentacji (ekran + PDF).
 * Kody i nazwy pochodzą wyłącznie z katalogu (wyposażenie seryjne i opcje SA/FA osobno); grupa tematyczna
 * jest jedynie pomocą w czytaniu długiej listy (klasyfikacja po nazwie pozycji z katalogu).
 */
declare(strict_types=1);

const BK_SA_GROUPS = [
    'Napęd i podwozie',
    'Bezpieczeństwo i asystenci',
    'Oświetlenie i widoczność',
    'Komfort i klimatyzacja',
    'Fotele i wnętrze',
    'Multimedia i łączność',
    'Nadwozie i stylistyka',
    'Pakiety i wersje',
    'Rynek, dokumentacja i inne',
];

function bk_sa_group(string $code, string $name): string
{
    $n = mb_strtolower($name);
    $rules = [
        'Pakiety i wersje' => '/pakiet|package|linia|line\b|wersja|edition|m sport|individual/u',
        'Bezpieczeństwo i asystenci' => '/asystent|ostrzeg|alarm|czujnik|kamera|parkow|park distance|driving assist|pas ruchu|kolizj|airbag|poduszk|isofix|ciśnienia w oponach|head[- ]?up|night vision|tempomat/u',
        'Napęd i podwozie' => '/skrzyni|steptronic|xdrive|napęd|zawieszen|amortyz|hamul|układ kierown|kierownicy aktywn|opon|felg|(?<!doo)koła|kół|run[- ]?flat|dyferencj|hak|tempomat aktywny|adaptacyjne podwozie/u',
        'Oświetlenie i widoczność' => '/świat|reflektor|led|laser|xenon|lusterk|spryskiw|wycieraczk|oświetlen|ambient/u',
        'Komfort i klimatyzacja' => '/klimatyz|ogrzew|wentyl|komfort|bezkluczow|comfort access|soft close|domyk|elektryczn|roleta|dach|szyberdach|przyciemn|pilot|ogrzewanie postojowe/u',
        'Fotele i wnętrze' => '/fotel|siedze|tapicer|skór|kierownica|listw|podłokiet|wnętrz|dywanik|podsufit|uchwyt/u',
        'Multimedia i łączność' => '/radio|nawigac|idrive|live cockpit|harman|bowers|hi-?fi|głośnik|bluetooth|usb|telefon|connected|carplay|android|telematyk|teleserv|dab|tv|ekran|wyświetl|ładowanie indukc|wi-?fi|e-?call/u',
        'Nadwozie i stylistyka' => '/lakier|nadwozi|zderzak|spoiler|shadow|chrom|relingi|dach panoram|szyby|aerodynam|emblemat/u',
    ];
    foreach ($rules as $group => $re) {
        if (preg_match($re, $n)) {
            return $group;
        }
    }
    return 'Rynek, dokumentacja i inne';
}

/**
 * Normalizuje listę SA: format kodu, usunięcie duplikatów, grupa, sortowanie wg grup i kodów.
 * @param array<int,array<string,mixed>> $list
 * @return array<int,array{code:string,name:string,group:string}>
 */
function bk_sa_normalize(array $list): array
{
    $out = [];
    foreach ($list as $row) {
        if (!is_array($row)) {
            continue;
        }
        $code = strtoupper(preg_replace('/\s+/', '', (string) ($row['code'] ?? '')) ?? '');
        if ($code === '') {
            continue;
        }
        // Katalogi podają kody jako "205", "205A", "S205" lub "S205A" — ujednolicamy do "S205A".
        if (preg_match('/^0([0-9A-Z]{3})$/', $code, $m)) { // katalog Bawaria: "0205" = S205A
            $code = 'S' . $m[1] . 'A';
        } elseif (preg_match('/^S?([0-9][0-9A-Z]{2})A?$/', $code, $m)) {
            $code = 'S' . $m[1] . 'A';
        }
        if (isset($out[$code])) {
            continue;
        }
        $name = trim((string) ($row['name'] ?? ''));
        $group = (string) ($row['group'] ?? '');
        if (!in_array($group, BK_SA_GROUPS, true)) {
            $group = bk_sa_group($code, $name);
        }
        $out[$code] = ['code' => $code, 'name' => $name, 'group' => $group];
    }
    $order = array_flip(BK_SA_GROUPS);
    uasort($out, static fn($a, $b) => [$order[$a['group']] ?? 99, $a['code']] <=> [$order[$b['group']] ?? 99, $b['code']]);
    return array_values($out);
}
