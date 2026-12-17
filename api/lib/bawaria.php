<?php
/**
 * BIMMERKINGZ — adapter katalogu sklepbawariamotors.pl (Level4 / FrogzeeCommerce, front Next.js App Router).
 *
 * Przepływ (odtworzony z ruchu przeglądarki — plik HAR ze sklepu):
 *   1. Wyszukanie VIN — akcja serwera Next.js: POST z nagłówkami Next-Action, Next-Router-State-Tree,
 *      Content-Type: text/plain;charset=UTF-8 i treścią z argumentami akcji (domyślnie ["<7 ostatnich znaków VIN>"]).
 *      Odpowiedź (React Server Components, text/x-component) zawiera pozycje {type, value, label}, np.
 *      label: "WBA6A81000D967945 BMW 6' F06 Gran Coupé Gran Coupé 640dX N57Z ECE 2014-06-25".
 *      Gdy wyszukiwarka jest niedostępna, korzystamy z listy ostatnio wybieranych pojazdów konta (lastFilters).
 *   2. Wybór pojazdu — akcja serwera (BAWARIA_SELECT_ACTION_ID), multipart/form-data:
 *      _1_catalogId=<katalog>, _1_vin=<JSON {type,value,label}>, 0=[{"success":true,"errors":[]},"$K1"]
 *      (+ ciasteczko .FrogzeeCommerce.Vin). Odpowiedź RSC zawiera obiekt vehicleInfo:
 *      vehicleShortInfo (Vin, Region, Seria, Typ, Model, Nadwozie, Przekładnia, Ukł. kierowniczy, Silnik, Data produkcji),
 *      vehicleData (Drzwi, Pojemność, Moc, Lakier, Tapicerka, Poziom integracji…), standardEquipment, optionalEquipment,
 *      fillQuantity (ilości płynów), technicalCampaigns — wszystko jako listy {key, value}.
 *   3. Zapas: żądanie RSC strony z ciasteczkiem .FrogzeeCommerce.Vin i odczyt tabel z drzewa elementów.
 *   4. Ceny OE: GET „Zakres przeglądów i napraw” (z ciasteczkiem pojazdu) → pakiety {id, name, seName};
 *      GET /<seName>?categoryId=… → product.associatedProducts (części dopasowane do auta, sku = nr BMW);
 *      akcja ceny (BAWARIA_PRICE_ACTION_ID) z treścią ["<productId>"] → unitPrice.final.gross (cena konta).
 *
 * Sesja: ciasteczka konta B2B (.FrogzeeCommerce.Authentication itd.) z panelu /admin.php (api/data/bawaria-session.json)
 * albo z BAWARIA_COOKIE w .env. Ciasteczka odświeżone przez sklep są zapisywane z powrotem. Po wygaśnięciu sesji
 * adapter loguje się sam (BAWARIA_EMAIL / BAWARIA_PASSWORD), a gdy to niemożliwe — zapisuje status do panelu.
 *
 * Wyszukiwanie: BAWARIA_VIN_SEARCH_URL (endpoint JSON autouzupełniania, GET, {VIN7}) albo akcja serwera Next.js —
 * jej identyfikator (BAWARIA_VIN_ACTION_ID) jest wykrywany automatycznie w plikach JS sklepu, gdy go nie ustawiono.
 * Pozostałe ustawienia mają wartości domyślne — patrz .env.example.
 * BAWARIA_DEBUG=1 zapisuje surowe odpowiedzi do api/cache/bawaria-debug (do kalibracji parsera).
 * Ceny zakupu B2B nigdy nie opuszczają serwera.
 */
declare(strict_types=1);

final class BkBawariaClient
{
    /** Drzewo routera strony głównej sklepu (z ruchu przeglądarki); można nadpisać BAWARIA_ROUTER_STATE_TREE. */
    private const DEFAULT_TREE = '%5B%22%22%2C%7B%22children%22%3A%5B%22(shop)%22%2C%7B%22children%22%3A%5B%22__PAGE__%22%2C%7B%7D%2Cnull%2Cnull%5D%7D%2Cnull%2Cnull%5D%7D%2Cnull%2Cnull%2Ctrue%5D';
    private const AUTH_COOKIE = '.FrogzeeCommerce.Authentication';
    private const VIN_COOKIE = '.FrogzeeCommerce.Vin';
    private const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

    private string $base;
    /** @var array<string,string> */
    private array $cookies = [];
    private bool $triedLogin = false;
    /** Ciasteczko .FrogzeeCommerce.Vin ostatnio wybranego pojazdu (do stron zależnych od auta, np. cen części). */
    private string $selectedVinCookie = '';
    public string $lastError = '';

    public function __construct()
    {
        $this->base = rtrim((string) bk_env('BAWARIA_BASE_URL', 'https://sklepbawariamotors.pl'), '/');
        $this->cookies = self::parseCookieString(self::storedCookie());
    }

    /* ======================= Konfiguracja i sesja ======================= */

    public static function sessionFile(): string
    {
        return BK_DATA_DIR . '/bawaria-session.json';
    }

    /** Ciasteczka sesji: z panelu (plik) mają pierwszeństwo przed BAWARIA_COOKIE z .env. */
    public static function storedCookie(): string
    {
        $s = bk_json_read(self::sessionFile());
        $cookie = trim((string) ($s['cookie'] ?? ''));
        return $cookie !== '' ? $cookie : trim((string) bk_env('BAWARIA_COOKIE', ''));
    }

    public static function hasLogin(): bool
    {
        return bk_env('BAWARIA_EMAIL') !== null && bk_env('BAWARIA_PASSWORD') !== null;
    }

    public static function configured(): bool
    {
        return function_exists('curl_init') && (self::storedCookie() !== '' || self::hasLogin());
    }

    /** Zapis ciasteczek wklejonych w panelu (akceptuje nagłówek "Cookie: …", wartość -b z cURL lub "a=b; c=d"). */
    public static function saveCookie(string $raw, string $source = 'panel'): bool
    {
        $map = self::parseCookieString($raw);
        if (!isset($map[self::AUTH_COOKIE])) {
            return false;
        }
        unset($map[self::VIN_COOKIE]); // wybrany pojazd ustawiamy przy każdym zapytaniu
        self::writeSession($map, $source);
        self::setStatus(true, 'Zapisano ciasteczka sesji (' . $source . ').');
        return true;
    }

    public static function clearCookie(): void
    {
        try {
            bk_json_store(self::sessionFile(), static function (array &$s): void {
                $s = [];
            });
        } catch (Throwable) {
        }
    }

    /** @param array<string,string> $map */
    private static function writeSession(array $map, string $source): void
    {
        $str = implode('; ', array_map(static fn($k, $v) => $k . '=' . $v, array_keys($map), $map));
        try {
            bk_json_store(self::sessionFile(), static function (array &$s) use ($str, $source): void {
                $s = ['cookie' => $str, 'source' => $source, 'updated' => date('Y-m-d H:i:s')];
            });
        } catch (Throwable) {
        }
    }

    public static function status(): array
    {
        $st = bk_json_read(BK_DATA_DIR . '/bawaria-status.json');
        $s = bk_json_read(self::sessionFile());
        return [
            'ok' => (bool) ($st['ok'] ?? false),
            'message' => (string) ($st['message'] ?? ''),
            'checked' => (string) ($st['checked'] ?? ''),
            'last_ok' => (string) ($st['last_ok'] ?? ''),
            'cookie_source' => trim((string) ($s['cookie'] ?? '')) !== '' ? (string) ($s['source'] ?? 'panel') : (bk_env('BAWARIA_COOKIE') ? '.env' : ''),
            'cookie_updated' => (string) ($s['updated'] ?? ''),
            'has_login' => self::hasLogin(),
            'action_id' => bk_env('BAWARIA_VIN_ACTION_ID') !== null || bk_env('BAWARIA_VIN_SEARCH_URL') !== null,
            'action_detected' => (string) (bk_json_read(BK_CACHE_DIR . '/bawaria-action.json')['name'] ?? ''),
        ];
    }

    private static function setStatus(bool $ok, string $message): void
    {
        try {
            bk_json_store(BK_DATA_DIR . '/bawaria-status.json', static function (array &$s) use ($ok, $message): void {
                $now = date('Y-m-d H:i:s');
                $s['ok'] = $ok;
                $s['message'] = $message;
                $s['checked'] = $now;
                if ($ok) {
                    $s['last_ok'] = $now;
                }
            });
        } catch (Throwable) {
        }
    }

