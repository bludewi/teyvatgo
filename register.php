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
    $firstName = trim($_POST['first_name'] ?? '');
    $lastName = trim($_POST['last_name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if (!csrf_token_is_valid($_POST['csrf_token'] ?? null)) {
        $error = 'Your session expired. Please try again.';
    } elseif (mb_strlen($firstName) < 2 || mb_strlen($firstName) > 50) {
        $error = 'Enter a first name between 2 and 50 characters.';
    } elseif (mb_strlen($lastName) < 2 || mb_strlen($lastName) > 50) {
        $error = 'Enter a last name between 2 and 50 characters.';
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
                INSERT INTO users (full_name, email, password_hash, role)
                VALUES (:full_name, :email, :password_hash, 'customer')
            ");

            try {
                $stmt->execute([
                    ':full_name' => $fullName,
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
  <link rel="stylesheet" href="style.css">
  <style>
    .register-page {
      min-height: calc(100vh - 7rem);
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 2rem 1.5rem;
      background: var(--color-white);
      color: #111;
      font-family: 'Inter', system-ui, sans-serif;
    }

    .register-panel {
      width: 100%;
      max-width: 32.25rem;
      transform: translateY(-1rem);
    }

    .register-back-link {
      display: flex;
      align-items: center;
      min-height: 3rem;
      padding: 0 2.5rem;
    }

    .register-back-link img {
      display: block;
      width: 1.5rem;
      height: 1.5rem;
    }

    .register-panel h1 {
      margin: 0;
      color: var(--color-primary);
      font-family: 'Inter', system-ui, sans-serif;
      font-size: 1.875rem;
      font-weight: 700;
      line-height: 1.25;
      text-align: center;
    }

    .register-intro {
      margin: 0.75rem 0 2.4rem;
      font-size: 1rem;
      line-height: 1.3;
      text-align: center;
    }

    .register-error {
      margin: 0 0 1.25rem;
      color: #8a1111;
      font-size: 0.775rem;
      text-align: center;
    }

    .register-field {
      margin-bottom: 1.15rem;
    }

    .register-field label {
      display: block;
      margin-bottom: 0.45rem;
      font-size: 1rem;
      font-weight: 500;
    }

    .register-field input {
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

    .register-field input:focus-visible {
      outline: 2px solid var(--color-primary);
      outline-offset: 2px;
    }

    .register-submit {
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

    .register-submit:hover {
      background: var(--color-primary-hover);
    }

    .register-login-link {
      margin: 0.75rem 0 0;
      font-size: 0.75rem;
      text-align: center;
    }

    .register-login-link a {
      color: var(--color-primary);
      text-decoration: none;
    }

    .register-login-link a:hover {
      text-decoration: underline;
    }

    @media (max-width: 36rem) {
      .register-page {
        padding: 2rem 1.25rem;
      }

      .register-intro {
        font-size: 1rem;
      }
    }
  </style>
</head>
<body>
  <?php $navbarBrandOnly = true; ?>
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
