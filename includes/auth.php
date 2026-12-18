<?php
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}

function customer_is_authenticated(): bool
{
    return isset($_SESSION['user_id'], $_SESSION['role'])
        && $_SESSION['role'] === 'customer';
}

function safe_return_to($destination): string
{
    $allowedDestinations = [
        'about.php',
        'about.php#contact',
        'bookings.php',
        'mondstadt.php',
        'mondstadt.php#book',
        'liyue.php',
        'liyue.php#book',
        'inazuma.php',
        'inazuma.php#book',
        'sumeru.php',
        'sumeru.php#book',
        'fontaine.php',
        'fontaine.php#book',
        'natlan.php',
        'natlan.php#book',
        'snezhnaya.php',
        'snezhnaya.php#book'
    ];

    if (is_string($destination) && in_array($destination, $allowedDestinations, true)) {
        return $destination;
    }

    $packageCodes = 'MOND-01|LIYUE-02|INAZ-03|SUME-04|FONT-05|NATL-06|SNEZ-07';
    if (
        is_string($destination) &&
        preg_match('/^booking-journey\.php\?package=(' . $packageCodes . ')&step=review$/D', $destination) === 1
    ) {
        return $destination;
    }

    return 'about.php';
}

function booking_return_to(string $packageCode): string
{
    $packagePages = [
        'MOND-01' => 'mondstadt.php#book',
        'LIYUE-02' => 'liyue.php#book',
        'INAZ-03' => 'inazuma.php#book',
        'SUME-04' => 'sumeru.php#book',
        'FONT-05' => 'fontaine.php#book',
        'NATL-06' => 'natlan.php#book',
        'SNEZ-07' => 'snezhnaya.php#book'
    ];

    return $packagePages[$packageCode] ?? 'about.php';
}

function require_customer(string $returnTo = 'about.php'): void
{
    if (!customer_is_authenticated()) {
        header('Location: login.php?return_to=' . rawurlencode(safe_return_to($returnTo)));
        exit;
    }
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrf_token_is_valid($token): bool
{
    return is_string($token)
        && isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

function start_customer_session(array $user): void
{
    $bookingDrafts = is_array($_SESSION['booking_drafts'] ?? null)
        ? $_SESSION['booking_drafts']
        : [];
    session_regenerate_id(true);
    $_SESSION = [];
    if ($bookingDrafts !== []) {
        $_SESSION['booking_drafts'] = $bookingDrafts;
    }
    $_SESSION['user_id'] = (int)$user['user_id'];
    $_SESSION['full_name'] = $user['full_name'];
    $_SESSION['role'] = 'customer';
}