    /** @return array<string,string> */
    public static function parseCookieString(string $raw): array
    {
        $raw = trim($raw);
        $raw = preg_replace('/^(?:-b\s+|--cookie\s+)?\$?[\'"]?|[\'"]$/', '', $raw) ?? $raw;
        $raw = preg_replace('/^cookie:\s*/i', '', $raw) ?? $raw;
        $map = [];
        foreach (explode(';', $raw) as $part) {
            $part = trim($part);
            if ($part === '' || !str_contains($part, '=')) {
                continue;
            }
            [$k, $v] = explode('=', $part, 2);
            $k = trim($k);
            if ($k !== '' && preg_match('/^[\x21-\x7E]+$/', $k) && !preg_match('/[;,\s]/', $k)) {
                $map[$k] = trim(str_replace("\\'", "'", $v));
            }
        }
        return $map;
    }

    /* ======================= HTTP ======================= */

    /**
     * @param array<string,string> $headers
     * @param string|array|null $body string = surowa treść, array = multipart/form-data
     * @param array<string,string> $extraCookies ciasteczka tylko dla tego żądania
     * @return array{status:int,body:string,url:string}
     */
    private function request(string $method, string $url, array $headers = [], string|array|null $body = null, array $extraCookies = []): array
    {
        $setCookies = [];
        $cookieMap = array_merge($this->cookies, $extraCookies);
        $hdr = ['Accept-Language: pl-PL,pl;q=0.9,en-US;q=0.8,en;q=0.7'];
        foreach ($headers as $k => $v) {
            $hdr[] = $k . ': ' . $v;
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_USERAGENT => self::UA,
            CURLOPT_HTTPHEADER => $hdr,
            CURLOPT_ENCODING => '',
            CURLOPT_COOKIE => implode('; ', array_map(static fn($k, $v) => $k . '=' . $v, array_keys($cookieMap), $cookieMap)),
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$setCookies): int {
                if (stripos($line, 'set-cookie:') === 0) {
                    $setCookies[] = trim(substr($line, 11));
                }
                return strlen($line);
            },
        ]);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body ?? '');
        }
        $resp = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $final = (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        if ($resp === false) {
            $this->lastError = 'Brak połączenia z katalogiem: ' . curl_error($ch);
        }
        curl_close($ch);
        $this->absorbCookies($setCookies);
        $body = is_string($resp) ? $resp : '';
        $this->debug($method . ' ' . $url, $status, $body);
        return ['status' => $status, 'body' => $body, 'url' => $final];
    }

    /** Ciasteczka odświeżone przez sklep (np. przedłużona sesja) zapisujemy, by sesja nie wygasała. */
    private function absorbCookies(array $setCookies): void
    {
        $changed = false;
        foreach ($setCookies as $line) {
            $first = explode(';', $line, 2)[0];
            if (!str_contains($first, '=')) {
                continue;
            }
            [$k, $v] = array_map('trim', explode('=', $first, 2));
            if ($k === '' || $k === self::VIN_COOKIE) {
                continue;
            }
            $expired = $v === '' || preg_match('/expires=[^;]*1970|max-age=0\b/i', $line);
            if ($expired) {
                if (isset($this->cookies[$k])) {
                    unset($this->cookies[$k]);
                    $changed = true;
                }
            } elseif (($this->cookies[$k] ?? null) !== $v) {
                $this->cookies[$k] = $v;
                $changed = true;
            }
        }
        if ($changed && isset($this->cookies[self::AUTH_COOKIE])) {
            self::writeSession($this->cookies, 'odświeżone automatycznie');
        }
    }

    private function debug(string $what, int $status, string $body): void
    {
        if (!bk_env_bool('BAWARIA_DEBUG')) {
            return;
        }
        $dir = BK_CACHE_DIR . '/bawaria-debug';
        bk_ensure_dir($dir);
        @file_put_contents($dir . '/' . date('Ymd-His') . '-' . substr(sha1($what . microtime()), 0, 6) . '.txt', "$what\nHTTP $status\n\n" . $body);
    }

    private function rscHeaders(string $nextUrl = '/'): array
    {
        return [
            'Accept' => 'text/x-component',
            'RSC' => '1',
            'Next-Router-State-Tree' => (string) bk_env('BAWARIA_ROUTER_STATE_TREE', self::DEFAULT_TREE),
            'Next-Url' => $nextUrl,
            'Referer' => $this->base . '/',
            'Origin' => $this->base,
            'Sec-Fetch-Site' => 'same-origin',
            'Sec-Fetch-Mode' => 'cors',
            'Sec-Fetch-Dest' => 'empty',
        ];
    }

    /** Czy odpowiedź oznacza brak/wygaśnięcie sesji. */
    private static function sessionExpired(array $res): bool
    {
        if (in_array($res['status'], [401, 403], true) || preg_match('#/(logowanie|login|sign-?in)#i', $res['url'])) {
            return true;
        }
        $b = $res['body'];
        return (bool) preg_match('/NEXT_REDIRECT;[^;"]*;[^;"]*(logowanie|login)/i', $b)
            || (str_contains($b, '<html') && preg_match('/type=["\']password["\']/i', $b) && !preg_match('/wyloguj|logout/i', $b));
    }

    /* ======================= Logowanie ======================= */

    /** Logowanie formularzem (Next.js renderuje go po stronie serwera; działa też bez JavaScript). */
    public function login(): bool
    {
        $this->triedLogin = true;
        if (!self::hasLogin()) {
            $this->lastError = 'Sesja katalogu wygasła. Wklej nowe ciasteczka w panelu /admin.php albo ustaw BAWARIA_EMAIL i BAWARIA_PASSWORD.';
            return false;
        }
        $this->cookies = array_diff_key($this->cookies, [self::AUTH_COOKIE => 1]);
        $loginUrl = $this->base . (string) bk_env('BAWARIA_LOGIN_PATH', '/logowanie');
        $page = $this->request('GET', $loginUrl, ['Accept' => 'text/html']);
        $xp = self::dom($page['body']);
        $form = $xp?->query('//form[.//input[@type="password"]]')->item(0);
        if (!$form instanceof DOMElement) {
            $this->lastError = 'Nie znaleziono formularza logowania (' . $loginUrl . '). Ustaw BAWARIA_LOGIN_PATH albo wklej ciasteczka w panelu.';
            return false;
        }
        $fields = [];
        foreach ($xp->query('.//input', $form) as $input) {
            if (!$input instanceof DOMElement || $input->getAttribute('name') === '') {
                continue;
            }
            $name = $input->getAttribute('name');
            $type = strtolower($input->getAttribute('type'));
            if ($type === 'password') {
                $fields[$name] = (string) bk_env('BAWARIA_PASSWORD');
            } elseif ($type === 'email' || preg_match('/mail|login|user/i', $name)) {
                $fields[$name] = (string) bk_env('BAWARIA_EMAIL');
            } elseif ($type === 'checkbox') {
                if (preg_match('/remember|zapamietaj|persist/i', $name)) {
                    $fields[$name] = $input->getAttribute('value') ?: 'true';
                }
            } elseif (!in_array($type, ['submit', 'button', 'file'], true)) {
                $fields[$name] = $input->getAttribute('value'); // m.in. ukryte pola $ACTION_ID_… akcji Next.js
            }
        }
        $action = $form->getAttribute('action') ?: $page['url'];
        $actionUrl = str_starts_with($action, 'http') ? $action : $this->base . '/' . ltrim($action, '/');
        $this->request('POST', $actionUrl, ['Accept' => 'text/html', 'Origin' => $this->base, 'Referer' => $loginUrl], $fields);
        if (!isset($this->cookies[self::AUTH_COOKIE])) {
            $this->lastError = 'Automatyczne logowanie do katalogu nie powiodło się. Wklej aktualne ciasteczka w panelu /admin.php.';
            return false;
        }
        self::writeSession($this->cookies, 'logowanie automatyczne');
        return true;
    }

    /** Żądanie z automatycznym ponownym logowaniem po wygaśnięciu sesji (jedna próba). */
    private function authed(string $method, string $url, array $headers, string|array|null $body = null, array $extraCookies = []): ?array
    {
        if (!isset($this->cookies[self::AUTH_COOKIE]) && !$this->login()) {
            return null;
        }
        $res = $this->request($method, $url, $headers, $body, $extraCookies);
        if (self::sessionExpired($res)) {
            if ($this->triedLogin || !$this->login()) {
                if ($this->lastError === '') {
                    $this->lastError = 'Sesja katalogu wygasła.';
                }
                return null;
            }
            $res = $this->request($method, $url, $headers, $body, $extraCookies);
            if (self::sessionExpired($res)) {
                $this->lastError = 'Sesja katalogu wygasła mimo ponownego logowania.';
                return null;
            }
        }
        if ($res['status'] >= 400 || $res['body'] === '') {
            $this->lastError = $this->lastError ?: 'Katalog odpowiedział błędem HTTP ' . $res['status'] . '.';
            return null;
        }
        return $res;
    }

    /* ======================= VIN ======================= */

    /**
     * Wyszukuje pojazd po 7 ostatnich znakach VIN (lub pełnym VIN) i pobiera jego pełne dane.
     * Zwraca dane pojazdu albo ['choices' => [...]] gdy 7 znaków pasuje do kilku aut, albo null.
     */
    public function decodeVin(string $vin): ?array
    {
        $this->lastError = '';
        if (!preg_match('/^(?:[A-HJ-NPR-Z0-9]{7}|[A-HJ-NPR-Z0-9]{17})$/', $vin)) {
            return null;
        }
        $vin7 = substr($vin, -7);
        $candidates = $this->searchVin($vin7);
        if ($candidates === null) {
            self::setStatus(false, $this->lastError ?: 'Wyszukiwanie VIN nie powiodło się.');
            return null;
        }
        if (strlen($vin) === 17) {
            $exact = array_values(array_filter($candidates, static fn($c) => ($c['parsed']['vin'] ?? '') === $vin));
            $candidates = $exact ?: $candidates;
        }
        if (!$candidates) {
            $this->lastError = 'Katalog nie znalazł pojazdu o numerze kończącym się na ' . $vin7 . '.';
            self::setStatus(true, 'Połączenie działa (ostatnie wyszukiwanie bez wyniku).');
            return null;
        }
        if (count($candidates) > 1) {
            self::setStatus(true, 'Połączenie działa.');
            return ['choices' => array_map(static fn($c) => ['vin' => (string) ($c['parsed']['vin'] ?? ''), 'label' => (string) $c['label']], $candidates)];
        }
        $vehicle = $this->vehicleDetails($candidates[0]);
        self::setStatus($vehicle !== null, $vehicle !== null ? 'Połączenie działa.' : ($this->lastError ?: 'Nie udało się odczytać danych pojazdu.'));
        return $vehicle;
    }

    /**
     * Autouzupełnianie VIN sklepu → lista pozycji {type, value, label}.
     * Kolejność: 1) BAWARIA_VIN_SEARCH_URL (endpoint JSON, GET), 2) akcja serwera Next.js (BAWARIA_VIN_ACTION_ID
     * albo identyfikator wykryty automatycznie w plikach JS sklepu).
     * @return array<int,array{type:string,value:string,label:string,parsed:array}>|null
     */
    private function searchVin(string $vin7): ?array
    {
        $found = $this->searchVinRemote($vin7);
        if (!$found) {
            // Zapas: pojazdy ostatnio wybierane na koncie sklepu (lastFilters na stronie głównej).
            $err = $this->lastError;
            $res = $this->authed('GET', $this->base . '/?_rsc=' . substr(sha1((string) microtime(true)), 0, 12), $this->rscHeaders('/'));
            $recent = $res === null ? [] : self::candidates($res['body'], $vin7);
            if ($recent) {
                $this->lastError = '';
                return $recent;
            }
            // Ostatnia próba: akcja wyboru pojazdu z wpisanym numerem (jak ręczne wpisanie w pole VIN).
            // Wynik przyjmujemy tylko, gdy sklep zwróci pojazd o VIN kończącym się na $vin7.
            $probe = $this->selectProbe($vin7);
            if ($probe) {
                $this->lastError = '';
                return $probe;
            }
            $this->lastError = $found === null
                ? 'Wyszukiwarka VIN sklepu jest niedostępna (' . rtrim($err, '.') . '), a pojazdu nie ma na liście ostatnio wybieranych na koncie sklepu.'
                : $err;
        }
        return $found;
    }

    /** Akcja wyboru pojazdu z samym numerem VIN; kandydaci z odpowiedzi (lastFilters / vehicleInfo). */
    private function selectProbe(string $vin7): array
    {
        $selectId = (string) bk_env('BAWARIA_SELECT_ACTION_ID', '602800b302447518dcf7fd8e16dd508043f40534a3');
        if ($selectId === '' || bk_env_bool('BAWARIA_NO_PROBE')) {
            return [];
        }
        $headers = $this->rscHeaders('/') + ['Next-Action' => $selectId];
        unset($headers['RSC'], $headers['Next-Url']);
        $res = $this->authed('POST', $this->base . '/', $headers, [
            '_1_catalogId' => (string) bk_env('BAWARIA_CATALOG_ID', '68481e5f7e32dc54f5266541'),
            '_1_vin' => json_encode(['type' => '0', 'value' => $vin7, 'label' => $vin7]),
            '0' => '[{"success":true,"errors":[]},"$K1"]',
        ]);
        if ($res === null) {
            return [];
        }
        $found = self::candidates($res['body'], $vin7);
        if (!$found) {
            $info = bk_bawaria_vehicle_info($res['body']);
            if ($info !== null && str_ends_with($info['fields']['vin'], $vin7)) {
                $this->lastError = 'Sklep rozpoznał pojazd ' . $info['fields']['vin'] . ', ale nie podał jego identyfikatora — wybierz go raz w sklepie.';
            }
        }
        return $found;
    }

    /** Wyszukiwarka VIN sklepu (endpoint JSON albo akcja serwera). */
    private function searchVinRemote(string $vin7): ?array
    {
        $url = (string) bk_env('BAWARIA_VIN_SEARCH_URL', '');
        if ($url !== '') {
            $url = str_replace('{VIN7}', rawurlencode($vin7), $url);
            $res = $this->authed('GET', str_starts_with($url, 'http') ? $url : $this->base . '/' . ltrim($url, '/'),
                ['Accept' => 'application/json, text/x-component;q=0.9, */*;q=0.5', 'Referer' => $this->base . '/']);
            return $res === null ? null : self::candidates($res['body'], $vin7);
        }
        $actionId = (string) bk_env('BAWARIA_VIN_ACTION_ID', '');
        if ($actionId === '') {
            $actionId = $this->discoverActionId() ?? '';
        }
        if ($actionId === '') {
            $this->lastError = $this->lastError ?: 'Nie znaleziono akcji wyszukiwania VIN sklepu. Ustaw BAWARIA_VIN_ACTION_ID (nagłówek Next-Action) albo BAWARIA_VIN_SEARCH_URL.';
            return null;
        }
        $tpl = (string) bk_env('BAWARIA_VIN_ACTION_BODY', '["{VIN7}"]');
        $body = str_replace('{VIN7}', $vin7, $tpl);
        $path = (string) bk_env('BAWARIA_VIN_ACTION_PATH', '/');
        $headers = $this->rscHeaders($path) + ['Next-Action' => $actionId, 'Content-Type' => 'text/plain;charset=UTF-8'];
        unset($headers['RSC']);
        $res = $this->authed('POST', $this->base . $path, $headers, $body);
        if ($res === null) {
            if (str_contains($this->lastError, 'HTTP 404') && bk_env('BAWARIA_VIN_ACTION_ID') === null) {
                @unlink(BK_CACHE_DIR . '/bawaria-action.json'); // nowa wersja sklepu = nowy identyfikator akcji
            }
            return null;
        }
        if ($res['status'] === 404 || str_contains($res['body'], 'Server action not found')) {
            @unlink(BK_CACHE_DIR . '/bawaria-action.json'); // po wdrożeniu nowej wersji sklepu identyfikator się zmienia
            $this->lastError = 'Sklep nie rozpoznał akcji wyszukiwania VIN (nowa wersja sklepu?). Identyfikator zostanie wykryty ponownie.';
            return null;
        }
        return self::candidates($res['body'], $vin7);
    }

    /** Wyszukuje w odpowiedzi (JSON lub RSC) obiekty {type, value, label}, których etykieta zaczyna się od VIN. */
    private static function candidates(string $body, string $vin7): array
    {
        $json = json_decode($body, true);
        $tree = json_last_error() === JSON_ERROR_NONE && is_array($json) ? $json : BkRsc::parse($body);
        $found = [];
        BkRsc::walk($tree, static function ($node) use (&$found, $vin7): void {
            if (is_array($node) && isset($node['label'], $node['value']) && is_string($node['label']) && is_scalar($node['value'])) {
                $p = bk_bawaria_parse_label($node['label']);
                if ($p !== null && str_ends_with($p['vin'], $vin7)) {
                    $found[(string) $node['value']] = ['type' => (string) ($node['type'] ?? '0'), 'value' => (string) $node['value'], 'label' => $node['label'], 'parsed' => $p];
                }
            }
        });
        return array_values($found);
    }

    /**
     * Wykrywa identyfikator akcji serwera wyszukiwania VIN w plikach JS sklepu (Next.js zapisuje go jako
     * createServerReference("<id>", …, "<nazwaFunkcji>")). Wynik w cache na 24 h.
     */
    private function discoverActionId(): ?string
    {
        $cacheFile = BK_CACHE_DIR . '/bawaria-action.json';
        $c = bk_json_read($cacheFile);
        if (!empty($c['id']) && (int) ($c['t'] ?? 0) > time() - 86400) {
            return (string) $c['id'];
        }
        $home = $this->request('GET', $this->base . '/', ['Accept' => 'text/html']);
        preg_match_all('#/_next/static/[^"\'\s<>]+?\.js#', $home['body'], $m);
        $chunks = array_slice(array_values(array_unique($m[0])), 0, 60);
        $best = null;
        foreach ($chunks as $src) {
            $js = $this->request('GET', $this->base . $src, ['Accept' => '*/*'])['body'];
            if (!str_contains($js, 'createServerReference') && !preg_match('/"[0-9a-f]{40,42}"/', $js)) {
                continue;
            }
            // createServerReference)("7f…",o.callServer,void 0,o.findSourceMapURL,"searchVin")
            if (preg_match_all('/\(\s*"([0-9a-f]{40,42})"\s*,[^()]{0,160}?"([A-Za-z_$][\w$]*)"\s*\)/', $js, $mm, PREG_SET_ORDER)) {
                foreach ($mm as [$all, $id, $name]) {
                    if (preg_match('/vin|vehicle|pojazd|autocomplete/i', $name)) {
                        $score = (preg_match('/vin/i', $name) ? 2 : 0) + (preg_match('/search|find|auto|suggest|szuk|query/i', $name) ? 1 : 0);
                        if ($best === null || $score > $best[0]) {
                            $best = [$score, $id, $name];
                        }
                    }
                }
            }
        }
        if ($best === null) {
            $this->lastError = 'Nie udało się automatycznie wykryć akcji wyszukiwania VIN. Ustaw BAWARIA_VIN_ACTION_ID lub BAWARIA_VIN_SEARCH_URL w .env.';
            return null;
        }
        try {
            bk_json_store($cacheFile, static function (array &$d) use ($best): void {
                $d = ['id' => $best[1], 'name' => $best[2], 't' => time()];
            });
        } catch (Throwable) {
        }
        return $best[1];
    }

    /** Pobiera stronę z wybranym pojazdem (ciasteczko .FrogzeeCommerce.Vin) i odczytuje komplet danych. */
    private function vehicleDetails(array $candidate): ?array
    {
        $vinJson = json_encode(['type' => $candidate['type'], 'value' => $candidate['value'], 'label' => $candidate['label']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
        $vinCookie = rawurlencode($vinJson);
        $this->selectedVinCookie = $vinCookie;
        $vehicle = bk_bawaria_vehicle_base($candidate['parsed']);

        // 1) Akcja wyboru pojazdu (dokładnie jak w przeglądarce) → obiekt vehicleInfo.
        $selectId = (string) bk_env('BAWARIA_SELECT_ACTION_ID', '602800b302447518dcf7fd8e16dd508043f40534a3');
        if ($selectId !== '') {
            $headers = $this->rscHeaders('/') + ['Next-Action' => $selectId];
            unset($headers['RSC'], $headers['Next-Url']);
            $form = [
                '_1_catalogId' => (string) bk_env('BAWARIA_CATALOG_ID', '68481e5f7e32dc54f5266541'),
                '_1_vin' => $vinJson,
                '0' => '[{"success":true,"errors":[]},"$K1"]',
            ];
            $res = $this->authed('POST', $this->base . '/', $headers, $form, [self::VIN_COOKIE => $vinCookie]);
            $info = $res === null ? null : bk_bawaria_vehicle_info($res['body']);
            if ($info !== null) {
                if ($info['fields']['vin'] !== '' && $info['fields']['vin'] !== $candidate['parsed']['vin']) {
                    $this->lastError = 'Sklep zwrócił dane innego pojazdu (' . $info['fields']['vin'] . ') — odrzucono.';
                    return null;
                }
                foreach ($info['fields'] as $k => $v) {
                    if ($v !== '') {
                        $vehicle[$k] = $v;
                    }
                }
                foreach (['standard', 'sa', 'fluids', 'extra', 'campaigns'] as $k) {
                    $vehicle[$k] = $info[$k];
                }
                if ($vehicle['standard'] || $vehicle['sa']) {
                    return $vehicle;
                }
            }
            $this->lastError = '';
        }

        // 2) Zapas: strona z ciasteczkiem wybranego pojazdu.
        $path = str_replace(['{ID}', '{VIN7}', '{VIN17}'], [rawurlencode($candidate['value']), rawurlencode(substr($candidate['parsed']['vin'], -7)), rawurlencode($candidate['parsed']['vin'])],
            (string) bk_env('BAWARIA_VEHICLE_PATH', '/'));
        $sep = str_contains($path, '?') ? '&' : '?';
        $res = $this->authed('GET', $this->base . $path . $sep . '_rsc=' . substr(sha1((string) microtime(true)), 0, 12), $this->rscHeaders($path), null, [self::VIN_COOKIE => $vinCookie]);
        $info = $res === null ? null : bk_bawaria_vehicle_info($res['body']);
        if ($info !== null && ($info['standard'] || $info['sa']) && in_array($info['fields']['vin'], ['', $candidate['parsed']['vin']], true)) {
            foreach ($info['fields'] as $k => $v) {
                if ($v !== '') {
                    $vehicle[$k] = $v;
                }
            }
            foreach (['standard', 'sa', 'fluids', 'extra', 'campaigns'] as $k) {
                $vehicle[$k] = $info[$k];
            }
            return $vehicle;
        }
        if ($res !== null) {
            $details = str_starts_with(ltrim($res['body']), '<') ? bk_bawaria_extract_html($res['body']) : bk_bawaria_extract_rsc($res['body']);
            // Zabezpieczenie: strona musi dotyczyć wybranego auta (np. gdy sklep zignorował ciasteczko .FrogzeeCommerce.Vin).
            $pageVin = strtoupper((string) preg_replace('/\s+/', '', (string) ($details['fields']['vin'] ?? '')));
            if ($pageVin !== '' && $pageVin !== $candidate['parsed']['vin']) {
                $this->lastError = 'Sklep zwrócił dane innego pojazdu (' . $pageVin . ') — odrzucono.';
                return null;
            }
            foreach ($details['fields'] as $k => $v) {
                $v = trim((string) $v);
                // Wartość ze strony pojazdu jest nadrzędna; pełniejszą z etykiety (np. "F06 Gran Coupé") zostawiamy.
                $base = (string) ($vehicle[$k] ?? '');
                if ($v !== '' && !($base !== '' && mb_stripos($base, $v) !== false)) {
                    $vehicle[$k] = $v;
                }
            }
            $vehicle['standard'] = $details['standard'];
            $vehicle['sa'] = $details['options'];
            $vehicle['fluids'] = $details['fluids'];
        }
        if (!$vehicle['standard'] && !$vehicle['sa']) {
            $this->lastError = $this->lastError ?: 'Katalog rozpoznał pojazd, ale nie udało się odczytać listy wyposażenia (sprawdź BAWARIA_VEHICLE_PATH, BAWARIA_DEBUG=1).';
        }
        return $vehicle;
    }

    /**
     * Cena zakupu (brutto) najtańszej pasującej oryginalnej części. Wartość pozostaje po stronie serwera.
     * BAWARIA_SEARCH_PATH: {VIN} = 7 ostatnich znaków, {VIN17} = pełny VIN, {Q} = zapytanie.
     */
    public function partPrice(string $vin, string $query): ?float
    {
        $tpl = (string) bk_env('BAWARIA_SEARCH_PATH', '');
        if ($tpl === '') {
            return null;
        }
        $path = str_replace(['{VIN17}', '{VIN}', '{Q}'], [rawurlencode(strlen($vin) === 17 ? $vin : ''), rawurlencode(substr($vin, -7)), rawurlencode($query)], $tpl);
        $res = $this->authed('GET', $this->base . $path, ['Accept' => 'text/html,application/json;q=0.9']);
        if ($res === null) {
            return null;
        }
        $prices = [];
        $json = json_decode($res['body'], true);
        if (is_array($json)) {
            array_walk_recursive($json, static function ($v, $k) use (&$prices): void {
                if (is_string($k) && preg_match('/price|cena|brutto/i', $k) && is_numeric($v) && (float) $v > 0) {
                    $prices[] = (float) $v;
                }
            });
        } elseif (preg_match_all('/(\d{1,3}(?:[ \x{00A0}.]\d{3})*,\d{2})\s*(?:zł|PLN)/u', $res['body'], $m)) {
            foreach ($m[1] as $p) {
                $prices[] = (float) str_replace([' ', "\u{00A0}", '.', ','], ['', '', '', '.'], $p);
            }
        }
        $prices = array_filter($prices, static fn($p) => $p > 1 && $p < 100000);
        return $prices ? (float) min($prices) : null;
    }

    /* ======================= Ceny części OE ======================= */

    /**
     * Ceny zakupu (brutto, po rabacie konta) dla pakietów wyceny, dla pojazdu wybranego w decodeVin().
     * Źródło: „Zakres przeglądów i napraw” sklepu dla wybranego auta → pakiet → dopasowane części → akcja ceny.
     * Zwraca [jobKey => float|null]. Wartości nie opuszczają serwera (w wycenie tylko widełki po narzucie).
     */
    public function jobPrices(array $vehicle, array $jobKeys, array $jobs): array
    {
        $out = [];
        foreach ($jobKeys as $key) {
            $out[$key] = null;
        }
        if ($this->selectedVinCookie === '') {
            return $out;
        }
        try {
            if (in_array('oil', $jobKeys, true)) {
                $out['oil'] = $this->oilServicePrice($vehicle);
            }
        } catch (Throwable) {
        }
        // Pozostałe pakiety: tylko przy skonfigurowanej wyszukiwarce części (BAWARIA_SEARCH_PATH).
        if (bk_env('BAWARIA_SEARCH_PATH') !== null) {
            foreach ($jobKeys as $key) {
                if ($out[$key] !== null || !isset($jobs[$key])) {
                    continue;
                }
                $sum = 0.0;
                foreach ($jobs[$key]['parts'] as [$label, $query, $qty]) {
                    $price = $this->partPrice((string) ($vehicle['vin'] ?? ''), $query);
                    if ($price === null) {
                        $sum = null;
                        break;
                    }
                    $sum += $price * $qty;
                }
                $out[$key] = $sum;
            }
        }
        return $out;
    }

    /** Serwis olejowy: najtańszy zalecany olej × ilość z katalogu (pełne butelki 1 l) + części z pakietu „Wymiana oleju”. */
    private function oilServicePrice(array $vehicle): ?float
    {
        $groups = $this->serviceGroups();
        $oilGroup = $changeGroup = null;
        foreach ($groups as $g) {
            if ($oilGroup === null && preg_match('/^olej silnikowy/iu', $g['name'])) {
                $oilGroup = $g;
            } elseif ($changeGroup === null && preg_match('/wymiana oleju/iu', $g['name']) && !preg_match('/zestaw|inspekcj/iu', $g['name'])) {
                $changeGroup = $g;
            }
        }
        if ($oilGroup === null || $changeGroup === null) {
            return null;
        }
        $liters = null;
        foreach ((array) ($vehicle['fluids'] ?? []) as $f) {
            if (preg_match('/^silnik/iu', (string) ($f['name'] ?? '')) && preg_match('/(\d+(?:[.,]\d+)?)/', (string) ($f['value'] ?? ''), $m)) {
                $liters = (float) str_replace(',', '.', $m[1]);
            }
        }
        if (!$liters) {
            return null;
        }
        $oilPerLiter = null;
        foreach ($this->groupParts($oilGroup['seName']) as $part) {
            if (!preg_match('/1000\s*ML|1\s*L\b/i', $part['name'])) {
                continue; // tylko butelki 1 l, by cena za litr była jednoznaczna
            }
            $price = $this->productPrice($part['id']);
            if ($price !== null && ($oilPerLiter === null || $price < $oilPerLiter)) {
                $oilPerLiter = $price;
            }
        }
        if ($oilPerLiter === null) {
            return null;
        }
        $sum = $oilPerLiter * ceil($liters);
        $parts = array_filter($this->groupParts($changeGroup['seName']), static fn($p) => !preg_match('/\b(oil|olej)\b/iu', $p['name']));
        if (!$parts) {
            return null;
        }
        foreach ($parts as $part) {
            $price = $this->productPrice($part['id']);
            if ($price === null) {
                return null;
            }
            $sum += $price * $part['qty'];
        }
        return $sum;
    }

    /** Pakiety z „Zakres przeglądów i napraw” dla wybranego pojazdu: [{id, name, seName, sku}]. */
    private function serviceGroups(): array
    {
        $path = (string) bk_env('BAWARIA_SERVICE_PATH', '/zakres-przeglądów-i-napraw');
        $url = $this->base . implode('/', array_map('rawurlencode', explode('/', $path)));
        $res = $this->authed('GET', $url . '?_rsc=' . substr(sha1((string) microtime(true)), 0, 12), $this->rscHeaders($path), null, [self::VIN_COOKIE => $this->selectedVinCookie]);
        $groups = [];
        if ($res === null) {
            return $groups;
        }
        BkRsc::walk(BkRsc::parse($res['body']), static function ($node) use (&$groups): void {
            if (is_array($node) && isset($node['products']) && is_array($node['products'])) {
                foreach ($node['products'] as $p) {
                    if (is_array($p) && isset($p['id'], $p['seName'], $p['name'])) {
                        $groups[(string) $p['id']] = ['id' => (string) $p['id'], 'name' => bk_bawaria_text($p['name']), 'seName' => bk_bawaria_text($p['seName']), 'sku' => (string) ($p['sku'] ?? '')];
                    }
                }
            }
        });
        return array_values($groups);
    }

    /** Części dopasowane do pojazdu w pakiecie: [{id, name, sku, qty}]. */
    private function groupParts(string $seName): array
    {
        $cat = (string) bk_env('BAWARIA_SERVICE_CATEGORY_ID', '68491cc31c2731f9c6fd0aec');
        $path = '/' . $seName;
        $res = $this->authed('GET', $this->base . '/' . rawurlencode($seName) . '?categoryId=' . rawurlencode($cat) . '&_rsc=' . substr(sha1((string) microtime(true)), 0, 12),
            $this->rscHeaders($path), null, [self::VIN_COOKIE => $this->selectedVinCookie]);
        $parts = [];
        if ($res === null) {
            return $parts;
        }
        BkRsc::walk(BkRsc::parse($res['body']), static function ($node) use (&$parts): void {
            if (is_array($node) && isset($node['product']['associatedProducts']) && is_array($node['product']['associatedProducts'])) {
                foreach ($node['product']['associatedProducts'] as $p) {
                    if (!is_array($p) || !isset($p['id']) || !empty($p['notApplicable'])) {
                        continue;
                    }
                    $qty = 1.0;
                    foreach ((array) ($p['customProperties'] ?? []) as $cp) {
                        if (is_array($cp) && preg_match('/^ilo/iu', bk_bawaria_text($cp['key'] ?? '')) && preg_match('/^\d+(?:[.,]\d+)?$/', (string) ($cp['value'] ?? ''))) {
                            $qty = (float) str_replace(',', '.', (string) $cp['value']);
                        }
                    }
                    $parts[(string) $p['id']] = ['id' => (string) $p['id'], 'name' => bk_bawaria_text($p['name'] ?? ''), 'sku' => (string) ($p['sku'] ?? ''), 'qty' => $qty];
                }
            }
        });
        return array_values($parts);
    }

    /** Cena produktu (akcja ceny sklepu): unitPrice.final.gross — cena brutto po rabacie konta. */
    public function productPrice(string $productId): ?float
    {
        $actionId = (string) bk_env('BAWARIA_PRICE_ACTION_ID', '7f57f0acc681d5c9230f4d17f56d66c901435d3497');
        $headers = $this->rscHeaders('/') + ['Next-Action' => $actionId, 'Content-Type' => 'text/plain;charset=UTF-8'];
        unset($headers['RSC'], $headers['Next-Url']);
        $res = $this->authed('POST', $this->base . '/', $headers, json_encode([$productId]) ?: '[]');
        if ($res === null) {
            return null;
        }
        $price = null;
        BkRsc::walk(BkRsc::parse($res['body']), static function ($node) use (&$price, $productId): void {
            if ($price === null && is_array($node) && ($node['productId'] ?? null) === $productId && is_array($node['unitPrice'] ?? null)) {
                $u = $node['unitPrice'];
                $price = bk_bawaria_money($u['final']['gross'] ?? null) ?? bk_bawaria_money($u['regular']['gross'] ?? null);
            }
        });
        return $price;
    }

    public static function dom(string $html): ?DOMXPath
    {
        if ($html === '' || !class_exists(DOMDocument::class)) {
            return null;
        }
        $doc = new DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        return new DOMXPath($doc);
    }
}

/* ======================= Parser React Server Components ======================= */

final class BkRsc
{
    /**
     * Dzieli odpowiedź RSC ("id:wartość" w wierszach, bloki tekstowe "id:T<hex>,<tekst>") na wartości.
     * @return array<string,mixed>
     */
    public static function parse(string $body): array
    {
        $rows = [];
        $len = strlen($body);
        $i = 0;
        while ($i < $len) {
            $colon = strpos($body, ':', $i);
            if ($colon === false) {
                break;
            }
            $id = substr($body, $i, $colon - $i);
            $j = $colon + 1;
            if (!preg_match('/^[0-9a-f]{1,8}$/i', $id)) {
                $nl = strpos($body, "\n", $i);
                $i = $nl === false ? $len : $nl + 1;
                continue;
            }
            if (($body[$j] ?? '') === 'T' && preg_match('/\GT([0-9a-f]+),/A', $body, $m, 0, $j)) {
                $size = hexdec($m[1]);
                $start = $j + strlen($m[0]);
                $rows[$id] = substr($body, $start, $size);
                $i = $start + $size;
                continue;
            }
            $nl = strpos($body, "\n", $j);
            $line = substr($body, $j, ($nl === false ? $len : $nl) - $j);
            $i = $nl === false ? $len : $nl + 1;
            $line = preg_replace('/^[A-Z]{1,2}(?=[\[{"])/', '', $line) ?? $line; // I[…], HL[…], E{…}
            $val = json_decode($line, true);
            $rows[$id] = json_last_error() === JSON_ERROR_NONE ? $val : $line;
        }
        return $rows;
    }

    /** Odwiedza rekurencyjnie wszystkie węzły (tablice i wartości). */
    public static function walk(mixed $node, callable $fn, int $depth = 0): void
    {
        if ($depth > 80) {
            return;
        }
        $fn($node);
        if (is_array($node)) {
            foreach ($node as $child) {
                self::walk($child, $fn, $depth + 1);
            }
        }
    }

    /** Zamienia drzewo elementów React na HTML (do analizy tabel i sekcji). */
    public static function toHtml(mixed $node, array $rows, int $depth = 0): string
    {
        if ($depth > 120 || $node === null || is_bool($node)) {
            return '';
        }
        if (is_string($node)) {
            if (preg_match('/^\$([0-9a-f]+)$/i', $node, $m) && array_key_exists($m[1], $rows)) {
                return self::toHtml($rows[$m[1]], $rows, $depth + 1);
            }
            if (preg_match('/^\$[A-Za-z@]/', $node)) {
                return '';
            }
            return htmlspecialchars(str_starts_with($node, '$$') ? substr($node, 1) : $node, ENT_QUOTES, 'UTF-8');
        }
        if (is_int($node) || is_float($node)) {
            return (string) $node;
        }
        if (!is_array($node)) {
            return '';
        }
        if (array_is_list($node) && count($node) >= 4 && $node[0] === '$' && is_string($node[1])) {
            $props = is_array($node[3]) ? $node[3] : [];
            $inner = self::toHtml($props['children'] ?? null, $rows, $depth + 1);
            $tag = $node[1];
            if (preg_match('/^[a-z][a-z0-9]*$/', $tag) && !in_array($tag, ['script', 'style', 'template', 'svg', 'path'], true)) {
                return "<$tag>$inner</$tag>";
            }
            return $inner;
        }
        if (array_is_list($node)) {
            return implode('', array_map(static fn($c) => self::toHtml($c, $rows, $depth + 1), $node));
        }
        // Obiekt (np. wiersz główny {"b":…, "f":[[segment, drzewo, …]]} lub propsy): renderujemy zagnieżdżone tablice.
        if (isset($node['children'])) {
            return self::toHtml($node['children'], $rows, $depth + 1);
        }
        $html = '';
        foreach ($node as $child) {
            if (is_array($child)) {
                $html .= self::toHtml($child, $rows, $depth + 1);
            }
        }
        return $html;
    }
}

/* ======================= Ekstrakcja danych pojazdu ======================= */

/**
 * Rozbiór etykiety pojazdu z katalogu, np.
 * "WBA6A81000D967945 BMW 6' F06 Gran Coupé Gran Coupé 640dX N57Z ECE 2014-06-25".
 */
function bk_bawaria_parse_label(string $label): ?array
{
    $label = trim(preg_replace('/\s+/u', ' ', $label) ?? $label);
    if (!preg_match('/^([A-HJ-NPR-Z0-9]{17})\b\s*(.*)$/u', $label, $m)) {
        return null;
    }
    $out = ['vin' => $m[1], 'brand' => '', 'series' => '', 'body_code' => '', 'body' => '', 'type' => '', 'model' => '', 'engine_code' => '', 'region' => '', 'production_date' => ''];
    $rest = $m[2];
    if (preg_match('/^(.*?)\s+(\S+)\s+([A-Z][0-9]{2}[A-Z0-9]*)\s+([A-Z]{2,5})\s+(\d{4}-\d{2}(?:-\d{2})?)$/u', $rest, $t)) {
        [$all, $head, $out['model'], $out['engine_code'], $out['region'], $out['production_date']] = $t;
        if (preg_match('/^(BMW i|BMW|MINI|Rolls-Royce|ROLLS-ROYCE)\s+(\S+)\s+([A-Z]{1,2}\d{2,3}[A-Z]?)\s*(.*)$/u', $head, $h)) {
            $out['brand'] = $h[1];
            $out['series'] = $h[2];
            $out['body_code'] = $h[3];
            $words = $h[4] === '' ? [] : explode(' ', $h[4]);
            $half = intdiv(count($words), 2);
            if ($half > 0 && count($words) % 2 === 0 && array_slice($words, 0, $half) === array_slice($words, $half)) {
                $out['body'] = $out['type'] = implode(' ', array_slice($words, 0, $half));
            } else {
                $out['body'] = $h[4];
            }
        } else {
            $out['type'] = $head;
        }
    }
    return $out;
}

/** Dane bazowe z etykiety (zanim doczytamy stronę pojazdu). */
function bk_bawaria_vehicle_base(array $p): array
{
    $model = (string) ($p['model'] ?? '');
    $series = trim(($p['brand'] ?? '') . ' ' . ($p['series'] ?? ''));
    return [
        'vin' => (string) ($p['vin'] ?? ''),
        'region' => (string) ($p['region'] ?? ''),
        'series' => $series,
        // Typ = kod typu BMW z VIN (znaki 4–7, np. 1A11); strona pojazdu może go nadpisać.
        'type' => (string) (($p['type'] ?? '') ?: (strlen((string) ($p['vin'] ?? '')) === 17 ? substr((string) $p['vin'], 3, 4) : '')),
        'model' => $model,
        'body' => trim(($p['body_code'] ?? '') . ' ' . ($p['body'] ?? '')),
        'gearbox' => '',
        'engine_code' => (string) ($p['engine_code'] ?? ''),
        'production_date' => (string) ($p['production_date'] ?? ''),
        'power' => '', 'paint' => '', 'upholstery' => '',
        'drive' => '',
        // Tylko na potrzeby zaleceń/wyceny (nie wyświetlamy): sufiks "X" w oznaczeniu modelu (np. 640dX) = xDrive.
        'drive_hint' => preg_match('/\d[a-z]{0,2}X$/', $model) ? 'xdrive' : '',
        'standard' => [], 'sa' => [], 'fluids' => [], 'extra' => [], 'campaigns' => [],
    ];
}

/** "1 234,56 zł" → 1234.56 */
function bk_bawaria_money(mixed $s): ?float
{
    if (!is_string($s) || !preg_match('/(\d[\d\s\x{00A0}.]*,\d{2}|\d+(?:\.\d{2})?)/u', $s, $m)) {
        return null;
    }
    $v = str_contains($m[1], ',') ? (float) str_replace([' ', "\u{00A0}", '.', ','], ['', '', '', '.'], $m[1]) : (float) $m[1];
    return $v > 0 ? $v : null;
}

/** Naprawa podwójnie zakodowanego UTF-8 ("SkÃ³ra" → "Skóra"), jeśli występuje. */
function bk_bawaria_text(mixed $s): string
{
    $s = trim((string) $s);
    if ($s !== '' && preg_match('/[ÃÅÄÂ][^\x00-\x7F]/u', $s)) {
        $b = @iconv('UTF-8', 'Windows-1252//IGNORE', $s);
        if (is_string($b) && $b !== '' && mb_check_encoding($b, 'UTF-8')) {
            return $b;
        }
    }
    return $s;
}

/** Rozwiązuje referencje RSC ("$4f") w obrębie wartości. */
function bk_bawaria_resolve(mixed $v, array $rows, int $depth = 0): mixed
{
    if ($depth > 20) {
        return $v;
    }
    if (is_string($v) && preg_match('/^\$([0-9a-f]+)$/i', $v, $m) && array_key_exists($m[1], $rows)) {
        return bk_bawaria_resolve($rows[$m[1]], $rows, $depth + 1);
    }
    if (is_array($v)) {
        foreach ($v as $k => $x) {
            $v[$k] = bk_bawaria_resolve($x, $rows, $depth + 1);
        }
    }
    return $v;
}

/**
 * Odczyt obiektu vehicleInfo z odpowiedzi sklepu (props komponentu karty pojazdu).
 * @return array{fields:array<string,string>,standard:array,sa:array,fluids:array,extra:array,campaigns:array}|null
 */
function bk_bawaria_vehicle_info(string $body): ?array
{
    $rows = BkRsc::parse($body);
    $info = null;
    BkRsc::walk($rows, static function ($node) use (&$info, $rows): void {
        if ($info === null && is_array($node) && array_key_exists('vehicleInfo', $node)) {
            $vi = bk_bawaria_resolve($node['vehicleInfo'], $rows);
            if (is_array($vi) && (isset($vi['vehicleShortInfo']) || isset($vi['optionalEquipment']) || isset($vi['standardEquipment']))) {
                $info = $vi;
            }
        }
    });
    if ($info === null) {
        return null;
    }
    $pairs = static function (mixed $list): array {
        $out = [];
        foreach (is_array($list) ? $list : [] as $row) {
            if (is_array($row) && isset($row['key'])) {
                $out[] = [bk_bawaria_text($row['key']), is_scalar($row['value'] ?? null) ? (string) $row['value'] : ''];
            }
        }
        return $out;
    };
    $fields = array_fill_keys(['vin', 'region', 'series', 'type', 'model', 'body', 'gearbox', 'engine_code', 'production_date', 'power', 'paint', 'upholstery', 'drive'], '');
    $extra = [];
    foreach ($pairs($info['vehicleShortInfo'] ?? []) as [$k, $v]) {
        $v = bk_bawaria_text($v);
        $f = bk_bawaria_field_for($k);
        if ($f === 'vin') {
            $v = strtoupper(explode(' ', $v)[0]); // "WBA5J91070D494188 D494188"
        }
        if ($f !== null && $fields[$f] === '') {
            $fields[$f] = $v;
        } elseif ($v !== '') {
            $extra[] = ['label' => $k, 'value' => $v];
        }
    }
    foreach ($pairs($info['vehicleData'] ?? []) as [$k, $v]) {
        $v = bk_bawaria_text($v);
        $f = bk_bawaria_field_for($k);
        if ($f === 'power' && preg_match('/kw/i', $k) && preg_match('/^\d+$/', $v)) {
            $v .= ' kW';
        }
        if ($f !== null && $f !== 'engine_code' && $fields[$f] === '') {
            $fields[$f] = $v;
        } elseif ($v !== '' && !($f === 'engine_code' && $v === $fields['engine_code'])) {
            $extra[] = ['label' => $f === 'engine_code' ? 'Oznaczenie silnika (dane pojazdu)' : $k, 'value' => $v];
        }
    }
    $equip = static function (mixed $list) use ($pairs): array {
        $out = [];
        foreach ($pairs($list) as [$code, $name]) {
            $norm = bk_bawaria_sa_code($code) ?? strtoupper($code);
            $out[] = ['code' => $norm, 'name' => bk_bawaria_text($name)];
        }
        return $out;
    };
    $fluids = [];
    foreach ($pairs($info['fillQuantity'] ?? []) as [$k, $v]) {
        $d = json_decode($v, true);
        $val = is_array($d) ? (string) ($d['value'] ?? '') : $v;
        $note = is_array($d) ? bk_bawaria_text($d['info'] ?? '') : '';
        // Ilości napełnienia w katalogu BMW podawane są w litrach.
        $fluids[] = ['name' => $k, 'value' => preg_match('/^\d+(?:[.,]\d+)?$/', $val) ? $val . ' l' : bk_bawaria_text($val), 'note' => $note];
    }
    $campaigns = [];
    foreach ($pairs($info['technicalCampaigns'] ?? []) as [$k, $v]) {
        $campaigns[] = ['code' => $k, 'name' => bk_bawaria_text($v)];
    }
    return [
        'fields' => $fields,
        'standard' => $equip($info['standardEquipment'] ?? []),
        'sa' => $equip($info['optionalEquipment'] ?? []),
        'fluids' => $fluids,
        'extra' => $extra,
        'campaigns' => $campaigns,
    ];
}

/** Mapowanie etykiet z katalogu (PL/EN/DE) na pola dekodera. */
function bk_bawaria_field_for(string $label): ?string
{
    $l = mb_strtolower(trim($label, " :\t"));
    $map = [
        'vin' => '/^(vin|numer vin|nr vin|fahrgestell)/u',
        'region' => '/^(region|rynek|market)/u',
        'series' => '/^(seria|series|baureihe)/u',
        'type' => '/^(typ|type)\b/u',
        'model' => '/^(model)/u',
        'body' => '/^(nadwozie|karoseria|body|karosserie)/u',
        'gearbox' => '/^(przekładnia|skrzynia|gearbox|transmission|getriebe)/u',
        'engine_code' => '/^(silnik|engine|motor)\b/u',
        'production_date' => '/^(data produkcji|produkcja|production|prod\.? date|produktionsdatum)/u',
        'power' => '/^(moc|power|leistung)/u',
        'drive' => '/^(napęd|drive|antrieb)/u',
        'paint' => '/^(lakier|kolor|paint|colou?r|farbe)/u',
        'upholstery' => '/^(tapicerka|wnętrze|upholstery|polster)/u',
    ];
    foreach ($map as $field => $re) {
        if (preg_match($re, $l)) {
            return $field;
        }
    }
    return null;
}

function bk_bawaria_section_for(string $heading): ?string
{
    $h = mb_strtolower($heading);
    return match (true) {
        (bool) preg_match('/seryjn|standard|serien/u', $h) => 'standard',
        (bool) preg_match('/opcj|dodatkow|sa\s*\/\s*fa|\bsa\b|option|sonderausstatt/u', $h) => 'options',
        (bool) preg_match('/płyn|plyn|pojemno|fluid|capacit|füllmeng/u', $h) => 'fluids',
        default => null,
    };
}

/** Kod wyposażenia BMW w tekście: "S205A", "205A", "2TB" itd. */
function bk_bawaria_sa_code(string $s): ?string
{
    $s = strtoupper(trim($s));
    if (preg_match('/^0([0-9A-Z]{3})$/', $s, $m)) { // katalog: "0205", "01CC", "02K2"
        return 'S' . $m[1] . 'A';
    }
    return preg_match('/^S?([0-9][0-9A-Z]{2})A?$/', $s, $m) ? 'S' . $m[1] . 'A' : null;
}

/** Wyciąga dane z HTML (strona pojazdu albo drzewo RSC zamienione na HTML). */
function bk_bawaria_extract_html(string $html): array
{
    $out = ['fields' => [], 'standard' => [], 'options' => [], 'fluids' => []];
    $xp = BkBawariaClient::dom($html);
    if (!$xp) {
        return $out;
    }
    $section = null;
    $nodes = $xp->query('//h1|//h2|//h3|//h4|//h5|//h6|//caption|//legend|//summary|//button|//tr|//li|//dt|//p[count(*)<=2]');
    foreach ($nodes as $node) {
        if (!$node instanceof DOMElement) {
            continue;
        }
        $name = $node->nodeName;
        $text = trim(preg_replace('/\s+/u', ' ', $node->textContent) ?? '');
        if ($text === '') {
            continue;
        }
        if (in_array($name, ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'caption', 'legend', 'summary', 'button'], true)) {
            $sec = bk_bawaria_section_for($text);
            if ($sec !== null && mb_strlen($text) < 60) {
                $section = $sec;
            }
            continue;
        }
        // Wiersz → [etykieta/kod, wartość]
        $cells = [];
        if ($name === 'tr') {
            foreach ($xp->query('th|td', $node) as $c) {
                $cells[] = trim(preg_replace('/\s+/u', ' ', $c->textContent) ?? '');
            }
        } elseif ($name === 'dt') {
            $dd = $node->nextSibling;
            while ($dd && $dd->nodeName !== 'dd') {
                $dd = $dd->nextSibling;
            }
            $cells = [$text, $dd ? trim(preg_replace('/\s+/u', ' ', $dd->textContent) ?? '') : ''];
        } else {
            $kids = [];
            foreach ($node->childNodes as $c) {
                $t = trim(preg_replace('/\s+/u', ' ', $c->textContent) ?? '');
                if ($t !== '') {
                    $kids[] = $t;
                }
            }
            $cells = count($kids) >= 2 ? $kids : (preg_match('/^(\S+)\s*[-–:]?\s+(.+)$/u', $text, $mm) ? [$mm[1], $mm[2]] : [$text]);
        }
        $cells = array_values(array_filter($cells, static fn($c) => $c !== ''));
        if (count($cells) < 2) {
            continue;
        }
        bk_bawaria_absorb_row($out, $section, $cells);
    }
    return bk_bawaria_finish($out);
}

