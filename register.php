<?php
require_once 'db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name        = trim($_POST['full_name'] ?? '');
    $email            = trim($_POST['email'] ?? '');
    $phone            = trim($_POST['phone'] ?? '');
    $complete_address = trim($_POST['complete_address'] ?? '');
    $password         = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if (
        containsDisallowedMarkup($full_name) ||
        containsDisallowedMarkup($email) ||
        containsDisallowedMarkup($phone) ||
        containsDisallowedMarkup($complete_address) ||
        !preg_match("/^[A-Za-zÀ-ÿ\s'.-]{2,100}$/", $full_name) ||
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        !preg_match("/^09\d{8,9}$/", $phone) ||
        mb_strlen($complete_address) < 5 ||
        mb_strlen($password) < 6 ||
        $password !== $confirm_password
    ) {
        $_SESSION['flash'] = ['type' => 'error', 'text' => 'Check all fields (valid 09XXXXXXXXX phone, 6+ char matching password, no HTML/scripts).'];
        header('Location: register.php');
        exit;
    }

    $checkStmt = $pdo->prepare("SELECT user_id FROM users WHERE email = :email LIMIT 1");
    $checkStmt->execute([':email' => $email]);
    if ($checkStmt->fetch()) {
        $_SESSION['flash'] = ['type' => 'error', 'text' => 'Email is already registered.'];
        header('Location: register.php');
        exit;
    }

    $insertStmt = $pdo->prepare("
        INSERT INTO users (full_name, email, phone, complete_address, password_hash, role, assigned_nation)
        VALUES (:full_name, :email, :phone, :complete_address, :password_hash, 'Customer', 'All Nations')
    ");
    $insertStmt->execute([
        ':full_name'        => $full_name,
        ':email'            => $email,
        ':phone'            => $phone,
        ':complete_address' => $complete_address,
        ':password_hash'    => password_hash($password, PASSWORD_DEFAULT)
    ]);

    $_SESSION['flash'] = ['type' => 'success', 'text' => 'Account created! Please log in.'];
    header('Location: login.php');
    exit;
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Create an Account | Teyvat Go</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Fredoka:wght@700&family=Freeman&family=Inter:wght@500;600;700;800&family=Roboto+Slab:wght@900&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="header-wrapper">
      <header class="navbar">
        <a href="about.php" class="logo">
          <svg class="brand-icon" viewBox="0 0 44 30" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
            <defs>
              <linearGradient id="forward-icon" x1="0" y1="0" x2="0" y2="30" gradientUnits="userSpaceOnUse">
                <stop offset="0%" stop-color="#83aae8" />
                <stop offset="100%" stop-color="#0d3b73" />
              </linearGradient>
            </defs>
            <path d="M2 4.5C2 2.6 4.1 1.5 5.7 2.5L22.5 13C24 13.9 24 16.1 22.5 17L5.7 27.5C4.1 28.5 2 27.4 2 25.5V4.5Z" fill="url(#forward-icon)" />
            <path d="M18 4.5C18 2.6 20.1 1.5 21.7 2.5L38.5 13C40 13.9 40 16.1 38.5 17L21.7 27.5C20.1 28.5 18 27.4 18 25.5V4.5Z" fill="url(#forward-icon)" />
          </svg>
          <span class="brand-text">teyvat<span class="brand-highlight">go</span></span>
        </a>

        <nav class="nav-links">
          <details class="destination-menu">
            <summary>DESTINATIONS</summary>
            <div class="destination-dropdown">
              <a href="mondstadt.php">MONDSTADT</a>
              <a href="liyue.php">LIYUE</a>
              <a href="inazuma.php">INAZUMA</a>
              <a href="sumeru.php">SUMERU</a>
              <a href="fontaine.php">FONTAINE</a>
              <a href="natlan.php">NATLAN</a>
              <a href="snezhnaya.php">SNEZHNAYA</a>
            </div>
          </details>

          <a href="about.php">ABOUT US</a>
          <a href="bookings.php">MY BOOKINGS</a>
          <a href="about.php#contact" class="btn-contact">CONTACT</a>

          <details class="profile-menu">
            <summary aria-label="Profile menu">
              <svg class="profile-avatar-icon" viewBox="0 0 36 36" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                <circle cx="18" cy="18" r="16" stroke="currentColor" stroke-width="2.6" />
                <circle cx="18" cy="13.5" r="5" fill="currentColor" />
                <path d="M8.5 29.2C10.6 25.4 14.1 23.5 18 23.5C21.9 23.5 25.4 25.4 27.5 29.2C24.9 31.8 21.6 33.4 18 33.4C14.4 33.4 11.1 31.8 8.5 29.2Z" fill="currentColor" />
              </svg>
              <span class="profile-name">
                <?= !empty($_SESSION['user_id']) ? e($_SESSION['full_name'] ?? 'Traveler') : 'Guest' ?>
              </span>
            </summary>

            <div class="profile-dropdown">
              <?php if (!empty($_SESSION['user_id'])): ?>
                <?php if (($_SESSION['role'] ?? '') === 'Director'): ?>
                  <a href="director.php">DIRECTOR CONSOLE</a>
                <?php endif; ?>
                <a href="logout.php" class="profile-logout-link">LOGOUT</a>
              <?php else: ?>
                <a href="login.php">LOGIN</a>
                <a href="register.php">SIGN UP</a>
              <?php endif; ?>
            </div>
          </details>
        </nav>
      </header>
    </div>
  <main class="auth-wrapper">
    <div class="auth-box">
      <h1 class="auth-title">Create an Account</h1>
      <p class="auth-subtitle">Sign up to book expeditions across all seven nations of Teyvat.</p>
      <?php if ($flash): ?><div class="auth-flash error"><?= e($flash['text']) ?></div><?php endif; ?>
      <form class="auth-form" action="register.php" method="POST">
        <div class="auth-field"><label for="reg-name">Full Name*</label><input type="text" id="reg-name" name="full_name" placeholder="Full Name" required></div>
        <div class="auth-field"><label for="reg-email">Email*</label><input type="email" id="reg-email" name="email" placeholder="Email" required></div>
        <div class="auth-field"><label for="reg-phone">Contact Number*</label><input type="tel" id="reg-phone" name="phone" placeholder="Number" required></div>
        <div class="auth-field"><label for="reg-addr">Complete Address*</label><input type="text" id="reg-addr" name="complete_address" placeholder="Complete Address" required></div>
        <div class="auth-field"><label for="reg-pass">Password*</label><input type="password" id="reg-pass" name="password" minlength="6" placeholder="Password" required></div>
        <div class="auth-field"><label for="reg-conf">Confirm Password*</label><input type="password" id="reg-conf" name="confirm_password" minlength="6" placeholder="Confirm Password" required></div>
        <div class="auth-actions">
          <button type="submit" class="btn-auth-submit">Create Account</button>
          <p class="auth-switch">Already have an account? <a href="login.php">Log in here.</a></p>
        </div>
      </form>
    </div>
  </main>
</body>
</html>