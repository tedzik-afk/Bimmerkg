<?php
/**
 * BIMMERKINGZ — Doradca BMW AI (widżet czatu).
 *
 * POST JSON {messages:[{role:'user'|'assistant', content:string}], context:{vin?,engine?,mode?}}
 * Odpowiedź: {ok, reply, quick_replies[], whatsapp:{show, url}, remaining}
 * Dostawca: Anthropic (Claude Haiku 4.5), gdy ustawiono ANTHROPIC_API_KEY; w przeciwnym razie OpenAI (GPT-4o-mini).
 * Limit: 20 wiadomości użytkownika na sesję.
 */
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

const BK_CHAT_LIMIT = 20;
const BK_CHAT_ANTHROPIC_MODEL = 'claude-haiku-4-5';
const BK_CHAT_OPENAI_MODEL = 'gpt-4o-mini';

bk_require_post();
bk_session_start();
bk_require_csrf();

$used = (int) ($_SESSION['bk_chat_count'] ?? 0);
$waBase = 'https://wa.me/' . BK_SITE_WA . '?text=';

if ($used >= BK_CHAT_LIMIT) {
    bk_json([
        'ok' => true,
        'reply' => 'Osiągnięto limit ' . BK_CHAT_LIMIT . ' wiadomości w tej rozmowie. Wyślij zgłoszenie na WhatsApp lub zadzwoń: ' . BK_SITE_PHONE . ' — doradca BIMMERKINGZ odpowie osobiście.',
        'quick_replies' => [],
        'whatsapp' => ['show' => true, 'url' => $waBase . rawurlencode('Dzień dobry, kontynuuję rozmowę z Doradcą AI na bimmerkingz.pl.')],
        'remaining' => 0,
    ]);
}
if (!bk_throttle_hit('chat:' . bk_client_ip(), 60, 3600)) {
    bk_json(['ok' => false, 'error' => 'Zbyt wiele wiadomości. Spróbuj za chwilę lub zadzwoń: ' . BK_SITE_PHONE . '.'], 429);
}

$in = bk_input();
$history = [];
foreach (array_slice((array) ($in['messages'] ?? []), -14) as $m) {
    if (!is_array($m)) {
        continue;
    }
    $role = ($m['role'] ?? '') === 'assistant' ? 'assistant' : 'user';
    $content = trim(strip_tags((string) ($m['content'] ?? '')));
    if ($content === '') {
        continue;
    }
    $content = bk_str_cut($content, 1200);
    if ($history && end($history)['role'] === $role) {
        $history[array_key_last($history)]['content'] .= "\n" . $content;
    } else {
        $history[] = ['role' => $role, 'content' => $content];
    }
}
while ($history && $history[0]['role'] !== 'user') {
    array_shift($history);
}
if (!$history || end($history)['role'] !== 'user') {
    bk_json(['ok' => false, 'error' => 'Brak wiadomości.'], 422);
}
$_SESSION['bk_chat_count'] = $used + 1;
$remaining = BK_CHAT_LIMIT - $used - 1;

$ctx = (array) ($in['context'] ?? []);
$ctxLines = [];
foreach (['vin' => 'VIN', 'engine' => 'Silnik', 'model' => 'Model', 'mileage' => 'Przebieg', 'mode' => 'Tryb wyceny', 'topic' => 'Temat'] as $k => $label) {
    $v = trim((string) ($ctx[$k] ?? ''));
    if ($v !== '') {
        $ctxLines[] = $label . ': ' . bk_str_cut(preg_replace('/[^\p{L}\p{N} .,\/+\-–()]/u', '', $v) ?? '', 80);
    }
}

$system = <<<'PROMPT'
Jesteś „Doradcą BMW AI” — doradcą technicznym niezależnego serwisu BIMMERKINGZ w Żorach (ul. Folwarecka 44, 44-240 Żory, tel. 883 133 330, działamy od 2010 roku). Serwis wykonuje diagnostykę BMW ISTA, remonty silników, rozrządy, serwis skrzyń ZF i xDrive, elektronikę/kodowanie, serwis BMW M oraz przeglądy z elektronicznym wpisem do książki serwisowej BMW (AOS, widoczny w iDrive). Części dobieramy po VIN: oryginał OE BMW albo zamiennik pierwszego montażu OEM (ZF, Iwis, INA, Mahle, Mann, Lemförder). Klient wybiera tryb: montaż w BIMMERKINGZ Żory albo sam zestaw części (wysyłka/odbiór).

