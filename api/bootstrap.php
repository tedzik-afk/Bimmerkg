<?php
/**
 * BIMMERKINGZ — wspólne funkcje backendu (konfiguracja .env, sesja, JSON, magazyn danych).
 * Plik nie jest punktem wejścia: bezpośrednie wywołanie zwraca 404.
 */
declare(strict_types=1);

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

const BK_ROOT = __DIR__ . '/..';
const BK_DATA_DIR = __DIR__ . '/data';
const BK_CACHE_DIR = __DIR__ . '/cache';

/** Wczytuje zmienne z pliku .env (KEY=VALUE). Zmienne środowiskowe serwera mają pierwszeństwo. */
function bk_env(string $key, ?string $default = null): ?string
{
    static $vars = null;
    if ($vars === null) {
        $vars = [];
        $file = BK_ROOT . '/.env';
        if (is_file($file) && is_readable($file)) {
            foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
                $line = trim($line);
                if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                    continue;
                }
                [$k, $v] = array_map('trim', explode('=', $line, 2));
                if ($k === '' || !preg_match('/^[A-Z0-9_]+$/', $k)) {
                    continue;
                }
                if (strlen($v) >= 2 && ($v[0] === '"' || $v[0] === "'") && $v[strlen($v) - 1] === $v[0]) {
                    $v = substr($v, 1, -1);
                } else {
                    $v = preg_replace('/\s+#.*$/', '', $v) ?? $v;
                }
                $vars[$k] = $v;
            }
        }
    }
    $server = getenv($key);
    if (is_string($server) && $server !== '') {
        return $server;
    }
    $value = $vars[$key] ?? null;
    return ($value === null || $value === '') ? $default : $value;
}

function bk_env_float(string $key, float $default): float
{
    $v = bk_env($key);
    return ($v !== null && is_numeric(str_replace(',', '.', $v))) ? (float) str_replace(',', '.', $v) : $default;
}

function bk_env_bool(string $key): bool
{
    return in_array(strtolower((string) bk_env($key, '0')), ['1', 'true', 'yes', 'tak', 'on'], true);
}

function bk_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $secure = (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off')
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    session_name('bk_sid');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function bk_csrf_token(): string
{
    bk_session_start();
    if (empty($_SESSION['bk_csrf']) || !is_string($_SESSION['bk_csrf'])) {
        $_SESSION['bk_csrf'] = bin2hex(random_bytes(24));
    }
    return $_SESSION['bk_csrf'];
}

function bk_require_csrf(): void
{
    $sent = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if ($sent === '' || !hash_equals(bk_csrf_token(), $sent)) {
        bk_json(['ok' => false, 'error' => 'Sesja wygasła. Odśwież stronę i spróbuj ponownie.'], 419);
    }
}

/** @return never */
function bk_json(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex, nofollow');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function bk_require_post(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        header('Allow: POST');
        bk_json(['ok' => false, 'error' => 'Metoda niedozwolona.'], 405);
    }
}

/** Odczyt treści żądania JSON (limit 64 KB). */
function bk_input(): array
{
    $raw = file_get_contents('php://input', false, null, 0, 65536);
    $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
    return is_array($data) ? $data : $_POST;
}

function bk_str_len(string $s): int
{
    return function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : strlen($s);
}

function bk_str_cut(string $s, int $max): string
{
    return function_exists('mb_substr') ? mb_substr($s, 0, $max, 'UTF-8') : substr($s, 0, $max);
}

function bk_ensure_dir(string $dir): void
{
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
}

/**
 * Transakcja na pliku JSON z blokadą wyłączną. $fn otrzymuje dane (przez referencję) i zwraca wynik.
 * Zapis następuje, gdy $fn nie zgłosi wyjątku.
 */
function bk_json_store(string $file, callable $fn): mixed
{
    bk_ensure_dir(dirname($file));
    $fh = fopen($file, 'c+');
    if ($fh === false) {
        throw new RuntimeException('Brak dostępu do magazynu danych.');
    }
    try {
        flock($fh, LOCK_EX);
        $raw = stream_get_contents($fh);
        $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];
        if (!is_array($data)) {
            $data = [];
        }
        $result = $fn($data);
        $encoded = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if (!is_string($encoded)) {
            throw new RuntimeException('Błąd zapisu danych.');
        }
        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, $encoded);
        fflush($fh);
        return $result;
    } finally {
        flock($fh, LOCK_UN);
        fclose($fh);
    }
}

