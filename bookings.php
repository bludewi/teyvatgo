<?php
require_once 'db.php';
requireLogin();

$userId = (int)$_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action    = $_POST['action'] ?? '';
    $bookingId = (int)($_POST['booking_id'] ?? 0);

    // Verify booking ownership
    $ownerStmt = $pdo->prepare("
        SELECT booking_id, package_code, travelers, status
        FROM bookings
        WHERE booking_id = :id AND user_id = :uid
        LIMIT 1
    ");
    $ownerStmt->execute([':id' => $bookingId, ':uid' => $userId]);
    $ownedBooking = $ownerStmt->fetch();

    if ($ownedBooking) {
        // 1. EDIT PASSENGER NAMES & CONTACTS
        if ($action === 'update_passengers') {
            $rawPassengers = $_POST['passengers'] ?? [];
            $valid = true;

            if (!is_array($rawPassengers) || empty($rawPassengers)) {
                $valid = false;
            } else {
                foreach ($rawPassengers as $paxId => $paxData) {
                    $pFirst = trim($paxData['first_name'] ?? '');
                    $pLast  = trim($paxData['last_name'] ?? '');
                    $pPhone = trim($paxData['contact_number'] ?? '');

                    if (
                        containsDisallowedMarkup($pFirst) ||
                        containsDisallowedMarkup($pLast) ||
                        containsDisallowedMarkup($pPhone) ||
                        !preg_match("/^[A-Za-zÀ-ÿ\s'.-]{2,100}$/", $pFirst) ||
                        !preg_match("/^[A-Za-zÀ-ÿ\s'.-]{2,100}$/", $pLast) ||
                        !preg_match("/^09\d{8,9}$/", $pPhone)
                    ) {
                        $valid = false;
                        break;
                    }
                }
            }

            if ($valid) {
                $updPaxStmt = $pdo->prepare("
                    UPDATE passengers
                    SET first_name = :first_name, last_name = :last_name, contact_number = :contact_number
                    WHERE passenger_id = :pid AND booking_id = :bid
                ");

                foreach ($rawPassengers as $paxId => $paxData) {
                    $updPaxStmt->execute([
                        ':first_name'     => trim($paxData['first_name']),
                        ':last_name'      => trim($paxData['last_name']),
                        ':contact_number' => trim($paxData['contact_number']),
                        ':pid'            => (int)$paxId,
                        ':bid'            => $bookingId
                    ]);
                }

                $_SESSION['flash'] = ['type' => 'success', 'text' => 'Passenger manifest updated successfully.'];
            } else {
                $_SESSION['flash'] = ['type' => 'error', 'text' => 'Invalid passenger details. Use valid names and 09XXXXXXXXX contact numbers without HTML/scripts.'];
            }
        }

        // 2. CANCEL RESERVATION & RESTORE SLOTS
        if ($action === 'cancel' && $ownedBooking['status'] !== 'Cancelled') {
            try {
                $pdo->beginTransaction();

                $cancelStmt = $pdo->prepare("
                    UPDATE bookings
                    SET status = 'Cancelled'
                    WHERE booking_id = :id AND user_id = :uid
                ");
                $cancelStmt->execute([':id' => $bookingId, ':uid' => $userId]);

                $restoreStmt = $pdo->prepare("
                    UPDATE packages
                    SET slots = slots + :travelers
                    WHERE package_code = :code
                ");
                $restoreStmt->execute([
                    ':travelers' => (int)$ownedBooking['travelers'],
                    ':code'      => $ownedBooking['package_code']
                ]);

                $pdo->commit();
                $_SESSION['flash'] = ['type' => 'success', 'text' => 'Reservation cancelled and package slots restored.'];
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $_SESSION['flash'] = ['type' => 'error', 'text' => 'Unable to cancel reservation right now.'];
            }
        }
    }

    header('Location: bookings.php');
    exit;
}

// Fetch user's bookings
$fetchStmt = $pdo->prepare("
    SELECT b.*, p.nation_name, p.duration
    FROM bookings b
    JOIN packages p ON b.package_code = p.package_code
    WHERE b.user_id = :uid
    ORDER BY b.created_at DESC
");
$fetchStmt->execute([':uid' => $userId]);
$reservations = $fetchStmt->fetchAll();

// Fetch passengers grouped by booking_id
$passengersByBooking = [];
if (!empty($reservations)) {
    $bookingIds   = array_column($reservations, 'booking_id');
    $placeholders = implode(',', array_fill(0, count($bookingIds), '?'));
    $paxStmt = $pdo->prepare("
        SELECT * FROM passengers
        WHERE booking_id IN ($placeholders)
        ORDER BY traveler_number ASC
    ");
    $paxStmt->execute($bookingIds);
    foreach ($paxStmt->fetchAll() as $pax) {
        $passengersByBooking[(int)$pax['booking_id']][] = $pax;
    }
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>My Bookings | Teyvat Go</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Fredoka:wght@700&family=Inter:wght@500;600;700;800&family=Roboto+Slab:wght@900&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="style.css?v=<?= filemtime('style.css') ?>">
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

  <div class="page-scroll">
    <main class="bookings-wrapper">
      <h1 class="bookings-page-title">My Bookings</h1>

      <div class="bookings-tabs" role="tablist" aria-label="Filter bookings by status">
        <button type="button" class="booking-tab-pill active" data-tab="upcoming" role="tab" aria-selected="true">Upcoming</button>
        <button type="button" class="booking-tab-pill" data-tab="past" role="tab" aria-selected="false">Past</button>
        <button type="button" class="booking-tab-pill" data-tab="cancelled" role="tab" aria-selected="false">Cancelled</button>
      </div>

      <?php if ($flash && !empty($flash['text'])): ?>
        <div class="auth-flash <?= $flash['type'] === 'success' ? 'success' : 'error' ?>">
          <?= e($flash['text']) ?>
        </div>
      <?php endif; ?>

      <div id="bookings-list">
        <?php foreach ($reservations as $row): ?>
          <?php
            $bid        = (int)$row['booking_id'];
            $paxList    = $passengersByBooking[$bid] ?? [];
            $status     = $row['status'];
            $deadlineTs = strtotime($row['payment_deadline']) * 1000;

            if ($status === 'Cancelled') {
                $category = 'cancelled';
            } elseif (strtotime($row['travel_date']) < strtotime('today')) {
                $category = 'past';
            } else {
                $category = 'upcoming';
            }
          ?>
          <article class="reservation-card" data-category="<?= $category ?>"<?= $category !== 'upcoming' ? ' hidden' : '' ?>>
            <div class="reservation-card-header">
              <div>
                <h2><?= e($row['package_code'] . ' — ' . $row['nation_name']) ?></h2>
                <p class="ref-badges">
                  <span><strong>Booking Ref:</strong> <?= e($row['booking_reference']) ?></span>
                  <span><strong>Invoice Ref:</strong> <?= e($row['invoice_number']) ?></span>
                </p>
              </div>

              <div class="reservation-status-box">
                <span class="status-pill status-<?= strtolower(e($status)) ?>"><?= e($status) ?></span>
                <?php if ($status === 'Pending'): ?>
                  <div class="countdown-box">
                    <small>Payment Deadline:</small>
                    <strong class="payment-countdown" data-deadline="<?= $deadlineTs ?>">Calculating...</strong>
                  </div>
                <?php endif; ?>
              </div>
            </div>

            <div class="reservation-meta-grid">
              <p><strong>Travel Date:</strong> <?= e(date('F j, Y', strtotime($row['travel_date']))) ?></p>
              <p><strong>Duration:</strong> <?= e($row['duration']) ?></p>
              <p><strong>Travelers:</strong> <?= (int)$row['travelers'] ?></p>
              <p><strong>Add-Ons:</strong> <?= e($row['addons'] ?: 'None') ?></p>
              <p><strong>Primary Contact:</strong> <?= e($row['first_name'] . ' ' . $row['last_name']) ?> (<?= e($row['phone']) ?>)</p>
              <p><strong>Total Amount Due:</strong> <?= e(number_format((float)$row['total_price'], 2)) ?> PHP</p>
            </div>

            <!-- Editable Passenger Manifest -->
            <?php if (!empty($paxList)): ?>
              <form action="bookings.php" method="POST" class="passenger-edit-form">
                <input type="hidden" name="action" value="update_passengers">
                <input type="hidden" name="booking_id" value="<?= $bid ?>">

                <h3>Passenger Manifest (Editable)</h3>
                <?php foreach ($paxList as $pax): ?>
                  <?php $pid = (int)$pax['passenger_id']; ?>
                  <div class="passenger-edit-row">
                    <span class="pax-label">
                      Traveler #<?= (int)$pax['traveler_number'] ?><?= (int)$pax['is_lead'] === 1 ? ' (Lead)' : '' ?>
                    </span>
                    <input
                      type="text"
                      name="passengers[<?= $pid ?>][first_name]"
                      value="<?= e($pax['first_name']) ?>"
                      placeholder="First Name"
                      <?= $status === 'Cancelled' ? 'disabled' : 'required' ?>
                    >
                    <input
                      type="text"
                      name="passengers[<?= $pid ?>][last_name]"
                      value="<?= e($pax['last_name']) ?>"
                      placeholder="Last Name"
                      <?= $status === 'Cancelled' ? 'disabled' : 'required' ?>
                    >
                    <input
                      type="tel"
                      name="passengers[<?= $pid ?>][contact_number]"
                      value="<?= e($pax['contact_number']) ?>"
                      placeholder="09XXXXXXXXX"
                      <?= $status === 'Cancelled' ? 'disabled' : 'required' ?>
                    >
                  </div>
                <?php endforeach; ?>

                <?php if ($status !== 'Cancelled'): ?>
                  <div class="reservation-card-actions">
                    <button type="submit" class="btn-trip-view" style="border: none; cursor: pointer;">Save Passenger Names</button>
                  </div>
                <?php endif; ?>
              </form>
            <?php endif; ?>

            <?php if ($status === 'Pending'): ?>
              <form action="bookings.php" method="POST" style="margin-top: 0.75rem;">
                <input type="hidden" name="action" value="cancel">
                <input type="hidden" name="booking_id" value="<?= $bid ?>">
                <button type="submit" class="btn-cancel-booking">Cancel Reservation</button>
              </form>
            <?php endif; ?>
          </article>
        <?php endforeach; ?>
      </div>

      <div class="bookings-empty-state" id="bookings-empty-state">
        <img src="images/traveler.jpg" alt="Traveler holding luggage beside directional signposts" class="bookings-empty-img">
        <p class="bookings-empty-text" id="bookings-empty-text">
          No trips booked yet. Once you make a booking, your upcoming adventures will appear here.
        </p>
        <a href="about.php#trips" class="btn-explore-pill">Explore Packages</a>
      </div>
    </main>

    <footer class="site-footer">
      <div class="footer-container">
        <div class="footer-brand-col">
          <a href="about.php" class="footer-logo">
            <svg class="footer-brand-icon" viewBox="0 0 44 30" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
              <defs>
                <linearGradient id="footer-forward-icon" x1="0" y1="0" x2="0" y2="30" gradientUnits="userSpaceOnUse">
                  <stop offset="0%" stop-color="#83aae8" />
                  <stop offset="100%" stop-color="#0d3b73" />
                </linearGradient>
              </defs>
              <path d="M2 4.5C2 2.6 4.1 1.5 5.7 2.5L22.5 13C24 13.9 24 16.1 22.5 17L5.7 27.5C4.1 28.5 2 27.4 2 25.5V4.5Z" fill="url(#footer-forward-icon)" />
              <path d="M18 4.5C18 2.6 20.1 1.5 21.7 2.5L38.5 13C40 13.9 40 16.1 38.5 17L21.7 27.5C20.1 28.5 18 27.4 18 25.5V4.5Z" fill="url(#footer-forward-icon)" />
            </svg>
            <span class="footer-brand-text">teyvat<span class="brand-highlight">go</span></span>
          </a>

          <div class="footer-contact">
            <p>Tel : 09451236789</p>
            <p>Email : teyvatgo@gmail.com</p>
            <p>Address : West Wind Boulevard, Knights<br>Quarter, Mondstadt City, Teyvat 1001</p>
          </div>
        </div>

        <div class="footer-links-col">
          <h3>DESTINATIONS</h3>
          <ul>
            <li><a href="mondstadt.php">MONDSTADT</a></li>
            <li><a href="liyue.php">LIYUE</a></li>
            <li><a href="inazuma.php">INAZUMA</a></li>
            <li><a href="sumeru.php">SUMERU</a></li>
            <li><a href="fontaine.php">FONTAINE</a></li>
            <li><a href="natlan.php">NATLAN</a></li>
            <li><a href="snezhnaya.php">SNEZHNAYA</a></li>
          </ul>
        </div>

        <div class="footer-social-col">
          <ul class="footer-primary-links">
            <li><a href="about.php">ABOUT US</a></li>
            <li><a href="bookings.php">MY BOOKINGS</a></li>
            <li><a href="about.php#contact">CONTACT</a></li>
          </ul>

          <div class="footer-connect">
            <h3>CONNECT WITH US</h3>
            <div class="social-icons">
              <a href="https://www.facebook.com/" target="_blank" rel="noopener noreferrer" aria-label="Teyvat Go on Facebook">
                <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                  <path d="M22 12c0-5.52-4.48-10-10-10S2 6.48 2 12c0 4.84 3.44 8.87 8 9.8V15H8v-3h2V9.5C10 7.57 11.57 6 13.5 6H16v3h-2c-.55 0-1 .45-1 1v2h3v3h-3v6.95c5.05-.5 9-4.76 9-9.95z"/>
                </svg>
              </a>
              <a href="https://www.instagram.com/" target="_blank" rel="noopener noreferrer" aria-label="Teyvat Go on Instagram">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <rect x="2" y="2" width="20" height="20" rx="5" ry="5"></rect>
                  <path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"></path>
                  <line x1="17.5" y1="6.5" x2="17.51" y2="6.5"></line>
                </svg>
              </a>
              <a href="https://www.tiktok.com/" target="_blank" rel="noopener noreferrer" aria-label="Teyvat Go on TikTok">
                <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                  <path d="M19.59 6.69a4.83 4.83 0 0 1-3.77-4.25V2h-3.45v13.67a2.89 2.89 0 0 1-5.2 1.74 2.89 2.89 0 0 1 2.31-4.64 2.93 2.93 0 0 1 .88.13V9.4a6.84 6.84 0 0 0-1-.05A6.33 6.33 0 0 0 5 20.1a6.34 6.34 0 0 0 10.86-4.43v-7a8.16 8.16 0 0 0 4.77 1.52v-3.4a4.85 4.85 0 0 1-1-.1z"/>
                </svg>
              </a>
            </div>
          </div>
        </div>
      </div>

      <div class="footer-bottom">
        <p>&copy; 2026 All Rights Reserved | Teyvat Go</p>
      </div>
    </footer>
  </div>

  <script src="script.js?v=<?= filemtime('script.js') ?>"></script>
</body>
</html>