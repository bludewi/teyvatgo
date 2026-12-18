<?php
require_once 'db.php';
require_once 'includes/auth.php';

$isDirectorLogin = ($_POST['login_mode'] ?? $_GET['role'] ?? '') === 'director';
$returnTo = safe_return_to($_POST['return_to'] ?? $_GET['return_to'] ?? 'about.php');
$error = '';

if (customer_is_authenticated()) {
    header('Location: ' . $returnTo);
    exit;
}

if (director_is_authenticated()) {
    header('Location: director-dashboard.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_token_is_valid($_POST['csrf_token'] ?? null)) {
        $error = 'Your session expired. Please try again.';
    } else {
        $email = strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
            $error = 'Enter a valid email address and password.';
        } else {
            $stmt = $pdo->prepare("
                SELECT user_id, full_name, password_hash, role
                FROM users
                WHERE email = :email AND role IN ('customer', 'Director')
                LIMIT 1
            ");
            $stmt->execute([':email' => $email]);
            $user = $stmt->fetch();

            if (!$user || !password_verify($password, $user['password_hash'])) {
                $error = 'Email or password is incorrect.';
            } elseif ($isDirectorLogin && $user['role'] !== 'Director') {
                $error = 'This sign-in is for Director accounts.';
            } else {
                start_role_session($user, $user['role']);
                $_SESSION['welcome_message'] = 'Welcome back, ' . $user['full_name'] . '!';
                header('Location: ' . ($user['role'] === 'Director' ? 'director-dashboard.php' : $returnTo));
                exit;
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
  <title><?= $isDirectorLogin ? 'Director Login' : 'Login' ?> | Teyvat Go</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Fredoka:wght@700&family=Freeman&family=Inter:wght@500;600;700;800&family=Roboto+Slab:wght@900&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="style.css">
  <style>
    .login-page {
      min-height: calc(100vh - 7rem);
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 2rem 1.5rem;
      background: var(--color-white);
      color: #111;
      font-family: 'Inter', system-ui, sans-serif;
    }

    .login-panel {
      width: 100%;
      max-width: 32.25rem;
      transform: translateY(-1rem);
    }

    .login-back-link {
      display: flex;
      align-items: center;
      min-height: 3rem;
      padding: 0 2.5rem;
    }

    .login-back-link img {
      display: block;
      width: 1.5rem;
      height: 1.5rem;
    }

    .login-panel h1 {
      margin: 0;
      color: var(--color-primary);
      font-family: 'Inter', system-ui, sans-serif;
      font-size: 1.875rem;
      font-weight: 700;
      line-height: 1.25;
      text-align: center;
    }

    .login-intro {
      margin: 0.75rem 0 2.4rem;
      font-size: 1rem;
      line-height: 1.3;
      text-align: center;
    }

    .login-error,
    .login-status {
      margin: 0 0 1.25rem;
      font-size: 0.775rem;
      text-align: center;
    }

    .login-error {
      color: #8a1111;
    }

    .login-field {
      margin-bottom: 1.15rem;
    }

    .login-field label {
      display: block;
      margin-bottom: 0.45rem;
      font-size: 1rem;
      font-weight: 500;
    }

    .login-field input {
      display: block;
      width: 100%;
      height: 2.625rem;
      padding: 0 0.65rem;
      border: 1px solid #888;
      border-radius: 0;
      background: var(--color-white);
      color: #111;
      font: inherit;
    }

    .login-field input:focus-visible {
      outline: 2px solid var(--color-primary);
      outline-offset: 2px;
    }

    .login-submit {
      display: block;
      min-width: 8.25rem;
      min-height: 2.625rem;
      margin: 3rem auto 0;
      padding: 0.5rem 1.5rem;
      border: 0;
      background: var(--color-primary);
      color: var(--color-white);
      font: inherit;
      font-size: 1rem;
      cursor: pointer;
    }

    .login-submit:hover {
      background: var(--color-primary-hover);
    }

    .login-register-link {
      margin: 0.75rem 0 0;
      font-size: 0.75rem;
      text-align: center;
    }

    .login-register-link a {
      color: var(--color-primary);
      text-decoration: none;
    }

    .login-register-link a:hover {
      text-decoration: underline;
    }

    @media (max-width: 36rem) {
      .login-page {
        padding: 2rem 1.25rem;
      }

      .login-intro {
        font-size: 1rem;
      }
    }
  </style>
</head>
<body>
  <?php $navbarBrandOnly = true; ?>
  <div class="header-wrapper"><?php require 'includes/navbar.php'; ?></div>
  <div class="login-back-link">
    <a href="mondstadt.php" aria-label="Back to Teyvat Go home" title="Back to Teyvat Go home">
      <img src="images/akar-icons--arrow-left.svg" alt="">
    </a>
  </div>
  <main class="login-page">
    <section class="login-panel" aria-labelledby="login-heading">
    <h1 id="login-heading"><?= $isDirectorLogin ? 'Director Login' : 'Login' ?></h1>
    <p class="login-intro">
      <?= $isDirectorLogin
        ? 'Sign in with your Director account to access the management portal.'
        : 'Welcome back! Log in to continue to your Teyvat Go account.' ?>
    </p>
    <?php if ($error !== ''): ?>
      <p class="login-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
    <?php endif; ?>
    <?php if (isset($_GET['logged_out'])): ?>
      <p class="login-status" role="status">You have been signed out.</p>
    <?php endif; ?>
    <form method="POST" action="<?= $isDirectorLogin ? 'login.php?role=director' : 'login.php' ?>">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
      <input type="hidden" name="return_to" value="<?= htmlspecialchars($returnTo, ENT_QUOTES, 'UTF-8') ?>">
      <input type="hidden" name="login_mode" value="<?= $isDirectorLogin ? 'director' : 'shared' ?>">
      <div class="login-field">
        <label for="email">Email</label>
        <input id="email" name="email" type="email" maxlength="100" autocomplete="email" required>
      </div>
      <div class="login-field">
        <label for="password">Password</label>
        <input id="password" name="password" type="password" autocomplete="current-password" required>
      </div>
      <button class="login-submit" type="submit"><?= $isDirectorLogin ? 'Director Login' : 'Login' ?></button>
    </form>
    <?php if ($isDirectorLogin): ?>
      <p class="login-register-link">Customer? <a href="login.php">Use the customer login.</a></p>
    <?php else: ?>
      <p class="login-register-link">Are you new to Teyvat Go? <a href="register.php?return_to=<?= rawurlencode($returnTo) ?>">Create an account.</a></p>
      <p class="login-register-link">Director? <a href="login.php?role=director">Sign in to the management portal.</a></p>
    <?php endif; ?>
    </section>
  </main>
</body>
</html>