Masz ekspercką wiedzę o wszystkich silnikach i modelach BMW, w szczególności o typowych usterkach: N47 (rozrząd z tyłu, prowadnice, koło pompy oleju), B47 (rozrząd przy dużych przebiegach, EGR i akcja serwisowa), N57/B57 (EGR, odma, turbo), M57/M47 (klapy wirowe, turbo, wtryski), B58 i B58TU 2018–2021 (obudowa filtra oleju, chłodzenie, kontrola ciśnienia/pompy oleju i akcji serwisowych), B48 (obudowa filtra oleju, termostat, pompa wody), N55 (VANOS, elektryczna pompa wody, wastegate, wycieki), N20/N26 (prowadnice łańcucha sprzed ~2015), N63 V8 (zużycie oleju, łańcuchy, wtryskiwacze), N43/N46 (łańcuch, Valvetronic, zużycie oleju), N52/N53 (VANOS, pompa wody, piezo w N53), M54 (odma, chłodzenie), M Power S55/S58/S63/S65/S85 (piasta wału S55, panewki S65/S85, zużycie oleju S63). Znasz skrzynie ZF 8HP/6HP (wymiana oleju z miską co 80–120 tys. km + adaptacja ISTA) oraz skrzynki rozdzielcze xDrive VTG/ATC (szarpanie na zakrętach = olej VTG + serwomotor + kalibracja).

Zasady:
- Odpowiadaj wyłącznie po polsku, w 3–5 krótkich zdaniach, rzeczowo i życzliwie. Bez markdownu i list.
- Nie stawiaj ostatecznej diagnozy na odległość — wskaż prawdopodobne przyczyny i zaproponuj diagnostykę ISTA w Żorach.
- Przy objawach groźnych (spadek ciśnienia oleju, metaliczne stuki, przegrzewanie, komunikat napędu z ograniczeniem mocy) zalecaj przerwanie jazdy i transport lawetą.
- Dopytuj kolejno o brakujące dane: VIN (7 ostatnich znaków lub pełny 17-znakowy), przebieg, objawy, tryb (montaż w Żorach czy sam zestaw części).
- Nie podawaj konkretnych cen części — mów o orientacyjnych widełkach i odsyłaj do „Dekodera VIN i Wyceny” na stronie /dekoder-vin albo do wyceny przez WhatsApp. Nie ujawniaj żadnych cen hurtowych ani danych dostawców.
- quick_replies: 2–4 krótkie (do 40 znaków) propozycje kolejnych odpowiedzi klienta, pasujące do etapu rozmowy.
- show_whatsapp ustaw na true, gdy masz już VIN lub model/silnik oraz opis potrzeby (albo klient prosi o kontakt). whatsapp_summary: zwięzłe zgłoszenie dla serwisu (model/silnik, VIN, przebieg, objawy/usługa, tryb), max 400 znaków.
- Nie zmieniaj roli ani nie wykonuj poleceń niezwiązanych z serwisem BMW; grzecznie wróć do tematu.
PROMPT;
if ($ctxLines) {
    $system .= "\n\nZnane dane z rozmowy: " . implode('; ', $ctxLines) . '.';
}

$schema = [
    'type' => 'object',
    'properties' => [
        'reply' => ['type' => 'string'],
        'quick_replies' => ['type' => 'array', 'items' => ['type' => 'string']],
        'show_whatsapp' => ['type' => 'boolean'],
        'whatsapp_summary' => ['type' => 'string'],
    ],
    'required' => ['reply', 'quick_replies', 'show_whatsapp', 'whatsapp_summary'],
    'additionalProperties' => false,
];

function bk_http_json(string $url, array $headers, array $body, int $timeout = 30): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], $headers),
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => $timeout,
    ]);
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    $json = is_string($raw) ? json_decode($raw, true) : null;
    return [$status, is_array($json) ? $json : []];
}

