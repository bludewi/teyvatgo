<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/auth.php';
require_customer('profile.php');

$customerId = (int)$_SESSION['user_id'];

$userStmt = $pdo->prepare("
    SELECT user_id, full_name, first_name, last_name, email, phone, address
    FROM users
    WHERE user_id = :user_id AND role = 'customer'
    LIMIT 1
");
$userStmt->execute([':user_id' => $customerId]);
$user = $userStmt->fetch();

if (!$user) {
    http_response_code(404);
    exit('Account not found.');
}

// Pre-split legacy accounts that only stored full_name
$firstName = trim((string)($user['first_name'] ?? ''));
$lastName = trim((string)($user['last_name'] ?? ''));
if ($firstName === '' && $lastName === '') {
    $fullName = trim((string)$user['full_name']);
    $lastSpace = strrpos($fullName, ' ');
    if ($lastSpace !== false) {
        $firstName = trim(substr($fullName, 0, $lastSpace));
        $lastName = trim(substr($fullName, $lastSpace + 1));
    } else {
        $firstName = $fullName;
        $lastName = '';
    }
}
$phone = trim((string)($user['phone'] ?? ''));
$address = trim((string)($user['address'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';

    if (!csrf_token_is_valid($_POST['csrf_token'] ?? null)) {
        $_SESSION['flash'] = ['type' => 'error', 'text' => 'Your session expired. Please try again.'];
    } elseif ($action === 'update_profile') {
        $firstNameInput = is_string($_POST['first_name'] ?? null) ? trim($_POST['first_name']) : '';
        $lastNameInput = is_string($_POST['last_name'] ?? null) ? trim($_POST['last_name']) : '';
        $phoneInput = is_string($_POST['phone'] ?? null) ? trim($_POST['phone']) : '';
        $addressInput = is_string($_POST['address'] ?? null) ? trim($_POST['address']) : '';

        $errors = [];
        if (preg_match("/^[\p{L}\s'-]{2,50}$/u", $firstNameInput) !== 1) {
            $errors[] = 'First name must be 2–50 letters, spaces, apostrophes, or hyphens.';
        }
        if (preg_match("/^[\p{L}\s'-]{2,50}$/u", $lastNameInput) !== 1) {
            $errors[] = 'Last name must be 2–50 letters, spaces, apostrophes, or hyphens.';
        }
        if ($phoneInput !== '' && preg_match('/^09\d{8,9}$/', $phoneInput) !== 1) {
            $errors[] = 'Phone number must be a valid Philippine mobile number (09XXXXXXXXX).';
        }
        if ($addressInput !== '' && (
            mb_strlen($addressInput) > 255
            || preg_match('/[<>]/', $addressInput) === 1
            || preg_match('/[\x00-\x1F\x7F]/', $addressInput) === 1
            || strip_tags($addressInput) !== $addressInput
        )) {
            $errors[] = 'Address must be 255 characters or fewer and cannot contain HTML or angle brackets.';
        }

        if ($errors !== []) {
            $_SESSION['flash'] = ['type' => 'error', 'text' => implode(' ', $errors)];
        } else {
            $updatedFullName = trim($firstNameInput . ' ' . $lastNameInput);
            $updateStmt = $pdo->prepare("
                UPDATE users
                SET full_name = :full_name,
                    first_name = :first_name,
                    last_name = :last_name,
                    phone = :phone,
                    address = :address
                WHERE user_id = :user_id AND role = 'customer'
            ");
            $updateStmt->execute([
                ':full_name' => $updatedFullName,
                ':first_name' => $firstNameInput,
                ':last_name' => $lastNameInput,
                ':phone' => $phoneInput !== '' ? $phoneInput : null,
                ':address' => $addressInput !== '' ? $addressInput : null,
                ':user_id' => $customerId
            ]);

            // Adjust this key if includes/auth.php stores display name under a different session key
            $_SESSION['full_name'] = $updatedFullName;
            $_SESSION['flash'] = ['type' => 'success', 'text' => 'Profile updated. Future bookings will auto-fill your saved details.'];
        }
    } elseif ($action === 'change_password') {
        $currentPassword = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
        $newPassword = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
        $confirmPassword = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';

        $hashStmt = $pdo->prepare("SELECT password_hash FROM users WHERE user_id = :user_id AND role = 'customer' LIMIT 1");
        $hashStmt->execute([':user_id' => $customerId]);
        $currentHash = $hashStmt->fetchColumn();

        if (!$currentHash || !password_verify($currentPassword, (string)$currentHash)) {
            $_SESSION['flash'] = ['type' => 'error', 'text' => 'Your current password is incorrect.'];
        } elseif (strlen($newPassword) < 8 || strlen($newPassword) > 72) {
            $_SESSION['flash'] = ['type' => 'error', 'text' => 'New password must be between 8 and 72 characters.'];
        } elseif ($newPassword !== $confirmPassword) {
            $_SESSION['flash'] = ['type' => 'error', 'text' => 'New passwords do not match.'];
        } else {
            $pwStmt = $pdo->prepare("UPDATE users SET password_hash = :password_hash WHERE user_id = :user_id AND role = 'customer'");
            $pwStmt->execute([
                ':password_hash' => password_hash($newPassword, PASSWORD_DEFAULT),
                ':user_id' => $customerId
            ]);
            $_SESSION['flash'] = ['type' => 'success', 'text' => 'Password updated successfully.'];
        }
    } else {
        $_SESSION['flash'] = ['type' => 'error', 'text' => 'Invalid profile action.'];
    }

    header('Location: profile.php');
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
  <title>My Profile | Teyvat Go</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Fredoka:wght@700&family=Inter:wght@500;600;700;800&family=Roboto+Slab:wght@900&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
  <style>
    .profile-page {
      min-height: calc(100vh - 5rem);
      padding: 2.5rem clamp(1.25rem, 4vw, 3rem) 4rem;
      background: var(--color-white);
      color: #111;
      font-family: 'Inter', system-ui, sans-serif;
    }
    .profile-container {
      max-width: 48rem;
      margin: 0 auto;
    }
    .profile-title {
      margin: 0 0 0.45rem;
      color: var(--color-primary);
      font-family: 'Fredoka', sans-serif;
      font-size: clamp(1.8rem, 3vw, 2.3rem);
    }
    .profile-subtitle {
      margin: 0 0 1.75rem;
      color: #475569;
    }
    .profile-card {
      background: #f2f4f8;
      border-radius: 0.9rem;
      padding: 1.75rem;
      margin-bottom: 1.75rem;
      box-shadow: 0 6px 18px rgba(0, 0, 0, 0.06);
    }
    .profile-card h2 {
      margin: 0 0 1.25rem;
      color: var(--color-primary);
      font-size: 1.2rem;
    }
    .profile-grid {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 1rem 1.25rem;
    }
    .profile-field-wide {
      grid-column: 1 / -1;
    }
    .profile-field label {
      display: block;
      margin-bottom: 0.4rem;
      font-size: 0.9rem;
      font-weight: 700;
      color: #053264;
    }
    .profile-field input {
      width: 100%;
      min-height: 2.65rem;
      padding: 0.55rem 0.75rem;
      border: 1px solid #cbd5e1;
      border-radius: 0.45rem;
      background: #fff;
      color: #111;
      font: inherit;
    }
    .profile-field input[readonly] {
      background: #e2e8f0;
      color: #475569;
    }
    .profile-field small {
      display: block;
      margin-top: 0.3rem;
      color: #64748b;
      font-size: 0.78rem;
    }
    .profile-actions {
      margin-top: 1.25rem;
      display: flex;
      justify-content: flex-end;
    }
    .profile-submit {
      border: 0;
      border-radius: 9999px;
      background: var(--color-primary);
      color: #fff;
      padding: 0.7rem 1.5rem;
      font: inherit;
      font-weight: 700;
      cursor: pointer;
    }
    .profile-submit:hover {
      background: var(--color-primary-hover);
    }
    @media (max-width: 600px) {
      .profile-grid {
        grid-template-columns: 1fr;
      }
      .profile-field-wide {
        grid-column: auto;
      }
    }
  </style>
</head>
<body>
  <div class="header-wrapper"><?php require __DIR__ . '/includes/navbar.php'; ?></div>

  <main class="profile-page">
    <div class="profile-container">
      <h1 class="profile-title">My Profile</h1>
      <p class="profile-subtitle">Keep your contact details updated so new bookings auto-fill faster.</p>

      <?php if ($flash): ?>
        <div role="alert" style="padding: 1rem 1.25rem; border-radius: 0.5rem; margin-bottom: 1.5rem; font-weight: 700;
          background-color: <?= $flash['type'] === 'success' ? '#c7f8b6' : '#ffd4d4' ?>;
          color: <?= $flash['type'] === 'success' ? '#053264' : '#8a1111' ?>;">
          <?= htmlspecialchars($flash['text'], ENT_QUOTES, 'UTF-8') ?>
        </div>
      <?php endif; ?>

      <section class="profile-card" aria-labelledby="profile-details-heading">
        <h2 id="profile-details-heading">Personal &amp; Contact Information</h2>
        <form action="profile.php" method="POST">
          <input type="hidden" name="action" value="update_profile">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">

          <div class="profile-grid">
            <div class="profile-field">
              <label for="first-name">First Name</label>
              <input id="first-name" name="first_name" type="text" maxlength="50" autocomplete="given-name"
                value="<?= htmlspecialchars($firstName, ENT_QUOTES, 'UTF-8') ?>" required>
            </div>

            <div class="profile-field">
              <label for="last-name">Last Name</label>
              <input id="last-name" name="last_name" type="text" maxlength="50" autocomplete="family-name"
                value="<?= htmlspecialchars($lastName, ENT_QUOTES, 'UTF-8') ?>" required>
            </div>

            <div class="profile-field">
              <label for="email">Account Email</label>
              <input id="email" type="email" value="<?= htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8') ?>" readonly>
              <small>Used for sign-in and booking receipts.</small>
            </div>

            <div class="profile-field">
              <label for="phone">Philippine Mobile Number</label>
              <input id="phone" name="phone" type="tel" inputmode="numeric" pattern="09[0-9]{8,9}" maxlength="11"
                placeholder="09123456789" autocomplete="tel"
                value="<?= htmlspecialchars($phone, ENT_QUOTES, 'UTF-8') ?>">
            </div>

            <div class="profile-field profile-field-wide">
              <label for="address">Complete Address</label>
              <input id="address" name="address" type="text" maxlength="255" autocomplete="street-address"
                placeholder="House/Unit No., Street, Barangay, City, Province"
                value="<?= htmlspecialchars($address, ENT_QUOTES, 'UTF-8') ?>">
            </div>
          </div>

          <div class="profile-actions">
            <button type="submit" class="profile-submit">Save Profile</button>
          </div>
        </form>
      </section>

      <section class="profile-card" aria-labelledby="profile-password-heading">
        <h2 id="profile-password-heading">Change Password</h2>
        <form action="profile.php" method="POST">
          <input type="hidden" name="action" value="change_password">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">

          <div class="profile-grid">
            <div class="profile-field profile-field-wide">
              <label for="current-password">Current Password</label>
              <input id="current-password" name="current_password" type="password" autocomplete="current-password" required>
            </div>

            <div class="profile-field">
              <label for="new-password">New Password</label>
              <input id="new-password" name="new_password" type="password" minlength="8" maxlength="72" autocomplete="new-password" required>
            </div>

            <div class="profile-field">
              <label for="confirm-password">Confirm New Password</label>
              <input id="confirm-password" name="confirm_password" type="password" minlength="8" maxlength="72" autocomplete="new-password" required>
            </div>
          </div>

          <div class="profile-actions">
            <button type="submit" class="profile-submit">Update Password</button>
          </div>
        </form>
      </section>
    </div>
  </main>

  <script src="script.js"></script>
</body>
</html>