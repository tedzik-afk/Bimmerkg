<?php
/**
 * BIMMERKINGZ — adapter katalogu sklepbawariamotors.pl (platforma Level4 / Frogzee).
 *
 * Logowanie w tle przez cURL z plikiem cookies, dekodowanie VIN i wyszukiwanie cen części OE.
 *
 * WAŻNE — KALIBRACJA: struktura stron sklepu (adresy formularzy, nazwy pól, układ tabel) nie jest publicznie
 * udokumentowana. Adapter używa konfigurowalnych ścieżek i odpornego parsowania heurystycznego.
 * Po pierwszym uruchomieniu na produkcji sprawdź odpowiedzi (BAWARIA_DEBUG=1 zapisuje HTML do api/cache/bawaria-debug)
 * i w razie potrzeby ustaw w .env właściwe ścieżki:
 *   BAWARIA_BASE_URL     (domyślnie https://sklepbawariamotors.pl)
 *   BAWARIA_LOGIN_PATH   (strona z formularzem logowania, domyślnie /logowanie)
 *   BAWARIA_VIN_PATH     (strona dekodowania VIN, domyślnie /vin/{VIN})
 *   BAWARIA_SEARCH_PATH  (wyszukiwarka części, domyślnie /szukaj?vin={VIN}&q={Q})
 * Znaczniki w ścieżkach: {VIN} = 7 ostatnich znaków VIN (krótki VIN, którego używają katalogi BMW),
 * {VIN17} = pełny VIN (pusty, gdy klient podał tylko 7 znaków), {Q} = zapytanie o część.
 * Upewnij się, że regulamin konta B2B dopuszcza automatyczne zapytania.
 */
declare(strict_types=1);

final class BkBawariaClient
{
    /** Podmienia znaczniki {VIN} (7 ostatnich znaków), {VIN17} i {Q} w ścieżce z .env. */
    private static function path(string $tpl, string $vin, string $query = ''): string
    {
        $vin7 = substr($vin, -7);
        $vin17 = strlen($vin) === 17 ? $vin : '';
        return str_replace(['{VIN17}', '{VIN}', '{Q}'], [rawurlencode($vin17), rawurlencode($vin7), rawurlencode($query)], $tpl);
    }

    private string $base;
    private string $cookieFile;
    private bool $loggedIn = false;

    public function __construct()
    {
        $this->base = rtrim((string) bk_env('BAWARIA_BASE_URL', 'https://sklepbawariamotors.pl'), '/');
        bk_ensure_dir(BK_CACHE_DIR);
        $this->cookieFile = BK_CACHE_DIR . '/bawaria-cookies.txt';
    }

    public static function configured(): bool
    {
        return bk_env('BAWARIA_EMAIL') !== null && bk_env('BAWARIA_PASSWORD') !== null && function_exists('curl_init');
    }

