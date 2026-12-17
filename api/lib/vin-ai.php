<?php
/**
 * BIMMERKINGZ — specyfikacja BMW szacowana przez model OpenAI (gdy katalog Bawaria Motors nie zwrócił danych).
 *
 * Wejście: pełny 17-znakowy VIN — kod typu (znaki 4–7, VDS), rocznik (10. znak) oraz wpis ze słownika
 * kodów typu (api/lib/bmw-type-codes.php + kody nauczone z katalogu). Z samych 7 ostatnich znaków
 * nie da się niczego wywnioskować, dlatego dla krótkiego VIN moduł nie jest wywoływany.
 *
 * WAŻNE: wynik to typowa konfiguracja dla danego typu i rocznika, a nie odczyt danych fabrycznych
 * konkretnego egzemplarza. Odpowiedź API i interfejs oznaczają go jako szacunek (source = 'ai').
 * Lakier i tapicerka są indywidualne dla auta — moduł ich nie zgaduje.
 */
declare(strict_types=1);

const BK_VIN_AI_MODEL = 'gpt-4o-mini';
const BK_TYPE_CODES_TTL = 365 * 86400;

function bk_vin_ai_configured(): bool
{
    return bk_env('OPENAI_API_KEY') !== null && function_exists('curl_init');
}

/** Wpis słownika dla kodu typu: najpierw ręczny, potem nauczony z katalogu. */
function bk_type_code_lookup(string $typeCode): ?array
{
    if ($typeCode === '') {
        return null;
    }
    static $manual = null;
    if ($manual === null) {
        $file = __DIR__ . '/bmw-type-codes.php';
        $manual = is_file($file) ? (array) (require $file) : [];
    }
    if (isset($manual[$typeCode]) && is_array($manual[$typeCode])) {
        return $manual[$typeCode] + ['source' => 'manual'];
    }
    $learned = bk_cache_get('type-codes', $typeCode, BK_TYPE_CODES_TTL);
    return $learned ? $learned + ['source' => 'catalog'] : null;
}

/** Zapamiętuje kod typu z prawdziwej odpowiedzi katalogu (tylko pola modelowe, bez danych egzemplarza). */
function bk_type_code_learn(string $typeCode, array $vehicle): void
{
    if ($typeCode === '' || empty($vehicle['model'])) {
        return;
    }
    $entry = [];
    foreach (['model', 'body', 'engine_code', 'power', 'gearbox', 'drive'] as $k) {
        if (!empty($vehicle[$k])) {
            $entry[$k] = (string) $vehicle[$k];
        }
    }
    bk_cache_set('type-codes', $typeCode, $entry, BK_TYPE_CODES_TTL);
}

function bk_vin_ai_schema(): array
{
    $str = ['type' => 'string'];
    return [
        'type' => 'object',
        'properties' => [
            'model' => $str, 'body' => $str, 'production_date' => $str, 'engine_code' => $str,
            'power' => $str, 'gearbox' => $str, 'drive' => $str,
            'confidence' => ['type' => 'string', 'enum' => ['niska', 'średnia', 'wysoka']],
            'sa' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'code' => $str,
                        'name' => $str,
                        'group' => ['type' => 'string', 'enum' => BK_SA_GROUPS],
                    ],
                    'required' => ['code', 'name', 'group'],
                    'additionalProperties' => false,
                ],
            ],
        ],
        'required' => ['model', 'body', 'production_date', 'engine_code', 'power', 'gearbox', 'drive', 'confidence', 'sa'],
        'additionalProperties' => false,
    ];
}

/**
 * @param array $local wynik bk_vin_local_decode() dla pełnego VIN
 * @return array|null dane pojazdu w formacie dekodera (+ 'ai_confidence') albo null
 */