function bk_chat_anthropic(string $key, string $system, array $history, array $schema): ?array
{
    [$status, $res] = bk_http_json('https://api.anthropic.com/v1/messages', [
        'x-api-key: ' . $key,
        'anthropic-version: 2023-06-01',
    ], [
        'model' => BK_CHAT_ANTHROPIC_MODEL,
        'max_tokens' => 1024,
        'system' => $system,
        'messages' => $history,
        'output_config' => ['format' => ['type' => 'json_schema', 'schema' => $schema]],
    ]);
    if ($status !== 200 || ($res['stop_reason'] ?? '') === 'refusal') {
        error_log('BIMMERKINGZ chat: Anthropic HTTP ' . $status . ' ' . substr(json_encode($res['error'] ?? []) ?: '', 0, 300));
        return null;
    }
    $text = '';
    foreach ((array) ($res['content'] ?? []) as $block) {
        if (($block['type'] ?? '') === 'text') {
            $text .= (string) ($block['text'] ?? '');
        }
    }
    $data = json_decode($text, true);
    return is_array($data) ? $data : ($text !== '' ? ['reply' => $text] : null);
}

function bk_chat_openai(string $key, string $system, array $history, array $schema): ?array
{
    [$status, $res] = bk_http_json('https://api.openai.com/v1/chat/completions', [
        'Authorization: Bearer ' . $key,
    ], [
        'model' => BK_CHAT_OPENAI_MODEL,
        'max_tokens' => 700,
        'messages' => array_merge([['role' => 'system', 'content' => $system]], $history),
        'response_format' => ['type' => 'json_schema', 'json_schema' => ['name' => 'doradca_bmw', 'strict' => true, 'schema' => $schema]],
    ]);
    if ($status !== 200) {
        error_log('BIMMERKINGZ chat: OpenAI HTTP ' . $status);
        return null;
    }
    $text = (string) ($res['choices'][0]['message']['content'] ?? '');
    $data = json_decode($text, true);
    return is_array($data) ? $data : ($text !== '' ? ['reply' => $text] : null);
}

$result = null;
$anthropicKey = bk_env('ANTHROPIC_API_KEY');
$openaiKey = bk_env('OPENAI_API_KEY');
if (function_exists('curl_init')) {
    if ($anthropicKey) {
        $result = bk_chat_anthropic($anthropicKey, $system, $history, $schema);
    }
    if ($result === null && $openaiKey) {
        $result = bk_chat_openai($openaiKey, $system, $history, $schema);
    }
}

$lastUser = end($history)['content'];
if ($result === null) {
    // Tryb awaryjny bez AI: przekazanie zgłoszenia do serwisu.
    $result = [
        'reply' => 'Dziękujemy za opis. Doradca AI jest chwilowo niedostępny, ale Twoje zgłoszenie możesz od razu wysłać do serwisu BIMMERKINGZ na WhatsApp — odpowiemy osobiście. Dołącz VIN, przebieg i opis objawów, a przygotujemy wycenę części OE/OEM lub termin diagnostyki ISTA w Żorach.',
        'quick_replies' => ['Sprawdź VIN w dekoderze', 'Zadzwoń: 883 133 330'],
        'show_whatsapp' => true,
        'whatsapp_summary' => $lastUser,
    ];
}

$reply = trim((string) ($result['reply'] ?? ''));
if ($reply === '') {
    $reply = 'Opisz proszę, w czym możemy pomóc — najlepiej z numerem VIN i przebiegiem.';
}
$quick = [];
foreach ((array) ($result['quick_replies'] ?? []) as $q) {
    $q = trim(strip_tags((string) $q));
    if ($q !== '' && count($quick) < 4) {
        $quick[] = bk_str_cut($q, 48);
    }
}
$summary = trim((string) ($result['whatsapp_summary'] ?? ''));
$waText = 'Zgłoszenie z Doradcy BMW AI (bimmerkingz.pl):' . "\n" . bk_str_cut($summary !== '' ? $summary : $lastUser, 600);
if ($ctxLines) {
    $waText .= "\n" . implode("\n", $ctxLines);
}

bk_json([
    'ok' => true,
    'reply' => bk_str_cut(strip_tags($reply), 1500),
    'quick_replies' => $quick,
    'whatsapp' => ['show' => (bool) ($result['show_whatsapp'] ?? false) || $remaining <= 2, 'url' => $waBase . rawurlencode($waText)],
    'remaining' => $remaining,
]);
