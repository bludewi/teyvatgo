<?php
require_once __DIR__ . '/auth.php';

if (customer_is_authenticated()):
?>
  <?php require __DIR__ . '/profile-menu.php'; ?>
<?php else: ?>
  <?php $loginReturnTo = safe_return_to(basename($_SERVER['SCRIPT_NAME'] ?? 'about.php')); ?>
  <a href="login.php?return_to=<?= rawurlencode($loginReturnTo) ?>" class="btn-login">LOGIN / REGISTER</a>
<?php endif; ?>
