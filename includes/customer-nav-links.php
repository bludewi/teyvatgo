<?php
require_once __DIR__ . '/auth.php';

if (customer_is_authenticated()):
?>
  <?php require __DIR__ . '/profile-menu.php'; ?>
<?php elseif (director_is_authenticated()): ?>
  <form action="logout.php" method="POST" style="display: inline;">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
    <button class="btn-login btn-logout" type="submit" style="border: 0; cursor: pointer;">LOG OUT</button>
  </form>
<?php else: ?>
  <?php $loginReturnTo = safe_return_to(basename($_SERVER['SCRIPT_NAME'] ?? 'about.php')); ?>
  <a href="login.php?return_to=<?= rawurlencode($loginReturnTo) ?>" class="btn-login">LOGIN / REGISTER</a>
<?php endif; ?>