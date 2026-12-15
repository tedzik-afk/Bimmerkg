<?php
/**
 * BIMMERKINGZ — wyceny orientacyjne (widełki) dla pakietów serwisowych dobranych po VIN.
 *
 * Źródła cen (w kolejności):
 *  1. Ceny na żywo: OE z katalogu Bawaria Motors (api/lib/bawaria.php) × PARTS_OE_MARKUP_MULTIPLIER,
 *     OEM z API Auto Partner (api/autopartner.php) × PARTS_OEM_MARKUP_MULTIPLIER.
 *  2. Widełki zapasowe poniżej (ceny detaliczne brutto w zł) — WŁAŚCICIEL MUSI JE ZWERYFIKOWAĆ
 *     i aktualizować; są wyświetlane jako „orientacyjne”, gdy ceny na żywo są niedostępne.
 *
 * Ceny zakupu (hurtowe B2B) nigdy nie są zwracane do przeglądarki — tylko zaokrąglone widełki po narzucie.
 */
declare(strict_types=1);

/**
 * Pakiety: klucz => [nazwa, robocizna (zmienna .env lub null), opis zakresu, części [opis, zapytanie do katalogu, ilość],
 *                    widełki zapasowe [klasa silnika => [oe_min, oe_max, oem_min, oem_max]]]
 */
function bk_pricing_jobs(): array
{
    return [
        'oil' => [
            'name' => 'Serwis olejowy + wpis do książki BMW (AOS)',
            'labor_env' => 'LABOR_OIL_SERVICE', 'labor_default' => 350.0,
            'scope' => 'Olej BMW LL wg normy silnika, filtr oleju z uszczelkami, korek spustowy, reset CBS i elektroniczny wpis AOS.',
            'parts' => [['Filtr oleju (wkład z uszczelkami)', 'filtr oleju', 1], ['Olej silnikowy BMW Longlife', 'olej silnikowy', 1], ['Korek spustowy / podkładka', 'korek spustowy miski olejowej', 1]],
            'fallback' => ['4' => [420, 620, 300, 460], '6' => [520, 760, 360, 560], '8' => [700, 1050, 480, 760], '3' => [400, 580, 280, 430]],
        ],
        'timing' => [
            'name' => 'Rozrząd — komplet (łańcuchy, prowadnice, napinacz, ślizgi, uszczelnienia)',
            'labor_env' => null, 'labor_default' => 0.0,
            'scope' => 'Zestaw łańcuchów z prowadnicami i napinaczem, koła zębate wg potrzeby, uszczelniacze i śruby jednorazowe; wpis AOS po pracach.',
            'parts' => [['Zestaw łańcucha rozrządu', 'zestaw łańcucha rozrządu', 1], ['Napinacz łańcucha', 'napinacz łańcucha', 1], ['Uszczelnienia i śruby jednorazowe', 'uszczelka pokrywy rozrządu', 1]],
            'fallback' => ['4' => [2600, 4200, 1500, 2600], '6' => [3400, 5600, 2000, 3400], '3' => [2400, 3800, 1400, 2400], '8' => [5200, 8200, 3200, 5200]],
        ],
        'zf' => [
            'name' => 'Serwis automatycznej skrzyni ZF 8HP/6HP + adaptacja ISTA',
            'labor_env' => 'LABOR_ZF_SERVICE', 'labor_default' => 650.0,
            'scope' => 'Miska olejowa z filtrem, olej ZF Lifeguard w ilości wg skrzyni, śruby, kontrola mechatroniki i adaptacja w ISTA.',
            'parts' => [['Miska olejowa z filtrem ZF', 'miska olejowa skrzyni z filtrem', 1], ['Olej ZF Lifeguard 8 / 6', 'olej skrzyni automatycznej', 7]],
            'fallback' => ['4' => [1300, 1900, 850, 1300], '6' => [1300, 1950, 850, 1350], '8' => [1500, 2200, 950, 1500], '3' => [1250, 1850, 800, 1250]],
        ],
        'vtg' => [
            'name' => 'Serwis skrzynki rozdzielczej xDrive (VTG/ATC) + kalibracja',
            'labor_env' => null, 'labor_default' => 450.0,
            'scope' => 'Wymiana oleju w skrzynce rozdzielczej, kontrola serwomotoru VTG i kół zębatych, kalibracja w ISTA.',
            'parts' => [['Olej skrzynki rozdzielczej BMW', 'olej skrzynki rozdzielczej', 1], ['Śruby/uszczelki korków', 'korek skrzynki rozdzielczej', 1]],
            'fallback' => ['4' => [260, 420, 180, 300], '6' => [260, 420, 180, 300], '8' => [300, 480, 200, 340], '3' => [260, 420, 180, 300]],
        ],
    ];
}

