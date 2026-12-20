<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: about.php#contact');
    exit;
}

if (!csrf_token_is_valid($_POST['csrf_token'] ?? null)) {
    $_SESSION['flash'] = ['type' => 'error', 'text' => 'Your session expired. Please reload and try again.'];
    header('Location: about.php#contact');
    exit;
}

$firstName = is_string($_POST['first_name'] ?? null) ? trim($_POST['first_name']) : '';
$lastName = is_string($_POST['last_name'] ?? null) ? trim($_POST['last_name']) : '';
$email = is_string($_POST['email'] ?? null) ? strtolower(trim($_POST['email'])) : '';
$subject = is_string($_POST['subject'] ?? null) ? trim($_POST['subject']) : '';
$comments = is_string($_POST['comments'] ?? null) ? trim($_POST['comments']) : '';

$safeText = static function (string $value, int $min, int $max): bool {
    $len = mb_strlen($value);
    return $len >= $min
        && $len <= $max
        && preg_match('/[<>]/', $value) === 0
        && strip_tags($value) === $value;
};

if (
    preg_match("/^[\p{L}\s'-]{2,50}$/u", $firstName) !== 1
    || preg_match("/^[\p{L}\s'-]{2,50}$/u", $lastName) !== 1
    || !filter_var($email, FILTER_VALIDATE_EMAIL)
    || strlen($email) > 100
    || !$safeText($subject, 3, 150)
    || !$safeText($comments, 10, 2000)
) {
    $_SESSION['flash'] = ['type' => 'error', 'text' => 'Please enter valid details.'];
    header('Location: about.php#contact');
    exit;
}

$stmt = $pdo->prepare("
    INSERT INTO inquiries (first_name, last_name, email, subject, comments)
    VALUES (:first_name, :last_name, :email, :subject, :comments)
");
$stmt->execute([
    ':first_name' => $firstName,
    ':last_name' => $lastName,
    ':email' => $email,
    ':subject' => $subject,
    ':comments' => $comments
]);

$_SESSION['flash'] = [
    'type' => 'success',
    'text' => "Thank you, {$firstName}! Your inquiry regarding \"{$subject}\" has been sent to Teyvat Go."
];

header('Location: about.php#contact');
exit;