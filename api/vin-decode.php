<?php
/**
 * BIMMERKINGZ — dekoder VIN BMW + wycena pakietów (OE Bawaria Motors / OEM Auto Partner).
 *
 * POST JSON {vin} — pełny 17-znakowy VIN albo 7 ostatnich znaków (np. D967945).
 * Wymaga zalogowania (api/auth.php) i nagłówka X-CSRF-Token.
 * Limit: 3 nowe numery VIN dziennie na konto (ponowne sprawdzenie zapisanego VIN nie zużywa limitu).
 * Kluczem auta są zawsze 7 ostatnich znaków ($vin7) — tak samo identyfikuje je katalog BMW.
 *
 * Źródło danych: WYŁĄCZNIE katalog sklepbawariamotors.pl (dane fabryczne egzemplarza: VIN, region, seria, typ, model,
 * nadwozie, przekładnia, silnik, data produkcji, wyposażenie seryjne, opcje SA/FA, ilości płynów) — api/lib/bawaria.php.
 * Żadnych danych szacowanych: gdy katalog nie odpowie, zwracamy błąd i nie zużywamy limitu.
 * Cache api/cache/vin-cache.json (30 dni) przechowuje tylko odczyty z katalogu (schemat BK_VIN_SCHEMA);
 * wpisy starsze, z innego źródła lub z mniej niż 10 kodami wyposażenia są pomijane i usuwane.
 * VIN_DEMO_MODE=1 — wyłącznie do testów wyglądu, wynik oznaczony jako DEMO i nigdy niezapisywany.
 */
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/lib/vin-local.php';
require __DIR__ . '/lib/sa-groups.php';
require __DIR__ . '/lib/advice.php';
require __DIR__ . '/lib/pricing.php';
require __DIR__ . '/lib/bawaria.php';
require __DIR__ . '/autopartner.php';

bk_require_post();
bk_session_start();
bk_require_csrf();

$user = bk_current_user();
if (!$user) {
    bk_json(['ok' => false, 'error' => 'Zaloguj się, aby korzystać z dekodera VIN.', 'auth' => false], 401);
}

$vin = bk_vin_normalize((string) (bk_input()['vin'] ?? ''));
if (!bk_vin_valid($vin)) {
    bk_json(['ok' => false, 'error' => 'Wpisz 7 ostatnich znaków VIN lub pełny 17-znakowy VIN (litery bez I, O, Q oraz cyfry).'], 422);
}
$vin7 = bk_vin7($vin);
$vinFull = bk_vin_is_full($vin);

/** Minimalna liczba kodów wyposażenia, poniżej której wynik z cache uznajemy za niepełny i pobieramy ponownie. */
const BK_SA_MIN_CACHED = 10;
/** Wersja formatu wpisu w cache (3 = vehicleInfo: dane, seryjne, opcje, płyny, akcje techniczne). */
const BK_VIN_SCHEMA = 3;

$userId = (string) $user['id'];
$today = date('Y-m-d');
$known = false;
$newToday = 0;
foreach (($user['vins'] ?? []) as $row) {
    if (bk_vin7((string) ($row['vin'] ?? '')) === $vin7) {
        $known = true;
    }
    if (str_starts_with((string) ($row['first_checked'] ?? ''), $today)) {
        $newToday++;
    }
}
if (!$known && $newToday >= BK_VIN_DAILY_LIMIT) {
    bk_json(['ok' => false, 'error' => 'Wykorzystano dzienny limit ' . BK_VIN_DAILY_LIMIT . ' nowych numerów VIN. Wcześniej sprawdzone VIN-y możesz otwierać bez limitu, a nowe — jutro. Pilna sprawa? Zadzwoń: ' . BK_SITE_PHONE . '.'], 429);
}

$local = bk_vin_local_decode($vin);
if ($local['is_bmw_group'] === false) {
    bk_json(['ok' => false, 'error' => 'Ten numer VIN nie wygląda na samochód grupy BMW (prefiks ' . substr($vin, 0, 3) . '). Sprawdź numer w dowodzie rejestracyjnym (pole E).'], 422);
}

