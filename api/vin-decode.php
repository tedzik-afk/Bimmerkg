<?php
/**
 * BIMMERKINGZ — dekoder VIN BMW + wycena pakietów (OE Bawaria Motors / OEM Auto Partner).
 *
 * POST JSON {vin} — pełny 17-znakowy VIN albo 7 ostatnich znaków (np. D967945).
 * Wymaga zalogowania (api/auth.php) i nagłówka X-CSRF-Token.
 * Limit: 3 nowe numery VIN dziennie na konto (ponowne sprawdzenie zapisanego VIN nie zużywa limitu).
 * Kluczem auta są zawsze 7 ostatnich znaków ($vin7) — tak samo identyfikuje je katalog BMW.
 *
 * Źródła danych (w tej kolejności):
 *   1. cache api/cache/vin-cache.json (30 dni; wpisy z mniej niż 10 kodami SA są pomijane i liczone od nowa),
 *   2. katalog Bawaria Motors (dane fabryczne egzemplarza),
 *   3. model OpenAI — tylko dla pełnego VIN; wynik oznaczony jako szacunek (typowa konfiguracja typu i rocznika),
 *   4. VIN_DEMO_MODE=1 — dane przykładowe.
 */
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/lib/vin-local.php';
require __DIR__ . '/lib/sa-groups.php';
require __DIR__ . '/lib/vin-ai.php';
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

/** Minimalna liczba kodów SA, poniżej której wynik z cache uznajemy za niepełny i liczymy ponownie. */
const BK_SA_MIN_CACHED = 10;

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

/** Dane demonstracyjne — tylko przy VIN_DEMO_MODE=1, gdy katalog nie odpowiada. Oznaczone w odpowiedzi. */
function bk_demo_vehicle(): array
{
    return [
        'model' => '320d xDrive Sedan', 'body' => 'G20 (Seria 3)', 'production_date' => '2019-07',
        'engine_code' => 'B47D20B', 'power' => '140 kW / 190 KM', 'gearbox' => 'Automatyczna ZF 8HP (Steptronic)',
        'drive' => 'xDrive (4x4)', 'paint' => '475 — Black Sapphire metalic', 'upholstery' => 'KHSW — Vernasca, czarna',
        'sa' => [
            ['code' => 'S205A', 'name' => 'Automatyczna skrzynia biegów Steptronic'],
            ['code' => 'S2TBA', 'name' => 'Sportowa automatyczna skrzynia biegów Steptronic'],
            ['code' => 'S2VBA', 'name' => 'Kontrola ciśnienia w oponach'],
            ['code' => 'S302A', 'name' => 'Alarm'],
            ['code' => 'S430A', 'name' => 'Lusterka wewn./zewn. z funkcją automatycznego przyciemniania'],
            ['code' => 'S494A', 'name' => 'Ogrzewanie siedzeń kierowcy i pasażera'],
            ['code' => 'S534A', 'name' => 'Automatyczna klimatyzacja'],
            ['code' => 'S544A', 'name' => 'Tempomat z funkcją hamowania'],
            ['code' => 'S5ACA', 'name' => 'Asystent świateł drogowych'],
            ['code' => 'S6AKA', 'name' => 'Connected Drive Services'],
            ['code' => 'S6U3A', 'name' => 'BMW Live Cockpit Professional'],
            ['code' => 'S337A', 'name' => 'Pakiet sportowy M'],
        ],
    ];
}

/** Usuwa z cache wpisy z niepełną listą wyposażenia (np. stare wyniki sprzed rozbudowy dekodera). */
function bk_vin_cache_prune(): void
{
    $file = BK_CACHE_DIR . '/vin-cache.json';
    if (!is_file($file)) {
        return;
    }
    try {
        bk_json_store($file, static function (array &$all): void {
            foreach ($all as $k => $row) {
                if (count((array) ($row['v']['vehicle']['sa'] ?? [])) < BK_SA_MIN_CACHED) {
                    unset($all[$k]);
                }
            }
        });
    } catch (Throwable) {
    }
}

$source = 'local';
$cached = bk_cache_get('vin-cache', $vin7, 30 * 86400);
if ($cached === null) {
    // Stare wpisy mogły być zapisane pod pełnym VIN.
    $cached = $vinFull ? bk_cache_get('vin-cache', $vin, 30 * 86400) : null;
}
$vehicle = null;
$live = [];
if ($cached !== null && count((array) ($cached['vehicle']['sa'] ?? [])) >= BK_SA_MIN_CACHED) {
    $vehicle = $cached['vehicle'] ?? null;
    $live = (array) ($cached['live'] ?? []);
    $source = (string) ($cached['source'] ?? 'cache');
} elseif ($cached !== null) {
    bk_vin_cache_prune();
}