    /** @return array{status:int,body:string,url:string} */
    private function request(string $url, ?array $post = null): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_COOKIEJAR => $this->cookieFile,
            CURLOPT_COOKIEFILE => $this->cookieFile,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; BimmerkingzCatalog/1.0)',
            CURLOPT_HTTPHEADER => ['Accept: text/html,application/json;q=0.9', 'Accept-Language: pl-PL,pl;q=0.9'],
            CURLOPT_ENCODING => '',
        ]);
        if ($post !== null) {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
        }
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $final = (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        curl_close($ch);
        $body = is_string($body) ? $body : '';
        $this->debug($url, $body);
        return ['status' => $status, 'body' => $body, 'url' => $final];
    }

    private function debug(string $url, string $body): void
    {
        if (!bk_env_bool('BAWARIA_DEBUG')) {
            return;
        }
        $dir = BK_CACHE_DIR . '/bawaria-debug';
        bk_ensure_dir($dir);
        @file_put_contents($dir . '/' . date('Ymd-His') . '-' . substr(sha1($url), 0, 8) . '.html', "<!-- $url -->\n" . $body);
    }

    private static function dom(string $html): ?DOMXPath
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

    private static function looksLoggedIn(string $html): bool
    {
        return (bool) preg_match('/wyloguj|logout|moje konto/i', $html) && !preg_match('/type=["\']password["\']/i', $html);
    }

    public function login(): bool
    {
        if ($this->loggedIn) {
            return true;
        }
        $loginUrl = $this->base . (string) bk_env('BAWARIA_LOGIN_PATH', '/logowanie');
        $page = $this->request($loginUrl);
        if (self::looksLoggedIn($page['body'])) {
            return $this->loggedIn = true;
        }
        $xp = self::dom($page['body']);
        if (!$xp) {
            return false;
        }
        $form = $xp->query('//form[.//input[@type="password"]]')->item(0);
        if (!$form instanceof DOMElement) {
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
            } elseif (in_array($type, ['hidden', 'text'], true) || $type === '') {
                $fields[$name] = $input->getAttribute('value');
            } elseif ($type === 'checkbox' && preg_match('/remember|zapamietaj/i', $name)) {
                $fields[$name] = $input->getAttribute('value') ?: '1';
            }
        }
        $action = $form->getAttribute('action') ?: $page['url'];
        $actionUrl = str_starts_with($action, 'http') ? $action : $this->base . '/' . ltrim($action, '/');
        $res = $this->request($actionUrl, $fields);
        return $this->loggedIn = self::looksLoggedIn($res['body']);
    }

    /** Dekodowanie VIN (7 lub 17 znaków; katalog pytany jest o 7 ostatnich): znormalizowane dane pojazdu lub null. */
    public function decodeVin(string $vin): ?array
    {
        if (!preg_match('/^(?:[A-HJ-NPR-Z0-9]{7}|[A-HJ-NPR-Z0-9]{17})$/', $vin) || !$this->login()) {
            return null;
        }
        $path = self::path((string) bk_env('BAWARIA_VIN_PATH', '/vin/{VIN}'), $vin);
        $res = $this->request($this->base . $path);
        if ($res['status'] >= 400 || $res['body'] === '') {
            return null;
        }
        $json = json_decode($res['body'], true);
        if (is_array($json)) {
            return self::normalizeJson($json);
        }
        return self::parseVinHtml($res['body']);
    }

    private static function normalizeJson(array $j): ?array
    {
        $pick = static function (array $keys) use ($j): string {
            foreach ($keys as $k) {
                if (isset($j[$k]) && is_scalar($j[$k]) && (string) $j[$k] !== '') {
                    return trim((string) $j[$k]);
                }
            }
            return '';
        };
        $sa = [];
        foreach ((array) ($j['equipment'] ?? $j['options'] ?? $j['sa'] ?? []) as $row) {
            if (is_array($row)) {
                $code = (string) ($row['code'] ?? $row['kod'] ?? '');
                $name = (string) ($row['name'] ?? $row['description'] ?? $row['nazwa'] ?? '');
                if ($code !== '') {
                    $sa[] = ['code' => strtoupper($code), 'name' => $name, 'group' => (string) ($row['group'] ?? $row['category'] ?? '')];
                }
            }
        }
        $vehicle = [
            'model' => $pick(['model', 'modelName', 'type']),
            'body' => $pick(['body', 'bodyType', 'nadwozie', 'series']),
            'production_date' => $pick(['productionDate', 'prodDate', 'data_produkcji']),
            'engine_code' => strtoupper($pick(['engine', 'engineCode', 'silnik'])),
            'power' => $pick(['power', 'moc']),
            'gearbox' => $pick(['transmission', 'gearbox', 'skrzynia']),
            'drive' => $pick(['drive', 'naped', 'drivetrain']),
            'paint' => $pick(['paint', 'color', 'lakier']),
            'upholstery' => $pick(['upholstery', 'interior', 'tapicerka']),
            'sa' => $sa,
        ];
        return $vehicle['model'] !== '' || $sa ? $vehicle : null;
    }

    /** Heurystyczne parsowanie strony HTML z danymi VIN (tabele etykieta/wartość + lista kodów SA). */
    private static function parseVinHtml(string $html): ?array
    {
        $xp = self::dom($html);
        if (!$xp) {
            return null;
        }
        $pairs = [];
        foreach ($xp->query('//tr[count(th|td)>=2] | //dl/dt') as $node) {
            if (!$node instanceof DOMElement) {
                continue;
            }
            if ($node->nodeName === 'dt') {
                $label = trim($node->textContent);
                $dd = $node->nextSibling;
                while ($dd && $dd->nodeName !== 'dd') {
                    $dd = $dd->nextSibling;
                }
                $value = $dd ? trim($dd->textContent) : '';
            } else {
                $cells = $xp->query('th|td', $node);
                $label = trim((string) $cells->item(0)?->textContent);
                $value = trim((string) $cells->item(1)?->textContent);
            }
            if ($label !== '' && $value !== '') {
                $pairs[] = [preg_replace('/\s+/u', ' ', $label), preg_replace('/\s+/u', ' ', $value)];
            }
        }
        $find = static function (string $pattern) use ($pairs): string {
            foreach ($pairs as [$l, $v]) {
                if (preg_match($pattern, (string) $l)) {
                    return (string) $v;
                }
            }
            return '';
        };
        $sa = [];
        foreach ($pairs as [$l, $v]) {
            if (preg_match('/^S?([0-9][0-9A-Z]{2}[A-Z]?)$/', strtoupper(trim((string) $l)), $m) && strlen((string) $v) > 2) {
                $sa[] = ['code' => 'S' . $m[1], 'name' => (string) $v];
            }
        }
        $vehicle = [
            'model' => $find('/^model|typ/i'),
            'body' => $find('/nadwozie|seria|body|e-?seria/i'),
            'production_date' => $find('/data produkcji|produkcj|production/i'),
            'engine_code' => strtoupper(preg_replace('/\s.*$/', '', $find('/silnik|engine/i')) ?? ''),
            'power' => $find('/moc|power|kw/i'),
            'gearbox' => $find('/skrzyni|transmission|gearbox/i'),
            'drive' => $find('/nap[eę]d|drive/i'),
            'paint' => $find('/lakier|kolor|paint/i'),
            'upholstery' => $find('/tapicer|upholster|wn[eę]trze/i'),
            'sa' => $sa,
        ];
        return $vehicle['model'] !== '' || $sa ? $vehicle : null;
    }

    /**
     * Cena zakupu (brutto) najtańszej pasującej oryginalnej części dla zapytania. Wartość pozostaje po stronie serwera.
     */
    public function partPrice(string $vin, string $query): ?float
    {
        if (!$this->login()) {
            return null;
        }
        $path = self::path((string) bk_env('BAWARIA_SEARCH_PATH', '/szukaj?vin={VIN}&q={Q}'), $vin, $query);
        $res = $this->request($this->base . $path);
        if ($res['status'] >= 400) {
            return null;
        }
        $json = json_decode($res['body'], true);
        $prices = [];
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
}
