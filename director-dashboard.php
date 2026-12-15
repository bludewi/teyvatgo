<?php
require_once __DIR__ . '/includes/auth.php';
require_director();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Director Dashboard | Teyvat Go</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="style.css">
  <style>
    body {
      font-family: 'Inter', system-ui, sans-serif;
    }
  </style>
</head>
<body>
  <div class="header-wrapper">
    <?php require __DIR__ . '/includes/navbar.php'; ?>
  </div>
  <main style="max-width: 72rem; margin: 0 auto; padding: 3rem 1.5rem;">
    <h1>Director Dashboard</h1>
    <p>Welcome, <?= htmlspecialchars($_SESSION['full_name'], ENT_QUOTES, 'UTF-8') ?>.</p>
    <p>Your director account is signed in. Booking metrics and management tools will be added here.</p>
  </main>
</body>
</html>