function bk_json_read(string $file): array
{
    if (!is_file($file)) {
        return [];
    }
    $fh = fopen($file, 'r');
    if ($fh === false) {
        return [];
    }
    flock($fh, LOCK_SH);
    $raw = stream_get_contents($fh);
    flock($fh, LOCK_UN);
    fclose($fh);
    $data = is_string($raw) ? json_decode($raw, true) : null;
    return is_array($data) ? $data : [];
}

function bk_users_file(): string
{
    return BK_DATA_DIR . '/users.json';
}

/** Prosta pamięć podręczna plikowa (JSON). */
function bk_cache_get(string $bucket, string $key, int $ttl): ?array
{
    $all = bk_json_read(BK_CACHE_DIR . '/' . $bucket . '.json');
    $row = $all[$key] ?? null;
    if (!is_array($row) || ($row['t'] ?? 0) < time() - $ttl) {
        return null;
    }
    return is_array($row['v'] ?? null) ? $row['v'] : null;
}

function bk_cache_set(string $bucket, string $key, array $value, int $ttl): void
{
    try {
        bk_json_store(BK_CACHE_DIR . '/' . $bucket . '.json', function (array &$all) use ($key, $value, $ttl): void {
            $now = time();
            foreach ($all as $k => $row) {
                if (!is_array($row) || ($row['t'] ?? 0) < $now - $ttl) {
                    unset($all[$k]);
                }
            }
            $all[$key] = ['t' => $now, 'v' => $value];
        });
    } catch (Throwable) {
        // Brak zapisu cache nie blokuje odpowiedzi.
    }
}

/** Ograniczenie prób (np. logowania) per klucz w oknie czasowym. */
function bk_throttle_hit(string $key, int $max, int $window): bool
{
    try {
        return (bool) bk_json_store(BK_DATA_DIR . '/throttle.json', function (array &$all) use ($key, $max, $window): bool {
            $now = time();
            foreach ($all as $k => $times) {
                $all[$k] = array_values(array_filter((array) $times, static fn($t) => is_int($t) && $t > $now - $window));
                if (!$all[$k]) {
                    unset($all[$k]);
                }
            }
            $hits = $all[$key] ?? [];
            if (count($hits) >= $max) {
                return false;
            }
            $hits[] = $now;
            $all[$key] = $hits;
            return true;
        });
    } catch (Throwable) {
        return true;
    }
}

function bk_client_ip(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

function bk_current_user(): ?array
{
    bk_session_start();
    $id = $_SESSION['bk_user'] ?? null;
    if (!is_string($id) || $id === '') {
        return null;
    }
    $users = bk_json_read(bk_users_file());
    return isset($users[$id]) && is_array($users[$id]) ? $users[$id] + ['id' => $id] : null;
}

function bk_public_user(array $user): array
{
    $today = date('Y-m-d');
    $newToday = 0;
    foreach (($user['vins'] ?? []) as $v) {
        if (($v['first_checked'] ?? '') !== '' && str_starts_with((string) $v['first_checked'], $today)) {
            $newToday++;
        }
    }
    return [
        'email' => $user['email'] ?? '',
        'phone' => $user['phone'] ?? '',
        'vins' => array_values(array_map(static fn($v) => [
            'vin' => $v['vin'] ?? '',
            'model' => $v['model'] ?? '',
            'engine' => $v['engine'] ?? '',
            'last_checked' => $v['last_checked'] ?? '',
        ], array_reverse($user['vins'] ?? []))),
        'vin_limit' => BK_VIN_DAILY_LIMIT,
        'vin_new_today' => $newToday,
    ];
}

const BK_VIN_DAILY_LIMIT = 3;
const BK_SITE_PHONE = '883 133 330';
const BK_SITE_WA = '48883133330';