/** Dane demonstracyjne — tylko przy VIN_DEMO_MODE=1. Oznaczone w odpowiedzi jako DEMO, nigdy nie trafiają do cache. */
function bk_demo_vehicle(): array
{
    return [
        'vin' => 'WBA6A81000D967945', 'region' => 'ECE', 'series' => "BMW 6'", 'type' => 'Gran Coupé', 'model' => '640dX',
        'body' => 'F06 Gran Coupé', 'gearbox' => 'Automatyczna', 'engine_code' => 'N57Z', 'production_date' => '2014-06-25',
        'power' => '', 'drive' => 'xDrive (4x4)', 'paint' => '', 'upholstery' => '',
        'standard' => [
            ['code' => 'S205A', 'name' => 'Automatyczna skrzynia biegów Steptronic'],
            ['code' => 'S534A', 'name' => 'Automatyczna klimatyzacja'],
            ['code' => 'S2VBA', 'name' => 'Kontrola ciśnienia w oponach'],
        ],
        'sa' => [
            ['code' => 'S302A', 'name' => 'Alarm'],
            ['code' => 'S494A', 'name' => 'Ogrzewanie siedzeń kierowcy i pasażera'],
            ['code' => 'S337A', 'name' => 'Pakiet sportowy M'],
        ],
        'fluids' => [['name' => 'Olej silnikowy z filtrem', 'value' => 'DEMO']],
    ];
}

/** Czy wpis z cache jest kompletnym odczytem z katalogu w aktualnym formacie. */
function bk_vin_cache_valid(?array $row): bool
{
    if (!is_array($row) || (int) ($row['schema'] ?? 0) !== BK_VIN_SCHEMA || ($row['source'] ?? '') !== 'bawaria') {
        return false;
    }
    $v = (array) ($row['vehicle'] ?? []);
    return count((array) ($v['standard'] ?? [])) + count((array) ($v['sa'] ?? [])) >= BK_SA_MIN_CACHED;
}

/** Usuwa z cache wpisy niepełne, starego formatu lub z innego źródła (np. dawne szacunki AI). */
function bk_vin_cache_prune(): void
{
    $file = BK_CACHE_DIR . '/vin-cache.json';
    if (!is_file($file)) {
        return;
    }
    try {
        bk_json_store($file, static function (array &$all): void {
            foreach ($all as $k => $row) {
                if (!bk_vin_cache_valid(is_array($row['v'] ?? null) ? $row['v'] : null)) {
                    unset($all[$k]);
                }
            }
        });
    } catch (Throwable) {
    }
}

$source = 'bawaria';
$vehicle = null;
$live = [];
$cached = bk_cache_get('vin-cache', $vin7, 30 * 86400);
if (bk_vin_cache_valid($cached) && (!$vinFull || ($cached['vehicle']['vin'] ?? '') === $vin)) {
    $vehicle = $cached['vehicle'];
    $live = (array) ($cached['live'] ?? []);
} elseif ($cached !== null) {
    bk_vin_cache_prune();
}

