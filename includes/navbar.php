<?php
require_once __DIR__ . '/auth.php';
$brandOnly = !empty($navbarBrandOnly);
$hideAuth = !empty($navbarHideAuth);
?>
<header class="navbar">
  <a href="<?= director_is_authenticated() ? 'director-dashboard.php' : 'mondstadt.php' ?>" class="logo">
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

  <?php if (!$brandOnly): ?>
  <nav class="nav-links">
    <?php if (director_is_authenticated()): ?>
      <a href="director-dashboard.php">OVERVIEW &amp; BOOKINGS</a>
      <a href="director-packages.php">PACKAGES &amp; SLOTS</a>
      <a href="director-passengers.php">PASSENGERS</a>
    <?php else: ?>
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
    <a href="about.php#contact">CONTACT</a>
    <?php endif; ?>

    <?php if (!$hideAuth): ?>
      <?php require __DIR__ . '/customer-nav-links.php'; ?>
    <?php endif; ?>
  </nav>
  <?php endif; ?>
</header>