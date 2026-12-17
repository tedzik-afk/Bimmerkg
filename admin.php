<?php
/**
 * BIMMERKINGZ — panel klientów dekodera VIN (/admin.php).
 * Dostęp: hasło ADMIN_PASSWORD z pliku .env. Lista kont, sprawdzone numery VIN, wyszukiwarka i eksport CSV.
 * Sekcja „Katalog Bawaria Motors”: status połączenia, zapis ciasteczek sesji sklepu (api/data, nigdy nie są
 * wyświetlane z powrotem) i próbne wyszukiwanie VIN (bez cen).
 */
declare(strict_types=1);
require __DIR__ . '/api/bootstrap.php';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; img-src 'self' data:; frame-ancestors 'none'");

bk_session_start();
$adminPassword = (string) bk_env('ADMIN_PASSWORD', '');
$configured = strlen($adminPassword) >= 12;
$error = '';

function a(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!hash_equals(bk_csrf_token(), (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        exit('Błąd zabezpieczenia formularza. Odśwież stronę.');
    }
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'logout') {
        unset($_SESSION['bk_admin']);
        session_regenerate_id(true);
        header('Location: /admin.php');
        exit;
    }
    if ($action === 'login' && $configured) {
        if (!bk_throttle_hit('admin:' . bk_client_ip(), 8, 900)) {
            $error = 'Zbyt wiele prób. Odczekaj 15 minut.';
        } elseif (hash_equals(hash('sha256', $adminPassword), hash('sha256', (string) ($_POST['password'] ?? '')))) {
            session_regenerate_id(true);
            $_SESSION['bk_admin'] = time();
            header('Location: /admin.php');
            exit;
        } else {
            usleep(600000);
            $error = 'Nieprawidłowe hasło.';
        }
    }
}

$isAdmin = $configured && isset($_SESSION['bk_admin']) && (int) $_SESSION['bk_admin'] > time() - 8 * 3600;

// Katalog Bawaria Motors — akcje dostępne tylko po zalogowaniu (token CSRF sprawdzony wyżej).
$catMsg = '';
$catTest = null;
if ($isAdmin && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_once __DIR__ . '/api/lib/bawaria.php';
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'bawaria_cookie') {
        $catMsg = BkBawariaClient::saveCookie((string) ($_POST['cookie'] ?? ''))
            ? 'Zapisano ciasteczka sesji katalogu.'
            : 'Nie zapisano: w wklejonym tekście brak ciasteczka .FrogzeeCommerce.Authentication.';
    } elseif ($action === 'bawaria_clear') {
        BkBawariaClient::clearCookie();
        $catMsg = 'Usunięto ciasteczka zapisane w panelu.';
    } elseif ($action === 'bawaria_test') {
        $tv = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($_POST['vin'] ?? '')) ?? '');
        if (!preg_match('/^(?:[A-HJ-NPR-Z0-9]{7}|[A-HJ-NPR-Z0-9]{17})$/', $tv)) {
            $catMsg = 'Podaj 7 ostatnich znaków VIN lub pełny VIN.';
        } elseif (!BkBawariaClient::configured()) {
            $catMsg = 'Katalog nie jest skonfigurowany (brak ciasteczek i danych logowania).';
        } else {
            $client = new BkBawariaClient();
            try {
                $catTest = $client->decodeVin($tv);
            } catch (Throwable) {
                $catTest = null;
            }
            if ($catTest === null) {
                $catMsg = $client->lastError ?: 'Brak wyniku.';
            }
        }
    }
}
if ($isAdmin) {
    require_once __DIR__ . '/api/lib/bawaria.php';
    $catStatus = BkBawariaClient::status();
}

