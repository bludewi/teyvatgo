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

function director_is_authenticated(): bool
{
    return isset($_SESSION['user_id'], $_SESSION['role'])
        && in_array($_SESSION['role'], ['Director', 'Staff'], true);
}

function current_assigned_nation(): ?string
{
    if (($_SESSION['role'] ?? '') !== 'Staff') {
        return null; // Director sees all nations
    }

    $nation = trim((string)($_SESSION['assigned_nation'] ?? ''));
    return ($nation === '' || $nation === 'All Nations') ? null : $nation;
}

function safe_return_to($destination): string
{
    if (!is_string($destination)) {
        return 'about.php';
    }

    $allowedDestinations = [
        'about.php',
        'about.php#contact',
        'bookings.php',
        'profile.php',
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

    if (in_array($destination, $allowedDestinations, true)) {
        return $destination;
    }

    if (preg_match('/^booking-journey\.php\?package=[A-Z0-9][A-Z0-9-]{1,19}(?:&step=(trip|travelers|review))?\z/', $destination) === 1) {
        return $destination;
    }

    if (preg_match('/^booking-confirmation\.php\?reference=TGV-\d{8}-[A-F0-9]{10}\z/', $destination) === 1) {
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
        if (director_is_authenticated()) {
            http_response_code(403);
            exit('Access denied.');
        }

        header('Location: login.php?return_to=' . rawurlencode(safe_return_to($returnTo)));
        exit;
    }
}

function require_director(): void
{
    if (!director_is_authenticated()) {
        if (customer_is_authenticated()) {
            http_response_code(403);
            exit('Access denied.');
        }

        header('Location: login.php?role=director');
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
    start_role_session($user, 'customer');
}

function start_role_session(array $user, string $role): void
{
    if (!in_array($role, ['customer', 'Director', 'Staff'], true)) {
        throw new InvalidArgumentException('Unsupported account role.');
    }

    $pendingDrafts = $_SESSION['booking_drafts'] ?? null;

    session_regenerate_id(true);
    $_SESSION = [];
    $_SESSION['user_id'] = (int)$user['user_id'];
    $_SESSION['full_name'] = $user['full_name'];
    $_SESSION['role'] = $role;
    $_SESSION['assigned_nation'] = $user['assigned_nation'] ?? 'All Nations';

    if ($role === 'customer' && is_array($pendingDrafts)) {
        $_SESSION['booking_drafts'] = $pendingDrafts;
    }
}