<?php
require_once 'db.php';
require_once 'includes/auth.php';
require_once __DIR__ . '/includes/booking-inventory.php';
require_customer('bookings.php');
$customerId = (int)$_SESSION['user_id'];
release_expired_pending_bookings($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    $bookingId = filter_var($_POST['booking_id'] ?? null, FILTER_VALIDATE_INT);

    if (!csrf_token_is_valid($_POST['csrf_token'] ?? null)) {
        $_SESSION['flash'] = ['type' => 'error', 'text' => 'Your session expired. Please try again.'];
    } elseif ($bookingId !== false && $bookingId > 0) {
        if ($action === 'update') {
            $newDate = $_POST['travel_date'] ?? '';
            $newTravelers = filter_var($_POST['travelers'] ?? null, FILTER_VALIDATE_INT);
            $date = is_string($newDate) ? DateTime::createFromFormat('!Y-m-d', $newDate) : false;
            $dateErrors = DateTime::getLastErrors();
            $validDate = $date instanceof DateTime
                && ($dateErrors === false || ($dateErrors['warning_count'] === 0 && $dateErrors['error_count'] === 0))
                && $date->format('Y-m-d') === $newDate
                && $newDate >= date('Y-m-d');

            if (!$validDate || $newTravelers === false || $newTravelers < 1 || $newTravelers > 20) {
                $_SESSION['flash'] = ['type' => 'error', 'text' => 'Choose today or a future date and a valid traveler count.'];
            } else {
                $bookingStmt = $pdo->prepare("
                    SELECT booking_reference, booking_status, travelers, package_code
                    FROM bookings
                    WHERE booking_id = :booking_id AND customer_id = :customer_id
                ");
                $bookingStmt->execute([':booking_id' => $bookingId, ':customer_id' => $customerId]);
                $booking = $bookingStmt->fetch();

                if (!$booking) {
                    $_SESSION['flash'] = ['type' => 'error', 'text' => 'That booking could not be found.'];
                } elseif ($booking['booking_reference'] !== null) {
                    if ($booking['booking_status'] !== 'Pending' || $newTravelers !== (int)$booking['travelers']) {
                        $_SESSION['flash'] = ['type' => 'error', 'text' => 'Tracked reservations can only change travel date while payment is pending. Traveler counts must be changed through passenger management.'];
                    } else {
                        $updateStmt = $pdo->prepare("
                            UPDATE bookings
                            SET travel_date = :travel_date
                            WHERE booking_id = :booking_id
                              AND customer_id = :customer_id
                              AND booking_status = 'Pending'
                        ");
                        $updateStmt->execute([
                            ':travel_date' => $newDate,
                            ':booking_id' => $bookingId,
                            ':customer_id' => $customerId
                        ]);
                        $_SESSION['flash'] = ['type' => 'success', 'text' => 'Reservation travel date updated.'];
                    }
                } else {
                    $rateStmt = $pdo->prepare('SELECT base_price FROM packages WHERE package_code = :package_code');
                    $rateStmt->execute([':package_code' => $booking['package_code']]);
                    $basePrice = $rateStmt->fetchColumn();
                    if ($basePrice === false) {
                        throw new RuntimeException('Package price is unavailable for this booking.');
                    }

                    $updateStmt = $pdo->prepare("
                        UPDATE bookings
                        SET travel_date = :travel_date, travelers = :travelers, total_price = :total_price
                        WHERE booking_id = :booking_id AND customer_id = :customer_id
                    ");
                    $updateStmt->execute([
                        ':travel_date' => $newDate,
                        ':travelers' => $newTravelers,
                        ':total_price' => (float)$basePrice * $newTravelers,
                        ':booking_id' => $bookingId,
                        ':customer_id' => $customerId
                    ]);
                    $_SESSION['flash'] = ['type' => 'success', 'text' => "Reservation #{$bookingId} updated successfully."];
                }
            }
        } elseif ($action === 'delete') {
            $candidateStmt = $pdo->prepare("
                SELECT booking_reference, booking_status, package_code
                FROM bookings
                WHERE booking_id = :booking_id AND customer_id = :customer_id
            ");
            $candidateStmt->execute([':booking_id' => $bookingId, ':customer_id' => $customerId]);
            $candidate = $candidateStmt->fetch();
            if (!$candidate) {
                $_SESSION['flash'] = ['type' => 'error', 'text' => 'That booking could not be found.'];
            } elseif (
                $candidate['booking_reference'] !== null
                && !in_array($candidate['booking_status'], ['Pending', 'Confirmed'], true)
            ) {
                $_SESSION['flash'] = ['type' => 'error', 'text' => 'This reservation can no longer be cancelled.'];
            } else {
                $pdo->beginTransaction();
                try {
                    if ($candidate['booking_reference'] !== null) {
                        $lockInventory = $pdo->prepare("
                            SELECT package_code
                            FROM package_inventory
                            WHERE package_code = :package_code
                            FOR UPDATE
                        ");
                        $lockInventory->execute([':package_code' => $candidate['package_code']]);
                        if ($lockInventory->fetchColumn() === false) {
                            throw new RuntimeException('Inventory is missing for this booking.');
                        }
                    }

                    $lockBooking = $pdo->prepare("
                        SELECT booking_reference, booking_status, package_code, travelers
                        FROM bookings
                        WHERE booking_id = :booking_id AND customer_id = :customer_id
                        FOR UPDATE
                    ");
                    $lockBooking->execute([':booking_id' => $bookingId, ':customer_id' => $customerId]);
                    $booking = $lockBooking->fetch();
                    if (!$booking || (
                        $booking['booking_reference'] !== null
                        && !in_array($booking['booking_status'], ['Pending', 'Confirmed'], true)
                    )) {
                        throw new DomainException('This reservation can no longer be cancelled.');
                    }

                    if ($booking['booking_reference'] !== null) {
                        $cancelBooking = $pdo->prepare("
                            UPDATE bookings
                            SET booking_status = 'Cancelled'
                            WHERE booking_id = :booking_id
                        ");
                        $cancelBooking->execute([':booking_id' => $bookingId]);

                        $releaseSlots = $pdo->prepare("
                            UPDATE package_inventory
                            SET available_slots = LEAST(total_slots, available_slots + :travelers)
                            WHERE package_code = :package_code
                        ");
                        $releaseSlots->execute([
                            ':travelers' => (int)$booking['travelers'],
                            ':package_code' => $booking['package_code']
                        ]);
                        if ($releaseSlots->rowCount() !== 1) {
                            throw new RuntimeException('Could not release package inventory for the cancelled reservation.');
                        }
                    } else {
                        $pdo->prepare('DELETE FROM bookings WHERE booking_id = :booking_id')
                            ->execute([':booking_id' => $bookingId]);
                    }

                    $pdo->commit();
                    $_SESSION['flash'] = ['type' => 'success', 'text' => "Reservation #{$bookingId} has been cancelled."];
                } catch (DomainException $exception) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $_SESSION['flash'] = ['type' => 'error', 'text' => $exception->getMessage()];
                } catch (Throwable $exception) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    throw $exception;
                }
            }
        } else {
            $_SESSION['flash'] = ['type' => 'error', 'text' => 'Invalid booking action.'];
        }
    } else {
        $_SESSION['flash'] = ['type' => 'error', 'text' => 'Invalid booking request.'];
    }

    header('Location: bookings.php');
    exit;
}

$rawSearch = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$searchQuery = mb_substr(preg_replace('/[\x00-\x1F\x7F]/', '', $rawSearch), 0, 60);
$isSearching = $searchQuery !== '';

if ($isSearching) {
    $escapedLike = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $searchQuery);
    $likePattern = '%' . $escapedLike . '%';
    $fetchStmt = $pdo->prepare("
    SELECT b.*,
           p.nation_name,
           p.duration,
           p.base_price,
           GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), b.payment_deadline)) AS seconds_remaining
    FROM bookings b
    JOIN packages p ON b.package_code = p.package_code
    WHERE b.customer_id = :customer_id
    ORDER BY b.created_at DESC
");
    $fetchStmt->execute([
        ':customer_id' => $customerId,
        ':q1' => $likePattern,
        ':q2' => $likePattern,
        ':q3' => $likePattern,
        ':q4' => $likePattern,
        ':q5' => $likePattern,
        ':q6' => $likePattern
    ]);
} else {
    $fetchStmt = $pdo->prepare("
        SELECT
            b.*,
            p.nation_name,
            p.duration,
            p.base_price,
            GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), b.payment_deadline)) AS seconds_remaining
        FROM bookings b
        JOIN packages p ON b.package_code = p.package_code
        WHERE b.customer_id = :customer_id
        ORDER BY b.created_at DESC
    ");
    $fetchStmt->execute([':customer_id' => $customerId]);
}

$reservations = $fetchStmt->fetchAll();
$today = date('Y-m-d');
$bookingCounts = ['upcoming' => 0, 'past' => 0, 'cancelled' => 0];

foreach ($reservations as &$reservation) {
    $reservation['actual_booking_status'] = $reservation['booking_status'];
    if ($reservation['booking_reference'] !== null) {
        $reservation['booking_status'] = in_array($reservation['booking_status'], ['Cancelled', 'Expired'], true)
            ? 'cancelled'
            : ($reservation['travel_date'] >= $today ? 'upcoming' : 'past');
    } else {
        $reservation['booking_status'] = $reservation['travel_date'] >= $today ? 'upcoming' : 'past';
    }
    $bookingCounts[$reservation['booking_status']]++;
}
unset($reservation);

// Batch-fetch passengers and add-ons (avoids N+1 queries)
$passengersByBooking = [];
$addonsByBooking = [];
$bookingIds = array_map('intval', array_column($reservations, 'booking_id'));

if ($bookingIds !== []) {
    $placeholders = implode(',', array_fill(0, count($bookingIds), '?'));

    $paxStmt = $pdo->prepare("
        SELECT booking_id, passenger_number, first_name, last_name, phone, is_lead
        FROM booking_passengers
        WHERE booking_id IN ($placeholders)
        ORDER BY booking_id, passenger_number
    ");
    $paxStmt->execute($bookingIds);
    foreach ($paxStmt->fetchAll() as $pax) {
        $passengersByBooking[(int)$pax['booking_id']][] = $pax;
    }

    $addonStmt = $pdo->prepare("
        SELECT ba.booking_id, a.addon_name, ba.quantity, ba.unit_price * ba.quantity AS line_total
        FROM booking_addons ba
        JOIN addons a ON a.addon_code = ba.addon_code
        WHERE ba.booking_id IN ($placeholders)
        ORDER BY ba.booking_id, a.display_order, a.addon_code
    ");
    $addonStmt->execute($bookingIds);
    foreach ($addonStmt->fetchAll() as $addon) {
        $addonsByBooking[(int)$addon['booking_id']][] = $addon;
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
  <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
</head>
<body>
  <div class="header-wrapper">
    <header class="navbar">
      <a href="mondstadt.php" class="logo">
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
        <a href="about.php#contact">CONTACT</a>
        <?php require 'includes/customer-nav-links.php'; ?>
      </nav>
    </header>
  </div>

  <main class="bookings-page">
    <div class="bookings-content">
      <h1 class="bookings-title">My Bookings</h1>

      <form class="booking-search-form" action="bookings.php" method="GET" role="search" aria-label="Look up a booking">
        <input type="search" name="q" maxlength="60"
          placeholder="Search Booking Ref (TGV-...), Invoice (INV-...), package, or traveler..."
          value="<?= htmlspecialchars($searchQuery, ENT_QUOTES, 'UTF-8') ?>">
        <button type="submit">Search</button>
        <?php if ($isSearching): ?>
          <a class="booking-search-clear" href="bookings.php">Clear</a>
        <?php endif; ?>
      </form>

      <?php if ($isSearching): ?>
        <p class="booking-search-status" role="status">
          Showing <?= count($reservations) ?> matching booking<?= count($reservations) === 1 ? '' : 's' ?>
          for &ldquo;<?= htmlspecialchars($searchQuery, ENT_QUOTES, 'UTF-8') ?>&rdquo; across all statuses.
        </p>
      <?php else: ?>
        <div class="booking-status-filters" role="group" aria-label="Filter bookings by status">
          <button type="button" class="booking-status-filter active" aria-pressed="true" data-booking-filter="upcoming">Upcoming</button>
          <button type="button" class="booking-status-filter" aria-pressed="false" data-booking-filter="past">Past</button>
          <button type="button" class="booking-status-filter" aria-pressed="false" data-booking-filter="cancelled">Cancelled</button>
        </div>
      <?php endif; ?>

      <!-- Session Flash Notification Banner (XSS-Sanitized) -->
      <?php if ($flash && !empty($flash['reservation_created'])): ?>
        <div class="reservation-success-modal" role="dialog" aria-modal="true" aria-labelledby="reservation-success-heading" aria-describedby="reservation-success-message">
          <div class="reservation-success-content">
            <div class="reservation-success-heading">
              <svg class="reservation-success-icon" viewBox="0 0 48 48" fill="none" aria-hidden="true">
                <circle cx="24" cy="24" r="21.5" stroke="currentColor" stroke-width="2" />
                <path d="m14 24 7 7 14-15" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
              </svg>
              <h2 id="reservation-success-heading">RESERVATION RECEIVED</h2>
            </div>
            <p id="reservation-success-message">Your reservation is pending payment. Review the invoice and payment deadline below.</p>
            <?php if (!empty($flash['booking_reference'])): ?>
              <p><strong>Booking Reference:</strong> <?= htmlspecialchars($flash['booking_reference'], ENT_QUOTES, 'UTF-8') ?></p>
              <p><strong>Invoice Reference:</strong> <?= htmlspecialchars($flash['invoice_reference'], ENT_QUOTES, 'UTF-8') ?></p>
              <p><strong>Payment Deadline:</strong> <?= htmlspecialchars($flash['payment_deadline'], ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif; ?>
            <div class="reservation-success-actions">
              <button type="button" class="reservation-success-close">Close</button>
            </div>
          </div>
        </div>
      <?php elseif ($flash): ?>
        <div class="bookings-flash <?= $flash['type'] === 'success' ? 'bookings-flash-success' : 'bookings-flash-error' ?>">
          <?= htmlspecialchars($flash['text'], ENT_QUOTES, 'UTF-8') ?>
        </div>
      <?php endif; ?>

      <div class="booking-results">
        <section class="booking-empty-state" data-booking-empty
          <?= ($isSearching ? count($reservations) > 0 : $bookingCounts['upcoming'] > 0) ? 'hidden' : '' ?>>
          <img src="images/traveler.webp" alt="Traveler standing with luggage and a signpost">
          <p data-booking-empty-message>
            <?= $isSearching
              ? 'No bookings matched your search. Check the reference code and try again.'
              : 'No trips booked yet. Once you make a booking, your upcoming adventures will appear here.' ?>
          </p>
          <a href="<?= $isSearching ? 'bookings.php' : 'about.php#trips' ?>">
            <?= $isSearching ? 'View All Bookings' : 'Explore Packages' ?>
          </a>
        </section>

        <?php foreach ($reservations as $row): ?>
          <?php
          $bid = (int)$row['booking_id'];
          $cardHidden = !$isSearching && $row['booking_status'] !== 'upcoming';
          $cardPassengers = $passengersByBooking[$bid] ?? [];
          $cardAddons = $addonsByBooking[$bid] ?? [];
          ?>
          <article class="booking-record-card"
            data-booking-status="<?= htmlspecialchars($row['booking_status'], ENT_QUOTES, 'UTF-8') ?>"
            <?= $cardHidden ? 'hidden' : '' ?>>
            <h2>
              <?= htmlspecialchars($row['package_code'] . ' — ' . $row['nation_name'], ENT_QUOTES, 'UTF-8') ?>
            </h2>

            <?php if ($row['booking_reference'] !== null): ?>
              <p><strong>Booking Reference:</strong> <?= htmlspecialchars($row['booking_reference'], ENT_QUOTES, 'UTF-8') ?></p>
              <p><strong>Invoice Reference:</strong> <?= htmlspecialchars($row['invoice_reference'], ENT_QUOTES, 'UTF-8') ?></p>
              <p><strong>Reservation Status:</strong> <?= htmlspecialchars($row['actual_booking_status'], ENT_QUOTES, 'UTF-8') ?>
                <?php if (isset($row['payment_status'])): ?>
                  | <strong>Payment:</strong> <?= htmlspecialchars($row['payment_status'], ENT_QUOTES, 'UTF-8') ?>
                <?php endif; ?>
              </p>
              <?php if ($row['payment_deadline'] && $row['actual_booking_status'] === 'Pending'): ?>
                <p>
                  <strong>Payment Deadline:</strong>
                  <?= htmlspecialchars(date('M j, Y g:i A', strtotime($row['payment_deadline'])), ENT_QUOTES, 'UTF-8') ?>
                  <span class="countdown-pill" data-seconds-remaining="<?= (int)($row['seconds_remaining'] ?? 0) ?>" aria-live="off">
                    Calculating...
                  </span>
                </p>
              <?php endif; ?>
            <?php endif; ?>

            <p><strong>Lead Traveler:</strong> <?= htmlspecialchars($row['first_name'] . ' ' . $row['last_name'], ENT_QUOTES, 'UTF-8') ?></p>
            <p><strong>Email:</strong> <?= htmlspecialchars($row['email'], ENT_QUOTES, 'UTF-8') ?> | <strong>Phone:</strong> <?= htmlspecialchars($row['phone'], ENT_QUOTES, 'UTF-8') ?></p>
            <p><strong>Duration:</strong> <?= htmlspecialchars($row['duration'], ENT_QUOTES, 'UTF-8') ?></p>

            <?php if ($cardPassengers !== []): ?>
              <p class="booking-record-subheading"><strong>Passenger Records (<?= count($cardPassengers) ?>):</strong></p>
              <ul class="booking-meta-list">
                <?php foreach ($cardPassengers as $pax): ?>
                  <li>
                    Traveler #<?= (int)$pax['passenger_number'] ?><?= (int)$pax['is_lead'] === 1 ? ' (Lead)' : '' ?>:
                    <?= htmlspecialchars($pax['first_name'] . ' ' . $pax['last_name'], ENT_QUOTES, 'UTF-8') ?>
                    — <?= htmlspecialchars($pax['phone'], ENT_QUOTES, 'UTF-8') ?>
                  </li>
                <?php endforeach; ?>
              </ul>
            <?php endif; ?>

            <?php if ($cardAddons !== []): ?>
              <p><strong>Selected Add-Ons:</strong></p>
              <ul class="booking-meta-list">
                <?php foreach ($cardAddons as $addon): ?>
                  <li>
                    <?= htmlspecialchars($addon['addon_name'], ENT_QUOTES, 'UTF-8') ?> &times; <?= (int)$addon['quantity'] ?>
                    (<?= htmlspecialchars(number_format((float)$addon['line_total'], 2), ENT_QUOTES, 'UTF-8') ?> PHP)
                  </li>
                <?php endforeach; ?>
              </ul>
            <?php endif; ?>

            <p class="booking-record-total"><strong>Total Price:</strong> <?= htmlspecialchars(number_format((float)$row['total_price'], 2), ENT_QUOTES, 'UTF-8') ?> PHP</p>

            <?php if ($row['booking_reference'] !== null): ?>
              <p class="booking-record-link-wrap">
                <a class="booking-record-invoice-link" href="booking-confirmation.php?reference=<?= rawurlencode($row['booking_reference']) ?>">
                  View Invoice &amp; Confirmation
                </a>
              </p>
            <?php endif; ?>

            <?php if ($row['booking_reference'] === null || $row['actual_booking_status'] === 'Pending'): ?>
              <form class="booking-update-form" action="bookings.php" method="POST">
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="booking_id" value="<?= $bid ?>">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">

                <div>
                  <label>Travel Date</label>
                  <input type="date" name="travel_date" min="<?= date('Y-m-d') ?>"
                    value="<?= htmlspecialchars($row['travel_date'], ENT_QUOTES, 'UTF-8') ?>" required>
                </div>

                <div>
                  <label>Travelers</label>
                  <input type="number" name="travelers" min="1" max="20"
                    value="<?= (int)$row['travelers'] ?>"
                    <?= $row['booking_reference'] !== null ? 'readonly aria-describedby="traveler-count-note-' . $bid . '"' : '' ?>
                    required>
                  <?php if ($row['booking_reference'] !== null): ?>
                    <small id="traveler-count-note-<?= $bid ?>" class="booking-traveler-note">Contact support to change travelers.</small>
                  <?php endif; ?>
                </div>

                <button type="submit" class="btn-trip-view">Update Booking</button>
              </form>
            <?php endif; ?>

            <?php if (
                $row['booking_reference'] === null ||
                in_array($row['actual_booking_status'], ['Pending', 'Confirmed'], true)
            ): ?>
              <form action="bookings.php" method="POST" data-confirm-message="Cancel this reservation and release its slots?">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="booking_id" value="<?= $bid ?>">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                <button type="submit" class="btn-cancel-booking">
                  Cancel Reservation
                </button>
              </form>
            <?php endif; ?>
          </article>
        <?php endforeach; ?>
      </div>
    </div>
  </main>

  <footer class="site-footer">
    <div class="footer-container">
      <div class="footer-brand-col">
        <a href="mondstadt.php" class="footer-logo">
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

  <script src="script.js?v=<?= filemtime(__DIR__ . '/script.js') ?>"></script>
</body>
</html>