$rows = [];
if ($isAdmin) {
    foreach (bk_json_read(bk_users_file()) as $u) {
        if (!is_array($u)) {
            continue;
        }
        $rows[] = [
            'created' => (string) ($u['created'] ?? ''),
            'email' => (string) ($u['email'] ?? ''),
            'phone' => (string) ($u['phone'] ?? ''),
            'vins' => array_values(array_filter((array) ($u['vins'] ?? []), 'is_array')),
        ];
    }
    usort($rows, static fn($x, $y) => strcmp($y['created'], $x['created']));
    $q = trim((string) ($_GET['q'] ?? ''));
    if ($q !== '') {
        $needle = function_exists('mb_strtolower') ? mb_strtolower($q, 'UTF-8') : strtolower($q);
        $rows = array_values(array_filter($rows, static function (array $r) use ($needle): bool {
            $hay = $r['email'] . ' ' . $r['phone'] . ' ' . preg_replace('/\s/', '', $r['phone']);
            foreach ($r['vins'] as $v) {
                $hay .= ' ' . ($v['vin'] ?? '') . ' ' . ($v['model'] ?? '') . ' ' . ($v['engine'] ?? '');
            }
            $hay = function_exists('mb_strtolower') ? mb_strtolower($hay, 'UTF-8') : strtolower($hay);
            return str_contains($hay, $needle);
        }));
    }
    if (($_GET['export'] ?? '') === 'csv') {
        $safe = static function (string $v): string {
            // Ochrona przed wstrzyknięciem formuł w Excelu.
            return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
        };
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="bimmerkingz-klienci-' . date('Y-m-d') . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Data rejestracji', 'E-mail', 'Telefon', 'VIN', 'Model', 'Kod silnika', 'Pierwsze sprawdzenie', 'Ostatnie sprawdzenie'], ';', '"', '');
        foreach ($rows as $r) {
            if (!$r['vins']) {
                fputcsv($out, array_map($safe, [$r['created'], $r['email'], $r['phone'], '', '', '', '', '']), ';', '"', '');
            }
            foreach ($r['vins'] as $v) {
                fputcsv($out, array_map($safe, [$r['created'], $r['email'], $r['phone'], (string) ($v['vin'] ?? ''), (string) ($v['model'] ?? ''), (string) ($v['engine'] ?? ''), (string) ($v['first_checked'] ?? ''), (string) ($v['last_checked'] ?? '')]), ';', '"', '');
            }
        }
        fclose($out);
        exit;
    }
}
$csrf = bk_csrf_token();
$totalVins = array_sum(array_map(static fn($r) => count($r['vins']), $rows));
?><!doctype html>
<html lang="pl">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title>Panel klientów — BIMMERKINGZ</title>
<link rel="icon" href="/assets/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="/assets/bk-neue.css?v=20261215">
<style>
.nk-admin-catalog{max-width:none;margin:40px 0 24px}
.nk-admin-catalog textarea{width:100%;font:13px/1.4 ui-monospace,monospace;padding:10px;border:1px solid var(--line-strong)}
.nk-admin-inline{display:inline-flex;flex-wrap:wrap;align-items:stretch;gap:8px;margin:12px 12px 0 0;vertical-align:top}
.nk-admin-inline .nk-btn{width:auto}
.nk-admin-inline input{min-height:48px;padding:10px 14px;border:1px solid var(--line-strong);min-width:min(320px,100%);font-family:ui-monospace,monospace;text-transform:uppercase}
.nk-admin-inline .nk-btn-ghost,.nk-admin-catalog .nk-btn-ghost{color:var(--ink);border-color:var(--line-strong);background:#fff}
.nk-admin-test{margin-top:20px;padding-top:16px;border-top:1px solid var(--line-strong)}
</style>
</head>
<body class="bk-admin">
<header class="nk-header"><div class="nk-shell nk-header-inner"><a class="nk-brand" href="/"><strong>BIMMERKINGZ</strong><span>Panel klientów dekodera VIN</span></a>
<?php if ($isAdmin): ?><form method="post" class="nk-admin-logout"><input type="hidden" name="csrf" value="<?= a($csrf) ?>"><input type="hidden" name="action" value="logout"><button class="nk-btn nk-btn-ghost" type="submit">Wyloguj</button></form><?php endif; ?>
</div></header>
<main class="nk-shell nk-admin-main">
<?php if (!$configured): ?>
  <section class="nk-card nk-admin-card"><span class="nk-eyebrow">Konfiguracja</span><h1>Panel nie jest skonfigurowany</h1><p>Ustaw w pliku <code>.env</code> zmienną <code>ADMIN_PASSWORD</code> (co najmniej 12 znaków), a następnie odśwież stronę. Wzór znajdziesz w <code>.env.example</code>.</p></section>
<?php elseif (!$isAdmin): ?>
  <section class="nk-card nk-admin-card"><span class="nk-eyebrow">Dostęp chroniony</span><h1>Logowanie właściciela</h1>
  <?php if ($error): ?><p class="nk-alert nk-alert-error" role="alert"><?= a($error) ?></p><?php endif; ?>
  <form method="post" class="nk-form"><input type="hidden" name="csrf" value="<?= a($csrf) ?>"><input type="hidden" name="action" value="login">
  <label>Hasło administratora<input type="password" name="password" required autocomplete="current-password" autofocus></label>
  <button class="nk-btn nk-btn-primary" type="submit">Zaloguj</button></form></section>
<?php else: ?>
  <section class="nk-admin-head">
    <div><span class="nk-eyebrow">Klienci dekodera VIN</span><h1>Zarejestrowane konta</h1><p><?= count($rows) ?> kont · <?= $totalVins ?> sprawdzonych numerów VIN<?= isset($q) && $q !== '' ? ' · filtr: „' . a($q) . '”' : '' ?></p></div>
    <form method="get" class="nk-admin-search" role="search">
      <input type="search" name="q" value="<?= a((string) ($_GET['q'] ?? '')) ?>" placeholder="Szukaj: e-mail, telefon, VIN, model, silnik" data-admin-filter aria-label="Szukaj klientów">
      <button class="nk-btn nk-btn-ghost" type="submit">Szukaj</button>
      <a class="nk-btn nk-btn-primary" href="/admin.php?export=csv<?= isset($q) && $q !== '' ? '&amp;q=' . a(rawurlencode($q)) : '' ?>">Eksport CSV</a>
    </form>
  </section>
  <div class="nk-table-wrap">
    <table class="nk-table" data-admin-table>
      <thead><tr><th>Data</th><th>E-mail</th><th>Telefon</th><th>Sprawdzone VIN</th><th>Model i kod silnika</th></tr></thead>
      <tbody>
      <?php if (!$rows): ?><tr><td colspan="5">Brak kont<?= isset($q) && $q !== '' ? ' pasujących do wyszukiwania' : '' ?>.</td></tr><?php endif; ?>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td data-label="Data"><?= a(substr($r['created'], 0, 16)) ?></td>
          <td data-label="E-mail"><a href="mailto:<?= a($r['email']) ?>"><?= a($r['email']) ?></a></td>
          <td data-label="Telefon"><a href="tel:+48<?= a(preg_replace('/\D/', '', $r['phone']) ?? '') ?>"><?= a($r['phone']) ?></a></td>
          <td data-label="Sprawdzone VIN"><?php if (!$r['vins']): ?><span class="nk-muted">—</span><?php endif; ?><?php foreach ($r['vins'] as $v): ?><code class="nk-vin"><?= a((string) ($v['vin'] ?? '')) ?></code> <?php endforeach; ?></td>
          <td data-label="Model i silnik"><?php foreach ($r['vins'] as $v): ?><div><?= a(trim((string) ($v['model'] ?? '')) ?: 'model nieustalony') ?><?= !empty($v['engine']) ? ' · <strong>' . a((string) $v['engine']) . '</strong>' : '' ?></div><?php endforeach; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <section class="nk-card nk-admin-card nk-admin-catalog" id="katalog">
    <span class="nk-eyebrow">Dekoder VIN — źródło danych</span><h2>Katalog Bawaria Motors</h2>
    <p>Status: <strong><?= $catStatus['ok'] ? 'połączenie działa' : ($catStatus['checked'] ? 'błąd' : 'jeszcze nie sprawdzano') ?></strong><?= !$catStatus['ok'] && $catStatus['message'] !== '' ? ' — ' . a($catStatus['message']) : '' ?><?= $catStatus['checked'] ? ' <span class="nk-muted">(' . a($catStatus['checked']) . ')</span>' : '' ?><br>
    Sesja: <?= $catStatus['cookie_source'] !== '' ? 'ciasteczka z: ' . a($catStatus['cookie_source']) . ($catStatus['cookie_updated'] ? ' · ' . a($catStatus['cookie_updated']) : '') : 'brak zapisanych ciasteczek' ?> ·
    Logowanie automatyczne: <?= $catStatus['has_login'] ? 'tak (BAWARIA_EMAIL/PASSWORD)' : 'nie' ?> ·
    Wyszukiwanie VIN: <?= $catStatus['action_id'] ? 'ustawione w .env' : ($catStatus['action_detected'] !== '' ? 'wykryte automatycznie (' . a($catStatus['action_detected']) . ')' : 'wykrywanie automatyczne') ?></p>
    <?php if ($catMsg !== ''): ?><p class="nk-alert" role="status"><?= a($catMsg) ?></p><?php endif; ?>
    <form method="post" class="nk-form" autocomplete="off"><input type="hidden" name="csrf" value="<?= a($csrf) ?>"><input type="hidden" name="action" value="bawaria_cookie">
      <label>Ciasteczka zalogowanej sesji sklepu (nagłówek Cookie z DevTools → Network)<textarea name="cookie" rows="3" required spellcheck="false" placeholder=".FrogzeeCommerce.Authentication=…; .FrogzeeCommerce.LanguageId=…"></textarea></label>
      <p class="nk-muted">Zapisane ciasteczka nie są tu ponownie wyświetlane. Sklep odświeża je automatycznie; po wylogowaniu w przeglądarce trzeba wkleić nowe.</p>
      <button class="nk-btn nk-btn-primary" type="submit">Zapisz sesję</button></form>
    <form method="post" class="nk-admin-inline"><input type="hidden" name="csrf" value="<?= a($csrf) ?>"><input type="hidden" name="action" value="bawaria_clear"><button class="nk-btn nk-btn-ghost" type="submit">Usuń zapisane ciasteczka</button></form>
    <form method="post" class="nk-admin-inline"><input type="hidden" name="csrf" value="<?= a($csrf) ?>"><input type="hidden" name="action" value="bawaria_test">
      <input type="text" name="vin" maxlength="17" placeholder="Test: 7 ostatnich znaków lub pełny VIN" aria-label="VIN do testu" value="<?= a((string) ($_POST['vin'] ?? '')) ?>">
      <button class="nk-btn nk-btn-ghost" type="submit">Sprawdź w katalogu</button></form>
    <?php if (is_array($catTest)): ?>
      <div class="nk-admin-test">
      <?php if (isset($catTest['choices'])): ?>
        <p>Kilka pojazdów pasuje do tej końcówki:</p><ul><?php foreach ($catTest['choices'] as $c): ?><li><code><?= a($c['label']) ?></code></li><?php endforeach; ?></ul>
      <?php else: ?>
        <dl class="nk-spec"><?php foreach (['vin' => 'VIN', 'region' => 'Region', 'series' => 'Seria', 'type' => 'Typ', 'model' => 'Model', 'body' => 'Nadwozie', 'gearbox' => 'Przekładnia', 'engine_code' => 'Silnik', 'production_date' => 'Data produkcji'] as $k => $l): ?><div><dt><?= a($l) ?></dt><dd><?= a((string) ($catTest[$k] ?? '')) ?: '—' ?></dd></div><?php endforeach; ?></dl>
        <p>Wyposażenie seryjne: <strong><?= count($catTest['standard']) ?></strong> · Opcje SA/FA: <strong><?= count($catTest['sa']) ?></strong> · Płyny: <strong><?= count($catTest['fluids']) ?></strong></p>
        <p class="nk-muted"><?= a(implode(', ', array_map(static fn($r) => $r['code'], array_slice(array_merge($catTest['standard'], $catTest['sa']), 0, 40)))) ?></p>
      <?php endif; ?>
      </div>
    <?php endif; ?>
  </section>
  <p class="nk-muted nk-admin-note">Dane osobowe klientów — przetwarzaj zgodnie z RODO. Eksport CSV (separator „;”, UTF-8) otwiera się poprawnie w Excelu.</p>
  <script>
  (()=>{const i=document.querySelector('[data-admin-filter]'),t=document.querySelector('[data-admin-table] tbody');if(!i||!t)return;
  i.addEventListener('input',()=>{const q=i.value.toLowerCase().trim();t.querySelectorAll('tr').forEach(r=>{r.hidden=q!==''&&!r.textContent.toLowerCase().includes(q);});});})();
  </script>
<?php endif; ?>
</main>
</body>
</html>
