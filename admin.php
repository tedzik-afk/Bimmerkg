<?php
/**
 * BIMMERKINGZ — panel klientów dekodera VIN (/admin.php).
 * Dostęp: hasło ADMIN_PASSWORD z pliku .env. Lista kont, sprawdzone numery VIN, wyszukiwarka i eksport CSV.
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
  <p class="nk-muted nk-admin-note">Dane osobowe klientów — przetwarzaj zgodnie z RODO. Eksport CSV (separator „;”, UTF-8) otwiera się poprawnie w Excelu.</p>
  <script>
  (()=>{const i=document.querySelector('[data-admin-filter]'),t=document.querySelector('[data-admin-table] tbody');if(!i||!t)return;
  i.addEventListener('input',()=>{const q=i.value.toLowerCase().trim();t.querySelectorAll('tr').forEach(r=>{r.hidden=q!==''&&!r.textContent.toLowerCase().includes(q);});});})();
  </script>
<?php endif; ?>
</main>
</body>
</html>
