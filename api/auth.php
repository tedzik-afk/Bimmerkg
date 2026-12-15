<?php
/**
 * BIMMERKINGZ — konta klientów dekodera VIN: rejestracja, logowanie, wylogowanie, status sesji.
 * Dane: api/data/users.json (hasła wyłącznie jako password_hash).
 */
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

bk_session_start();
$action = (string) ($_GET['action'] ?? '');

if ($action === 'me') {
    $user = bk_current_user();
    bk_json(['ok' => true, 'csrf' => bk_csrf_token(), 'user' => $user ? bk_public_user($user) : null]);
}

bk_require_post();
bk_require_csrf();
$in = bk_input();

if ($action === 'logout') {
    unset($_SESSION['bk_user']);
    session_regenerate_id(true);
    bk_json(['ok' => true, 'csrf' => bk_csrf_token(), 'user' => null]);
}

$email = strtolower(trim((string) ($in['email'] ?? '')));
$password = (string) ($in['password'] ?? '');

if ($action === 'register') {
    $phoneDigits = preg_replace('/\D/', '', (string) ($in['phone'] ?? '')) ?? '';
    if (strlen($phoneDigits) === 11 && str_starts_with($phoneDigits, '48')) {
        $phoneDigits = substr($phoneDigits, 2);
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 160) {
        bk_json(['ok' => false, 'error' => 'Podaj poprawny adres e-mail.'], 422);
    }
    if (strlen($phoneDigits) !== 9) {
        bk_json(['ok' => false, 'error' => 'Podaj 9-cyfrowy numer telefonu.'], 422);
    }
    if (strlen($password) < 8 || strlen($password) > 200) {
        bk_json(['ok' => false, 'error' => 'Hasło musi mieć co najmniej 8 znaków.'], 422);
    }
    if (empty($in['consent'])) {
        bk_json(['ok' => false, 'error' => 'Zaakceptuj informację o przetwarzaniu danych.'], 422);
    }
    if (!bk_throttle_hit('register:' . bk_client_ip(), 5, 3600)) {
        bk_json(['ok' => false, 'error' => 'Zbyt wiele rejestracji z tego adresu. Spróbuj później.'], 429);
    }
    $phone = substr($phoneDigits, 0, 3) . ' ' . substr($phoneDigits, 3, 3) . ' ' . substr($phoneDigits, 6, 3);
    $id = hash('sha256', $email);
    try {
        $created = bk_json_store(bk_users_file(), function (array &$users) use ($id, $email, $phone, $password): bool {
            if (isset($users[$id])) {
                return false;
            }
            $users[$id] = [
                'email' => $email,
                'phone' => $phone,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'created' => date('Y-m-d H:i:s'),
                'consent' => date('Y-m-d H:i:s'),
                'vins' => [],
            ];
            return true;
        });
    } catch (Throwable) {
        bk_json(['ok' => false, 'error' => 'Nie udało się zapisać konta. Spróbuj ponownie później.'], 500);
    }
    if (!$created) {
        bk_json(['ok' => false, 'error' => 'Konto z tym adresem e-mail już istnieje. Zaloguj się.'], 409);
    }
    session_regenerate_id(true);
    $_SESSION['bk_user'] = $id;
    $user = bk_current_user();
    bk_json(['ok' => true, 'csrf' => bk_csrf_token(), 'user' => $user ? bk_public_user($user) : null]);
}

if ($action === 'login') {
    if (!bk_throttle_hit('login:' . bk_client_ip(), 10, 900)) {
        bk_json(['ok' => false, 'error' => 'Zbyt wiele prób logowania. Odczekaj 15 minut.'], 429);
    }
    $id = hash('sha256', $email);
    $users = bk_json_read(bk_users_file());
    $hash = (string) ($users[$id]['password_hash'] ?? '');
    // Weryfikacja także dla nieistniejącego konta, aby czas odpowiedzi nie zdradzał adresów.
    $valid = password_verify($password, $hash !== '' ? $hash : '$2y$10$abcdefghijklmnopqrstuuJqk6Z5sFzWQxP9F3PzF5p1Qbc8xYbcS');
    if (!$valid || $hash === '') {
        usleep(400000);
        bk_json(['ok' => false, 'error' => 'Nieprawidłowy e-mail lub hasło.'], 401);
    }
    if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
        bk_json_store(bk_users_file(), function (array &$all) use ($id, $password): void {
            $all[$id]['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
        });
    }
    session_regenerate_id(true);
    $_SESSION['bk_user'] = $id;
    $user = bk_current_user();
    bk_json(['ok' => true, 'csrf' => bk_csrf_token(), 'user' => $user ? bk_public_user($user) : null]);
}

bk_json(['ok' => false, 'error' => 'Nieznana akcja.'], 400);
