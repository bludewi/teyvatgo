<?php
require_once __DIR__ . '/auth.php';

if (customer_is_authenticated()):
?>
  <a href="bookings.php">MY BOOKINGS — <?= htmlspecialchars($_SESSION['full_name'], ENT_QUOTES, 'UTF-8') ?></a>
  <form action="logout.php" method="POST">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
    <button type="submit" class="btn-login" style="font-family: Inter, sans-serif; font-size: 0.875rem; font-weight: 800; border: 0; cursor: pointer;">LOGOUT</button>
  </form>
<?php else: ?>
  <?php $loginReturnTo = safe_return_to(basename($_SERVER['SCRIPT_NAME'] ?? 'about.php')); ?>
  <a href="login.php?return_to=<?= rawurlencode($loginReturnTo) ?>" class="btn-login">LOGIN / REGISTER</a>
<?php endif; ?>