if (!is_array($vehicle)) {
    if (BkBawariaClient::configured()) {
        try {
            $client = new BkBawariaClient();
            $vehicle = $client->decodeVin($vin);
            if (is_array($vehicle)) {
                $source = 'bawaria';
                if ($vinFull) {
                    bk_type_code_learn((string) $local['type_code'], $vehicle);
                }
                $familyForJobs = bk_engine_family((string) ($vehicle['engine_code'] ?? ''));
                $jobs = bk_pricing_jobs();
                foreach (bk_pricing_jobs_for($vehicle, $familyForJobs) as $key) {
                    $sumOe = 0.0;
                    $complete = true;
                    foreach ($jobs[$key]['parts'] as [$label, $query, $qty]) {
                        $price = $client->partPrice($vin, $query);
                        if ($price === null) {
                            $complete = false;
                            break;
                        }
                        $sumOe += $price * $qty;
                    }
                    $live[$key]['oe'] = $complete ? $sumOe : null;
                }
            }
        } catch (Throwable) {
            $vehicle = null;
        }
    }
    if (!is_array($vehicle) && $vinFull) {
        try {
            $vehicle = bk_vin_ai_decode($vin, $local);
            if (is_array($vehicle)) {
                $source = 'ai';
            }
        } catch (Throwable) {
            $vehicle = null;
        }
    }
    if (!is_array($vehicle) && bk_env_bool('VIN_DEMO_MODE')) {
        $vehicle = bk_demo_vehicle();
        $source = 'demo';
    }
    if (is_array($vehicle) && bk_ap_configured()) {
        $jobs = bk_pricing_jobs();
        foreach (bk_pricing_jobs_for($vehicle, bk_engine_family((string) ($vehicle['engine_code'] ?? ''))) as $key) {
            $sum = 0.0;
            $brands = [];
            $complete = true;
            foreach ($jobs[$key]['parts'] as [$label, $query, $qty]) {
                $offer = bk_ap_best_offer($vin, $query);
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
    if (is_array($vehicle)) {
        $vehicle['sa'] = bk_sa_normalize((array) ($vehicle['sa'] ?? []));
    }
    if (is_array($vehicle) && $source !== 'demo') {
        bk_cache_set('vin-cache', $vin7, ['vehicle' => $vehicle, 'live' => $live, 'source' => $source], 30 * 86400);
    }
}

$catalogOk = is_array($vehicle);
if (!$catalogOk) {
    $vehicle = ['model' => '', 'body' => '', 'production_date' => '', 'engine_code' => '', 'power' => '', 'gearbox' => '', 'drive' => '', 'paint' => '', 'upholstery' => '', 'sa' => []];
}
$family = bk_engine_family((string) ($vehicle['engine_code'] ?? ''));
$cylinders = bk_engine_cylinders($family);

// Zapis VIN na koncie (z ponowną kontrolą limitu w transakcji).
// Krótki VIN bez odpowiedzi katalogu nie daje żadnych danych — nie zapisujemy go i nie zużywa limitu.
$allowed = true;
if ($catalogOk || $vinFull) {
    try {
        $allowed = bk_json_store(bk_users_file(), function (array &$users) use ($userId, $vin, $vehicle, $today): bool {
            if (!isset($users[$userId])) {
                return false;
            }
            $list = $users[$userId]['vins'] ?? [];
            $count = 0;
            foreach ($list as $i => $row) {
                if (bk_vin7((string) ($row['vin'] ?? '')) === bk_vin7($vin)) {
                    $list[$i]['last_checked'] = date('Y-m-d H:i:s');
                    if (strlen($vin) === 17) {
                        $list[$i]['vin'] = $vin;
                    }
                    if (!empty($vehicle['model'])) {
                        $list[$i]['model'] = (string) $vehicle['model'];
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
            $list[] = ['vin' => $vin, 'model' => (string) ($vehicle['model'] ?? ''), 'engine' => (string) ($vehicle['engine_code'] ?? ''), 'first_checked' => $now, 'last_checked' => $now];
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
bk_json([
    'ok' => true,
    'vin' => $vin,
    'source' => $source,
    'catalog' => $catalogOk,
    'vin7' => $vin7,
    'ai_confidence' => $source === 'ai' ? (string) ($vehicle['ai_confidence'] ?? '') : '',
    'notice' => match (true) {
        $source === 'demo' => 'Tryb demonstracyjny: przykładowe dane pojazdu (VIN_DEMO_MODE=1). Wyłącz po skonfigurowaniu katalogu.',
        $source === 'ai' => 'Specyfikacja szacunkowa (AI) na podstawie kodu typu i rocznika z numeru VIN — to typowa konfiguracja dla tego modelu, a nie odczyt danych fabrycznych Twojego egzemplarza. Lakier, tapicerkę i rzeczywiste kody SA potwierdzimy w ISTA lub katalogu BMW.',
        !$catalogOk && !$vinFull => 'Po 7 ostatnich znakach dane pojazdu odczytuje katalog BMW, który jest chwilowo niedostępny. Wpisz pełny 17-znakowy VIN (dowód rejestracyjny, pole E) albo zadzwoń: ' . BK_SITE_PHONE . '.',
        !$catalogOk => 'Katalog części jest chwilowo niedostępny — pokazujemy dane odczytane z samego numeru VIN i orientacyjne widełki. Pełną specyfikację potwierdzimy telefonicznie.',
        default => '',
    },
    'local' => $local,
    'vehicle' => [
        'model' => (string) ($vehicle['model'] ?? ''),
        'body' => (string) ($vehicle['body'] ?? ''),
        'production_date' => (string) ($vehicle['production_date'] ?? ''),
        'engine_code' => (string) ($vehicle['engine_code'] ?? ''),
        'engine_family' => $family,
        'power' => (string) ($vehicle['power'] ?? ''),
        'gearbox' => (string) ($vehicle['gearbox'] ?? ''),
        'drive' => (string) ($vehicle['drive'] ?? ''),
        'paint' => (string) ($vehicle['paint'] ?? ''),
        'upholstery' => (string) ($vehicle['upholstery'] ?? ''),
        'sa' => bk_sa_normalize((array) ($vehicle['sa'] ?? [])),
        'sa_groups' => BK_SA_GROUPS,
    ],
    'advice' => bk_vehicle_advice($vehicle),
    'quotes' => bk_build_quotes($vehicle, $family, $cylinders, $live),
    'user' => $fresh ? bk_public_user($fresh) : null,
]);