/** Wyciąga dane z odpowiedzi RSC: struktury danych w propsach komponentów + wyrenderowane drzewo. */
function bk_bawaria_extract_rsc(string $body): array
{
    $rows = BkRsc::parse($body);
    $out = ['fields' => [], 'standard' => [], 'options' => [], 'fluids' => []];
    // 1) Struktury danych (propsy komponentów klienckich): listy obiektów {code, name} itd.
    $visit = static function (mixed $node, ?string $section, bool $isProps = false) use (&$visit, &$out): void {
        if (!is_array($node)) {
            return;
        }
        // Element React ["$", tag, key, props]: atrybuty HTML (type, value…) to nie dane pojazdu.
        $element = array_is_list($node) && count($node) >= 4 && $node[0] === '$' && is_string($node[1]);
        if ($element) {
            $visit($node[3], $section, (bool) preg_match('/^[a-z]/', $node[1]));
            return;
        }
        foreach ($node as $key => $child) {
            $sec = is_string($key) ? (bk_bawaria_section_for($key) ?? $section) : $section;
            if (!$isProps && is_string($key) && is_scalar($child) && ($f = bk_bawaria_field_for($key)) !== null && !isset($out['fields'][$f])) {
                $out['fields'][$f] = trim((string) $child);
            }
            if (is_array($child) && array_is_list($child) && $child && is_array($child[0])) {
                foreach ($child as $item) {
                    if (!is_array($item)) {
                        continue;
                    }
                    $code = $item['code'] ?? $item['kod'] ?? $item['saCode'] ?? $item['optionCode'] ?? null;
                    $name = $item['name'] ?? $item['description'] ?? $item['nazwa'] ?? $item['opis'] ?? $item['label'] ?? null;
                    $qty = $item['quantity'] ?? $item['capacity'] ?? $item['ilosc'] ?? $item['ilość'] ?? $item['value'] ?? null;
                    if (is_string($code) && is_string($name)) {
                        bk_bawaria_absorb_row($out, $sec, [$code, $name]);
                    } elseif ($sec === 'fluids' && is_string($name) && is_scalar($qty)) {
                        bk_bawaria_absorb_row($out, 'fluids', [$name, (string) $qty . (isset($item['unit']) && is_string($item['unit']) ? ' ' . $item['unit'] : '')]);
                    }
                }
            }
            $visit($child, $sec, $isProps && $key !== 'children');
        }
    };
    foreach ($rows as $v) {
        $visit($v, null);
    }
    // 2) Drzewo elementów wyrenderowane do HTML (tabele, listy, nagłówki sekcji).
    // Wiersz "0" to korzeń strony — pozostałe są do niego dołączane przez referencje "$<id>".
    $html = '';
    foreach (isset($rows['0']) ? [$rows['0']] : $rows as $v) {
        if (is_array($v)) {
            $html .= BkRsc::toHtml($v, $rows);
        }
    }
    if ($html !== '') {
        $fromHtml = bk_bawaria_extract_html('<html><body>' . $html . '</body></html>');
        $out['fields'] = $fromHtml['fields'] + $out['fields']; // tabele/listy na stronie mają pierwszeństwo
        foreach (['standard', 'options', 'fluids'] as $k) {
            $out[$k] = array_merge($out[$k], $fromHtml[$k]);
        }
    }
    return bk_bawaria_finish($out);
}