/** Robocizna rozrządu zależna od liczby cylindrów (zmienne .env). */
function bk_labor_for(string $jobKey, array $job, int $cylinders): float
{
    if ($jobKey === 'timing') {
        return $cylinders >= 6
            ? bk_env_float('LABOR_TIMING_CHAIN_6CYL', 3200)
            : bk_env_float('LABOR_TIMING_CHAIN_4CYL', 2400);
    }
    return $job['labor_env'] ? bk_env_float($job['labor_env'], (float) $job['labor_default']) : (float) $job['labor_default'];
}

function bk_round10(float $v): int
{
    return (int) (round($v / 10) * 10);
}

/** Które pakiety pokazać dla danego pojazdu. */
function bk_pricing_jobs_for(array $vehicle, string $family): array
{
    $keys = ['oil'];
    $chainProne = ['N47', 'B47', 'N57', 'B57', 'N20', 'N26', 'N13', 'B48', 'B46', 'B38', 'N43', 'N46', 'N45', 'N42', 'N63', 'S63'];
    if (in_array($family, $chainProne, true)) {
        $keys[] = 'timing';
    }
    $gearbox = strtolower((string) ($vehicle['gearbox'] ?? ''));
    $saText = strtoupper(implode(' ', array_map(static fn($s) => (string) ($s['code'] ?? ''), (array) ($vehicle['sa'] ?? []))));
    if (str_contains($gearbox, 'automat') || str_contains($gearbox, 'steptronic') || str_contains($gearbox, 'hp')
        || preg_match('/\bS?205A?\b|\bS?2TBA?\b/', $saText)) {
        $keys[] = 'zf';
    }
    $drive = strtolower((string) ($vehicle['drive'] ?? ''));
    if (str_contains($drive, 'xdrive') || str_contains($drive, '4x4') || str_contains($drive, 'awd')) {
        $keys[] = 'vtg';
    }
    return $keys;
}

/**
 * Buduje wyceny. $live = ['jobKey' => ['oe' => float|null (cena zakupu suma), 'oem' => float|null, 'oem_brands' => [...]]]
 * Zwraca wyłącznie widełki po narzucie, zaokrąglone do 10 zł.
 */
function bk_build_quotes(array $vehicle, string $family, int $cylinders, array $live = []): array
{
    $jobs = bk_pricing_jobs();
    $oeMul = bk_env_float('PARTS_OE_MARKUP_MULTIPLIER', 1.25);
    $oemMul = bk_env_float('PARTS_OEM_MARKUP_MULTIPLIER', 1.35);
    $class = (string) min(8, max(3, $cylinders));
    if (!in_array($class, ['3', '4', '6', '8'], true)) {
        $class = $cylinders >= 8 ? '8' : ($cylinders >= 6 ? '6' : '4');
    }
    $quotes = [];
    foreach (bk_pricing_jobs_for($vehicle, $family) as $key) {
        $job = $jobs[$key];
        $fb = $job['fallback'][$class] ?? $job['fallback']['4'];
        $liveOe = $live[$key]['oe'] ?? null;
        $liveOem = $live[$key]['oem'] ?? null;
        $oe = is_float($liveOe) && $liveOe > 0
            ? [bk_round10($liveOe * $oeMul), bk_round10($liveOe * $oeMul * 1.12)]
            : [(int) $fb[0], (int) $fb[1]];
        $oem = is_float($liveOem) && $liveOem > 0
            ? [bk_round10($liveOem * $oemMul), bk_round10($liveOem * $oemMul * 1.15)]
            : [(int) $fb[2], (int) $fb[3]];
        $labor = bk_round10(bk_labor_for($key, $job, $cylinders));
        $quotes[] = [
            'key' => $key,
            'name' => $job['name'],
            'scope' => $job['scope'],
            'parts' => array_map(static fn($p) => ['name' => $p[0], 'qty' => $p[2]], $job['parts']),
            'labor' => $labor,
            'oe' => ['min' => $oe[0], 'max' => $oe[1], 'live' => is_float($liveOe) && $liveOe > 0, 'supplier' => 'Oryginał OE BMW (Bawaria Motors)'],
            'oem' => ['min' => $oem[0], 'max' => $oem[1], 'live' => is_float($liveOem) && $liveOem > 0, 'supplier' => 'Zamiennik pierwszego montażu OEM (Auto Partner)',
                'brands' => array_values(array_slice((array) ($live[$key]['oem_brands'] ?? []), 0, 6))],
        ];
    }
    return $quotes;
}
