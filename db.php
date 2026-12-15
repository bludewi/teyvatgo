<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$host = '127.0.0.1';
$port = '3306';
$host = 'localhost';
$dbname = 'teyvatgo_db';
$username = 'root';
$password = '';

try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );
} catch (PDOException $e) {
    die("Database connection failed: " . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
}

/**
 * Escape output safely to prevent XSS.
 */
function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/**
 * Reject HTML tags, <script> blocks, and inline JavaScript payloads from user inputs.
 */
function containsDisallowedMarkup(string $value): bool
{
    if (strip_tags($value) !== $value) {
        return true;
    }

    if (preg_match('/<\s*\/?\s*[a-zA-Z!\/]|javascript\s*:|data\s*:|on[a-z]+\s*=/i', $value)) {
        return true;
    }

    return false;
}

/**
 * Require an authenticated user session.
 */
function requireLogin(): void
{
    if (empty($_SESSION['user_id'])) {
        $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'] ?? 'about.php';
        $_SESSION['flash'] = ['type' => 'error', 'text' => 'Please log in first to continue.'];
        header('Location: login.php');
        exit;
    }
}

/**
 * Restrict access strictly to Director accounts.
 */
function requireDirector(): void
{
    requireLogin();

    if (($_SESSION['role'] ?? '') !== 'Director') {
        $_SESSION['flash'] = ['type' => 'error', 'text' => 'Access denied. Director privileges required.'];
        header('Location: about.php');
        exit;
    }
}
?>