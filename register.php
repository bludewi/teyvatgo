<?php
require_once 'db.php';
require_once 'includes/auth.php';

$returnTo = safe_return_to($_POST['return_to'] ?? $_GET['return_to'] ?? 'about.php');
$error = '';
$firstName = '';
$lastName = '';
$email = '';

if (customer_is_authenticated()) {
    header('Location: ' . $returnTo);
    exit;
}

if (director_is_authenticated()) {
    header('Location: director-dashboard.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $firstName = is_string($_POST['first_name'] ?? null) ? trim($_POST['first_name']) : '';
    $lastName = is_string($_POST['last_name'] ?? null) ? trim($_POST['last_name']) : '';
    $email = is_string($_POST['email'] ?? null) ? strtolower(trim($_POST['email'])) : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $confirmPassword = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';

    if (!csrf_token_is_valid($_POST['csrf_token'] ?? null)) {
        $error = 'Your session expired. Please try again.';
    } elseif (preg_match("/^[\p{L}\s'-]{2,50}$/u", $firstName) !== 1) {
        $error = 'Enter a valid first name (2–50 letters, spaces, apostrophes, or hyphens).';
    } elseif (preg_match("/^[\p{L}\s'-]{2,50}$/u", $lastName) !== 1) {
        $error = 'Enter a valid last name (2–50 letters, spaces, apostrophes, or hyphens).';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
        $error = 'Enter a valid email address.';
    } elseif (strlen($password) < 8 || strlen($password) > 72) {
        $error = 'Use a password between 8 and 72 characters.';
    } elseif ($password !== $confirmPassword) {
        $error = 'Passwords do not match.';
    } else {
        $fullName = trim($firstName . ' ' . $lastName);

        $emailCheck = $pdo->prepare("SELECT user_id FROM users WHERE email = :email LIMIT 1");
        $emailCheck->execute([':email' => $email]);
        if ($emailCheck->fetch()) {
            $error = 'Email is already registered';
        } else {
            $stmt = $pdo->prepare("
                INSERT INTO users (full_name, first_name, last_name, email, password_hash, role)
                VALUES (:full_name, :first_name, :last_name, :email, :password_hash, 'customer')
            ");

            try {
                $stmt->execute([
                    ':full_name' => $fullName,
                    ':first_name' => $firstName,
                    ':last_name' => $lastName,
                    ':email' => $email,
                    ':password_hash' => password_hash($password, PASSWORD_DEFAULT)
                ]);

                start_customer_session([
                    'user_id' => (int)$pdo->lastInsertId(),
                    'full_name' => $fullName
                ]);
                $_SESSION['welcome_message'] = 'Welcome to Teyvat Go, ' . $fullName . '!';
                header('Location: ' . $returnTo);
                exit;
            } catch (PDOException $exception) {
                if ((int)($exception->errorInfo[1] ?? 0) === 1062) {
                    $error = 'Email is already registered';
                } else {
                    throw $exception;
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Create Customer Account | Teyvat Go</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Fredoka:wght@700&family=Freeman&family=Inter:wght@500;600;700;800&family=Roboto+Slab:wght@900&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
</head>
<body>
  <?php $navbarHideAuth = true; ?>
  <div class="header-wrapper"><?php require 'includes/navbar.php'; ?></div>
  <div class="register-back-link">
    <a href="mondstadt.php" aria-label="Back to Teyvat Go home" title="Back to Teyvat Go home">
      <img src="images/akar-icons--arrow-left.svg" alt="">
    </a>
  </div>
  <main class="register-page">
    <section class="register-panel" aria-labelledby="register-heading">
    <h1 id="register-heading">Create Account</h1>
    <p class="register-intro">Create your account to manage your bookings and explore your next adventure.</p>
    <?php if ($error !== ''): ?>
      <p class="register-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
    <?php endif; ?>
    <form method="POST" action="register.php">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
      <input type="hidden" name="return_to" value="<?= htmlspecialchars($returnTo, ENT_QUOTES, 'UTF-8') ?>">
      <div class="register-field">
        <label for="first-name">First name</label>
        <input id="first-name" name="first_name" type="text" maxlength="50" autocomplete="given-name" value="<?= htmlspecialchars($firstName, ENT_QUOTES, 'UTF-8') ?>" required>
      </div>
      <div class="register-field">
        <label for="last-name">Last name</label>
        <input id="last-name" name="last_name" type="text" maxlength="50" autocomplete="family-name" value="<?= htmlspecialchars($lastName, ENT_QUOTES, 'UTF-8') ?>" required>
      </div>
      <div class="register-field">
        <label for="email">Email</label>
        <input id="email" name="email" type="email" maxlength="100" autocomplete="email" value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>" required>
      </div>
      <div class="register-field">
        <label for="password">Password</label>
        <input id="password" name="password" type="password" minlength="8" maxlength="72" autocomplete="new-password" required>
      </div>
      <div class="register-field">
        <label for="confirm-password">Confirm password</label>
        <input id="confirm-password" name="confirm_password" type="password" minlength="8" maxlength="72" autocomplete="new-password" required>
      </div>
      <button class="register-submit" type="submit">Create Account</button>
    </form>
    <p class="register-login-link">Already have an account? <a href="login.php?return_to=<?= rawurlencode($returnTo) ?>">Login.</a></p>
    </section>
  </main>
</body>
</html>