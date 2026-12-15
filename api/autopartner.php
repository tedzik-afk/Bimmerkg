<?php
/**
 * BIMMERKINGZ — moduł API B2B Auto Partner (zamienniki pierwszego montażu OEM).
 *
 * Używany wewnętrznie przez api/vin-decode.php. Bezpośrednie wywołanie z przeglądarki zwraca 404,
 * dzięki czemu ceny hurtowe B2B nigdy nie opuszczają serwera.
 * Pamięć podręczna: api/cache/autopartner.json, 24 godziny.
 *
 * KONFIGURACJA (.env): AUTOPARTNER_API_URL, AUTOPARTNER_CLIENT_CODE, AUTOPARTNER_LOGIN, AUTOPARTNER_PASSWORD.
 * Format żądania/odpowiedzi należy dopasować do dokumentacji API otrzymanej od Auto Partner:
 * funkcje bk_ap_request_body() i bk_ap_parse_items() są jedynymi miejscami do zmiany.
 */
declare(strict_types=1);

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/bootstrap.php';

const BK_AP_BRANDS = ['ZF', 'IWIS', 'INA', 'MAHLE', 'MANN', 'MANN-FILTER', 'LEMFORDER', 'LEMFÖRDER', 'FEBI', 'ELRING', 'VICTOR REINZ', 'BOSCH', 'SACHS', 'HENGST'];

function bk_ap_configured(): bool
{
    return function_exists('curl_init')
        && bk_env('AUTOPARTNER_API_URL') !== null
        && bk_env('AUTOPARTNER_LOGIN') !== null
        && bk_env('AUTOPARTNER_PASSWORD') !== null;
}

/** Treść zapytania — dopasuj nazwy pól do dokumentacji API Auto Partner. */
function bk_ap_request_body(string $vin, string $query): array
{
    return [
        'clientCode' => (string) bk_env('AUTOPARTNER_CLIENT_CODE', ''),
        'login' => (string) bk_env('AUTOPARTNER_LOGIN', ''),
        'password' => (string) bk_env('AUTOPARTNER_PASSWORD', ''),
        'vin' => $vin,
        'query' => $query,
        'brands' => BK_AP_BRANDS,
    ];
}

/** Odczyt listy pozycji z odpowiedzi — zwraca [['brand'=>, 'name'=>, 'price'=>float], ...]. */
function bk_ap_parse_items(array $json): array
{
    $rows = $json['items'] ?? $json['products'] ?? $json['data'] ?? $json['result'] ?? $json;
    $items = [];
    foreach ((array) $rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $brand = strtoupper(trim((string) ($row['brand'] ?? $row['producer'] ?? $row['manufacturer'] ?? '')));
        $price = $row['price'] ?? $row['grossPrice'] ?? $row['priceGross'] ?? $row['netPrice'] ?? null;
        if ($brand === '' || !is_numeric($price)) {
            continue;
        }
        $items[] = ['brand' => $brand, 'name' => (string) ($row['name'] ?? $row['description'] ?? ''), 'price' => (float) $price];
    }
    return $items;
}

/**
 * Najtańsza oferta od preferowanych producentów OEM dla zapytania.
 * @return array{price:float,brand:string}|null  (price = cena zakupu, tylko do użytku serwerowego)
 */
function bk_ap_best_offer(string $vin, string $query): ?array
{
    $cacheKey = sha1($vin . '|' . $query);
    $cached = bk_cache_get('autopartner', $cacheKey, 86400);
    if ($cached !== null) {
        return $cached['offer'] ?? null;
    }
    if (!bk_ap_configured()) {
        return null;
    }
    $ch = curl_init((string) bk_env('AUTOPARTNER_API_URL'));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(bk_ap_request_body($vin, $query), JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
        CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_TIMEOUT => 15,
    ]);
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    $json = is_string($body) ? json_decode($body, true) : null;
    $offer = null;
    if ($status < 400 && is_array($json)) {
        $items = array_filter(bk_ap_parse_items($json), static fn($i) => in_array($i['brand'], BK_AP_BRANDS, true) && $i['price'] > 0);
        usort($items, static fn($a, $b) => $a['price'] <=> $b['price']);
        if ($items) {
            $offer = ['price' => (float) $items[0]['price'], 'brand' => (string) $items[0]['brand']];
        }
    }
    bk_cache_set('autopartner', $cacheKey, ['offer' => $offer], 86400);
    return $offer;
}