if (!is_array($vehicle)) {
    $error = '';
    if (BkBawariaClient::configured()) {
        try {
            $client = new BkBawariaClient();
            $result = $client->decodeVin($vin);
            if (is_array($result) && isset($result['choices'])) {
                // 7 znaków pasuje do kilku aut — klient wybiera pełny VIN (bez zużycia limitu).
                bk_json(['ok' => true, 'choices' => $result['choices'], 'vin7' => $vin7,
                    'notice' => 'Końcówka ' . $vin7 . ' pasuje do kilku pojazdów w katalogu. Wybierz swój samochód (porównaj pełny VIN z dowodem rejestracyjnym, pole E).']);
            }
            if (is_array($result) && ($result['standard'] || $result['sa'])) {
                $vehicle = $result;
                // Ceny OE z katalogu (cena zakupu konta) — zostają na serwerze, w wycenie tylko widełki po narzucie.
                $forPrices = $vehicle;
                $forPrices['drive'] = (string) (($vehicle['drive'] ?? '') ?: ($vehicle['drive_hint'] ?? ''));
                $forPrices['sa'] = array_merge((array) ($vehicle['standard'] ?? []), (array) ($vehicle['sa'] ?? []));
                $keys = bk_pricing_jobs_for($forPrices, bk_engine_family((string) $vehicle['engine_code']));
                foreach ($client->jobPrices($vehicle, $keys, bk_pricing_jobs()) as $key => $oe) {
                    $live[$key]['oe'] = $oe;
                }
            } else {
                $error = $client->lastError;
            }
        } catch (Throwable) {
            $vehicle = null;
        }
    } else {
        $error = 'Katalog BMW nie jest skonfigurowany.';
    }
    if (!is_array($vehicle) && bk_env_bool('VIN_DEMO_MODE')) {
        $vehicle = bk_demo_vehicle();
        $source = 'demo';
    }
    if (!is_array($vehicle)) {
        // Brak prawdziwych danych = brak wyniku. Nie zapisujemy VIN-u i nie zużywamy limitu.
        // Komunikaty dla klienta są stałe — tekst błędu adaptera katalogu nie trafia do przeglądarki.
        $notFound = str_contains($error, 'nie znalazł');
        bk_json(['ok' => false, 'catalog' => false, 'error' => $notFound
            ? 'Katalog nie znalazł pojazdu o numerze kończącym się na ' . $vin7 . '. Sprawdź numer w dowodzie rejestracyjnym (pole E) lub wpisz pełny 17-znakowy VIN.'
            : 'Katalog BMW jest chwilowo niedostępny, więc nie możemy pokazać oryginalnych danych pojazdu (nie pokazujemy danych szacunkowych). Spróbuj za kilka minut lub zadzwoń: ' . BK_SITE_PHONE . '. Limit nie został zużyty.'], $notFound ? 404 : 503);
    }
    if (bk_ap_configured()) {
        $jobs = bk_pricing_jobs();
        foreach (bk_pricing_jobs_for($vehicle, bk_engine_family((string) ($vehicle['engine_code'] ?? ''))) as $key) {
            $sum = 0.0;
            $brands = [];
            $complete = true;
            foreach ($jobs[$key]['parts'] as [$label, $query, $qty]) {
                $offer = bk_ap_best_offer((string) ($vehicle['vin'] ?: $vin), $query);
                if ($offer === null) {
                    $complete = false;
                    break;
                }
                $sum += $offer['price'] * $qty;
                $brands[] = $offer['brand'];
            }
            $live[$key]['oem'] = $complete ? $sum : null;
            $live[$key]['oem_brands'] = array_values(array_unique($brands));
        }
    }
    $vehicle['standard'] = bk_sa_normalize((array) ($vehicle['standard'] ?? []));
    $vehicle['sa'] = bk_sa_normalize((array) ($vehicle['sa'] ?? []));
    if ($source === 'bawaria') {
        bk_cache_set('vin-cache', $vin7, ['schema' => BK_VIN_SCHEMA, 'vehicle' => $vehicle, 'live' => $live, 'source' => 'bawaria'], 30 * 86400);
    }
}

// Pełny VIN z katalogu (dla 7 znaków uzupełnia numer).
if ($source === 'bawaria' && preg_match('/^[A-HJ-NPR-Z0-9]{17}$/', (string) ($vehicle['vin'] ?? ''))) {
    $vin = (string) $vehicle['vin'];
}
$family = bk_engine_family((string) ($vehicle['engine_code'] ?? ''));
$cylinders = bk_engine_cylinders($family);
// Zalecenia i wycena biorą pod uwagę całe wyposażenie (seryjne + opcje).
$forRules = $vehicle;
$forRules['drive'] = (string) (($vehicle['drive'] ?? '') ?: ($vehicle['drive_hint'] ?? ''));
$forRules['sa'] = array_merge((array) ($vehicle['standard'] ?? []), (array) ($vehicle['sa'] ?? []));