function bk_bawaria_absorb_row(array &$out, ?string $section, array $cells): void
{
    [$a, $b] = [$cells[0], $cells[count($cells) - 1]];
    if ($section === 'fluids') {
        $out['fluids'][] = ['name' => count($cells) > 2 ? $cells[0] . ' — ' . $cells[1] : $a, 'value' => $b];
        return;
    }
    $code = bk_bawaria_sa_code($a);
    if ($code !== null && mb_strlen($b) > 2) {
        $out[$section === 'standard' ? 'standard' : 'options'][] = ['code' => $code, 'name' => count($cells) > 2 ? $cells[1] : $b];
        return;
    }
    $field = bk_bawaria_field_for($a);
    if ($field !== null && !isset($out['fields'][$field]) && mb_strlen($b) < 120) {
        $out['fields'][$field] = $b;
    }
}

function bk_bawaria_finish(array $out): array
{
    foreach (['standard', 'options'] as $k) {
        $seen = [];
        $out[$k] = array_values(array_filter($out[$k], static function ($r) use (&$seen) {
            if (isset($seen[$r['code']])) {
                return false;
            }
            return $seen[$r['code']] = true;
        }));
    }
    $seen = [];
    $out['fluids'] = array_values(array_filter($out['fluids'], static function ($r) use (&$seen) {
        $k = $r['name'] . '|' . $r['value'];
        if (isset($seen[$k])) {
            return false;
        }
        return $seen[$k] = true;
    }));
    if (isset($out['fields']['engine_code'])) {
        $out['fields']['engine_code'] = strtoupper((string) preg_replace('/\s.*$/', '', $out['fields']['engine_code']));
    }
    return $out;
}