function bk_vin_ai_decode(string $vin, array $local): ?array
{
    if (!bk_vin_is_full($vin) || !bk_vin_ai_configured()) {
        return null;
    }
    $typeCode = (string) ($local['type_code'] ?? '');
    $dict = bk_type_code_lookup($typeCode);
    $facts = [
        'VIN' => $vin,
        'WMI (producent)' => substr($vin, 0, 3) . ' — ' . ($local['manufacturer'] ?? ''),
        'Kod typu (znaki 4–7, VDS)' => $typeCode,
        'Rok modelowy (10. znak)' => ($local['model_year_hint'] ?? '') ?: 'nieustalony',
        'Zakład i numer seryjny (znaki 11–17)' => substr($vin, 10),
        'Słownik kodów typu' => $dict ? json_encode($dict, JSON_UNESCAPED_UNICODE) : 'brak wpisu dla tego kodu typu',
    ];
    $system = <<<TXT
Jesteś ekspertem katalogu części i wyposażenia BMW (ETK / ISTA) w niezależnym serwisie BMW w Polsce.
Na podstawie kodu typu (VDS), roku modelowego i wpisu ze słownika podaj najbardziej prawdopodobną specyfikację samochodu.
Zasady:
- Jeśli słownik zawiera wpis, traktuj go jako pewny i nie zmieniaj tych pól.
- model: pełna nazwa handlowa (np. "320d xDrive Sedan"); body: kod serii nadwozia i opis (np. "G20 (Seria 3)");
  production_date: rok lub rok-miesiąc (np. "2019" albo "2019-07"); engine_code: kod silnika BMW (np. "B47D20B");
  power: "kW / KM"; gearbox: typ skrzyni (np. "Automatyczna ZF 8HP (Steptronic)"); drive: "RWD (tylny)" lub "xDrive (4x4)".
- sa: lista 40–60 kodów wyposażenia SA/FA typowych dla tego typu i rocznika na rynku europejskim
  (wyposażenie seryjne + najczęstsze opcje). Format kodu BMW: "S" + 3 znaki + "A", np. S205A, S2TBA, S302A, S430A, S534A,
  S609A, S688A. Nazwy po polsku, krótko. Przypisz każdemu kodowi jedną grupę z listy. Nie powtarzaj kodów.
  Nie wymyślaj kodów, których nie znasz — lepiej 40 pewnych niż 60 wątpliwych.
- confidence: Twoja pewność identyfikacji modelu i silnika.
- Odpowiadaj wyłącznie w formacie JSON zgodnym ze schematem.
TXT;
    $user = "Dane z numeru VIN:\n";
    foreach ($facts as $k => $v) {
        $user .= "- $k: $v\n";
    }

    $base = rtrim((string) bk_env('OPENAI_BASE_URL', 'https://api.openai.com/v1'), '/');
    $ch = curl_init($base . '/chat/completions');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . bk_env('OPENAI_API_KEY')],
        CURLOPT_POSTFIELDS => json_encode([
            'model' => (string) bk_env('VIN_AI_MODEL', BK_VIN_AI_MODEL),
            'max_tokens' => 2500,
            'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $user]],
            'response_format' => ['type' => 'json_schema', 'json_schema' => ['name' => 'bmw_vin_spec', 'strict' => true, 'schema' => bk_vin_ai_schema()]],
        ], JSON_UNESCAPED_UNICODE),
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => 60,
    ]);
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    $res = is_string($raw) ? json_decode($raw, true) : null;
    if ($status !== 200 || !is_array($res)) {
        error_log('BIMMERKINGZ vin-ai: OpenAI HTTP ' . $status);
        return null;
    }
    $data = json_decode((string) ($res['choices'][0]['message']['content'] ?? ''), true);
    if (!is_array($data) || empty($data['model'])) {
        return null;
    }
    // Tylko poprawne kody w formacie BMW SA.
    $sa = array_values(array_filter((array) ($data['sa'] ?? []), static fn($r) => is_array($r)
        && preg_match('/^S[0-9][0-9A-Z]{2}A$/', strtoupper(trim((string) ($r['code'] ?? ''))))));
    $vehicle = [
        'model' => (string) $data['model'],
        'body' => (string) ($data['body'] ?? ''),
        'production_date' => (string) ($data['production_date'] ?? ''),
        'engine_code' => strtoupper((string) ($data['engine_code'] ?? '')),
        'power' => (string) ($data['power'] ?? ''),
        'gearbox' => (string) ($data['gearbox'] ?? ''),
        'drive' => (string) ($data['drive'] ?? ''),
        'paint' => '',
        'upholstery' => '',
        'sa' => bk_sa_normalize($sa),
        'ai_confidence' => (string) ($data['confidence'] ?? ''),
    ];
    // Pola ze słownika są pewniejsze niż odpowiedź modelu.
    foreach ((array) $dict as $k => $v) {
        if (isset($vehicle[$k]) && $k !== 'sa' && is_string($v) && $v !== '') {
            $vehicle[$k] = $v;
        }
    }
    return $vehicle;
}
