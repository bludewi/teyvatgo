<details class="customer-profile-menu">
  <summary class="customer-profile-trigger" aria-label="Customer profile menu for <?= htmlspecialchars($_SESSION['full_name'], ENT_QUOTES, 'UTF-8') ?>">
    <span class="customer-profile-icon" aria-hidden="true"></span>
    <span class="customer-profile-name"><?= htmlspecialchars($_SESSION['full_name'], ENT_QUOTES, 'UTF-8') ?></span>
  </summary>
  <div class="customer-profile-dropdown">
    <a href="profile.php">My Profile</a>
    <a href="bookings.php">My Bookings</a>
    <form action="logout.php" method="POST">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
      <button type="submit">Log Out</button>
    </form>
  </div>
</details>
<?php if (!empty($_SESSION['welcome_message'])): ?>
  <script>
    window.addEventListener('DOMContentLoaded', function () {
      alert(<?= json_encode($_SESSION['welcome_message'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>);
    });
  </script>
  <?php unset($_SESSION['welcome_message']); ?>
<?php endif; ?>