// Zapis VIN na koncie (z ponowną kontrolą limitu w transakcji). Dane demo nie są zapisywane.
$allowed = true;
if ($source === 'bawaria') {
    try {
        $allowed = bk_json_store(bk_users_file(), function (array &$users) use ($userId, $vin, $vehicle, $today): bool {
            if (!isset($users[$userId])) {
                return false;
            }
            $list = $users[$userId]['vins'] ?? [];
            $count = 0;
            $label = trim((string) ($vehicle['series'] ?? '') . ' ' . (string) ($vehicle['model'] ?? ''));
            foreach ($list as $i => $row) {
                if (bk_vin7((string) ($row['vin'] ?? '')) === bk_vin7($vin)) {
                    $list[$i]['last_checked'] = date('Y-m-d H:i:s');
                    if (strlen($vin) === 17) {
                        $list[$i]['vin'] = $vin;
                    }
                    if ($label !== '') {
                        $list[$i]['model'] = $label;
                        $list[$i]['engine'] = (string) $vehicle['engine_code'];
                    }
                    $users[$userId]['vins'] = $list;
                    return true;
                }
                if (str_starts_with((string) ($row['first_checked'] ?? ''), $today)) {
                    $count++;
                }
            }
            if ($count >= BK_VIN_DAILY_LIMIT) {
                return false;
            }
            $now = date('Y-m-d H:i:s');
            $list[] = ['vin' => $vin, 'model' => $label, 'engine' => (string) ($vehicle['engine_code'] ?? ''), 'first_checked' => $now, 'last_checked' => $now];
            $users[$userId]['vins'] = $list;
            return true;
        });
    } catch (Throwable) {
        $allowed = true;
    }
}
if (!$allowed) {
    bk_json(['ok' => false, 'error' => 'Wykorzystano dzienny limit nowych numerów VIN.'], 429);
}

$fresh = bk_current_user();
$str = static fn(string $k): string => (string) ($vehicle[$k] ?? '');
bk_json([
    'ok' => true,
    'vin' => $vin,
    'vin7' => $vin7,
    'source' => $source === 'bawaria' ? 'catalog' : $source, // nazwa dostawcy nie trafia do przeglądarki
    'catalog' => $source === 'bawaria',
    'notice' => $source === 'demo' ? 'TRYB DEMO: przykładowe dane, nie odczyt katalogu (VIN_DEMO_MODE=1). Wyłącz po skonfigurowaniu katalogu.' : '',
    'vehicle' => [
        'vin' => $str('vin') ?: $vin,
        'region' => $str('region'),
        'series' => $str('series'),
        'type' => $str('type'),
        'model' => $str('model'),
        'body' => $str('body'),
        'gearbox' => $str('gearbox'),
        'engine_code' => $str('engine_code'),
        'engine_family' => $family,
        'production_date' => $str('production_date'),
        'power' => $str('power'),
        'drive' => $str('drive'),
        'paint' => $str('paint'),
        'upholstery' => $str('upholstery'),
        'standard' => array_values((array) ($vehicle['standard'] ?? [])),
        'sa' => array_values((array) ($vehicle['sa'] ?? [])),
        'fluids' => array_values(array_map(static fn($f) => ['name' => (string) ($f['name'] ?? ''), 'value' => (string) ($f['value'] ?? ''), 'note' => (string) ($f['note'] ?? '')], (array) ($vehicle['fluids'] ?? []))),
        'extra' => array_values(array_map(static fn($e) => ['label' => (string) ($e['label'] ?? ''), 'value' => (string) ($e['value'] ?? '')], (array) ($vehicle['extra'] ?? []))),
        'campaigns' => array_values(array_map(static fn($c) => ['code' => (string) ($c['code'] ?? ''), 'name' => (string) ($c['name'] ?? '')], (array) ($vehicle['campaigns'] ?? []))),
        'sa_groups' => BK_SA_GROUPS,
    ],
    'advice' => bk_vehicle_advice($forRules),
    'quotes' => bk_build_quotes($forRules, $family, $cylinders, $live),
    'user' => $fresh ? bk_public_user($fresh) : null,
]);
