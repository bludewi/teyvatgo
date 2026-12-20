<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/booking-inventory.php';
require_customer('bookings.php');
release_expired_pending_bookings($pdo);

$reference = $_GET['reference'] ?? '';
if (!is_string($reference) || preg_match('/^(?:TGV-\d{8}-[A-F0-9]{10}|TG-[A-HJ-KMNP-Z2-9]{6})\z/', $reference) !== 1) {
    http_response_code(404);
    exit('Booking not found.');
}

$bookingStatement = $pdo->prepare("
    SELECT
        b.booking_id,
        b.booking_reference,
        b.invoice_reference,
        b.booking_status, GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), b.payment_deadline)) AS seconds_remaining,
        b.payment_deadline,
        b.travel_date,
        b.travelers,
        b.total_price,
        b.email,
        b.package_code,
        p.nation_name,
        p.base_price
    FROM bookings b
    JOIN packages p ON p.package_code = b.package_code
    WHERE b.booking_reference = :booking_reference
      AND b.customer_id = :customer_id
");
$bookingStatement->execute([
    ':booking_reference' => $reference,
    ':customer_id' => (int)$_SESSION['user_id']
]);
$booking = $bookingStatement->fetch();

if (!$booking) {
    http_response_code(404);
    exit('Booking not found.');
}

$passengerStatement = $pdo->prepare("
    SELECT passenger_number AS traveler_number, first_name, last_name, phone
    FROM booking_passengers
    WHERE booking_id = :booking_id
    ORDER BY passenger_number
");
$passengerStatement->execute([':booking_id' => (int)$booking['booking_id']]);
$passengers = $passengerStatement->fetchAll();

$addonStatement = $pdo->prepare("
    SELECT a.addon_name, ba.unit_price, ba.quantity, ba.unit_price * ba.quantity AS line_total
    FROM booking_addons ba
    JOIN addons a ON a.addon_code = ba.addon_code
    WHERE ba.booking_id = :booking_id
    ORDER BY a.display_order, a.addon_code
");
$addonStatement->execute([':booking_id' => (int)$booking['booking_id']]);
$addons = $addonStatement->fetchAll();
$addonTotal = 0.0;
foreach ($addons as $addon) {
    $addonTotal += (float)$addon['line_total'];
}
$packageSubtotal = max(0.0, (float)$booking['total_price'] - $addonTotal);

$deadline = $booking['payment_deadline'] !== null
    ? date('F j, Y \a\t g:i A', strtotime($booking['payment_deadline']))
    : 'Not available';
$isPending = $booking['booking_status'] === 'Pending';
$introMessage = $isPending
    ? 'Your reservation is recorded. Complete payment by the deadline to keep your package slots.'
    : ($booking['booking_status'] === 'Expired'
        ? 'The payment deadline passed and the package slots have been released.'
        : 'Your reservation details are shown below.');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"> <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Reservation <?= htmlspecialchars($booking['booking_reference'], ENT_QUOTES, 'UTF-8') ?> | Teyvat Go</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Roboto+Slab:wght@900&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
  <style>
    .confirmation-page {
      min-height: calc(100vh - 4.5rem);
      padding: 3rem 1.25rem 5rem;
      color: #111;
      font-family: 'Inter', system-ui, sans-serif;
    }

    .confirmation-page * {
      font-family: inherit;
    }

    .confirmation-card {
      max-width: 52rem;
      margin: 0 auto;
      padding: clamp(1.5rem, 5vw, 3rem);
      border: 1px solid #d5dce7;
      border-radius: 1.5rem;
      background: #fff;
      box-shadow: 0 1rem 2.5rem rgba(5, 50, 100, 0.1);
    }

    .confirmation-card h1 {
      margin: 0 0 0.75rem;
      color: #053264;
      font-size: clamp(1.7rem, 4vw, 2.4rem);
      font-weight: 800;
    }

    .confirmation-intro {
      margin: 0 0 1.75rem;
      color: #475569;
      line-height: 1.6;
    }

    .confirmation-status {
      display: inline-flex;
      margin-bottom: 1.5rem;
      padding: 0.45rem 0.85rem;
      border-radius: 999px;
      background: <?= $isPending ? '#fff1cc' : '#e8eef8' ?>;
      color: #053264;
      font-weight: 700;
    }

    .confirmation-details {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 0;
      margin: 0;
      border-top: 1px solid #d5dce7;
    }

    .confirmation-details div {
      padding: 1rem 0.75rem 1rem 0;
      border-bottom: 1px solid #d5dce7;
    }

    .confirmation-details dt {
      margin-bottom: 0.35rem;
      color: #64748b;
      font-size: 0.82rem;
      font-weight: 600;
      text-transform: uppercase;
    }

    .confirmation-details dd {
      margin: 0;
      color: #111827;
      font-weight: 700;
      overflow-wrap: anywhere;
    }

    .confirmation-subsection {
      margin-top: 2rem;
    }

    .confirmation-subsection h2 {
      margin: 0 0 0.85rem;
      color: #053264;
      font-size: 1.15rem;
    }

    .confirmation-list {
      margin: 0;
      padding-left: 1.25rem;
      color: #334155;
      line-height: 1.7;
    }

    .confirmation-total {
      display: flex;
      justify-content: space-between;
      gap: 1rem;
      margin-top: 1rem;
      padding-top: 1rem;
      border-top: 1px solid #9aa8bb;
      color: #111827;
      font-size: 1.15rem;
      font-weight: 800;
    }

    .confirmation-actions {
      display: flex;
      flex-wrap: wrap;
      gap: 0.75rem;
      margin-top: 2rem;
    }

    .confirmation-actions a {
      display: inline-flex;
      min-height: 2.9rem;
      align-items: center;
      justify-content: center;
      padding: 0.7rem 1.25rem;
      border: 1px solid #053264;
      border-radius: 999px;
      background: #053264;
      color: #fff;
      font-weight: 700;
      text-decoration: none;
    }

    .confirmation-actions a.secondary {
      background: #fff;
      color: #053264;
    }

    @media (max-width: 540px) {
      .confirmation-details {
        grid-template-columns: 1fr;
      }

      .confirmation-total {
        font-size: 1rem;
      }
    }
  </style>
</head>
<body>
  <?php $navbarBrandOnly = true; ?>
  <div class="header-wrapper"><?php require __DIR__ . '/includes/navbar.php'; ?></div>

  <main class="confirmation-page">
    <article class="confirmation-card">
      <h1>Reservation received</h1>
      <p class="confirmation-intro"><?= htmlspecialchars($introMessage, ENT_QUOTES, 'UTF-8') ?></p>
      <span class="confirmation-status"><?= htmlspecialchars($booking['booking_status'], ENT_QUOTES, 'UTF-8') ?></span>

      <dl class="confirmation-details">
        <div>
          <dt>Payment Deadline</dt>
          <dd>
            <?= htmlspecialchars($deadline, ENT_QUOTES, 'UTF-8') ?>
            <?php if ($isPending && $booking['payment_deadline'] !== null): ?>
              <span class="countdown-pill" data-seconds-remaining="<?= (int)($booking['seconds_remaining'] ?? 0) ?>" aria-live="off">Calculating...</span>
            <?php endif; ?>
          </dd>
        </div>
        <div><dt>Invoice Reference</dt><dd><?= htmlspecialchars($booking['invoice_reference'], ENT_QUOTES, 'UTF-8') ?></dd></div>
        <div><dt>Package</dt><dd><?= htmlspecialchars($booking['package_code'] . ' — ' . $booking['nation_name'], ENT_QUOTES, 'UTF-8') ?></dd></div>
        <div><dt>Travel Date</dt><dd><?= htmlspecialchars(date('F j, Y', strtotime($booking['travel_date'])), ENT_QUOTES, 'UTF-8') ?></dd></div>
        <div><dt>Travelers</dt><dd><?= (int)$booking['travelers'] ?></dd></div>
        <div><dt>Booking Status</dt><dd><?= htmlspecialchars($booking['booking_status'], ENT_QUOTES, 'UTF-8') ?></dd></div>
        <div><dt>Payment Deadline</dt><dd><?= htmlspecialchars($deadline, ENT_QUOTES, 'UTF-8') ?></dd></div>
        <div><dt>Contact Email</dt><dd><?= htmlspecialchars($booking['email'], ENT_QUOTES, 'UTF-8') ?></dd></div>
      </dl>

      <section class="confirmation-subsection">
        <h2>Passenger Records</h2>
        <ul class="confirmation-list">
          <?php foreach ($passengers as $passenger): ?>
            <li>
              Traveler #<?= (int)$passenger['traveler_number'] ?>:
              <?= htmlspecialchars($passenger['first_name'] . ' ' . $passenger['last_name'], ENT_QUOTES, 'UTF-8') ?>
              (<?= htmlspecialchars($passenger['phone'], ENT_QUOTES, 'UTF-8') ?>)
            </li>
          <?php endforeach; ?>
        </ul>
      </section>

      <section class="confirmation-subsection">
        <h2>Invoice Summary</h2>
        <ul class="confirmation-list">
          <li>
            <?= htmlspecialchars($booking['nation_name'], ENT_QUOTES, 'UTF-8') ?> package × <?= (int)$booking['travelers'] ?>:
            <?= number_format((float)$booking['base_price'] * (int)$booking['travelers'], 2) ?> PHP
          </li>
          <?php foreach ($addons as $addon): ?>
            <li>
              <?= htmlspecialchars($addon['addon_name'], ENT_QUOTES, 'UTF-8') ?> × <?= (int)$addon['quantity'] ?>:
              <?= number_format((float)$addon['line_total'], 2) ?> PHP
            </li>
          <?php endforeach; ?>
        </ul>
        <div class="confirmation-total">
          <span>Total Amount Due</span>
          <span><?= number_format((float)$booking['total_price'], 2) ?> PHP</span>
        </div>
      </section>

      <div class="confirmation-actions">
        <a href="bookings.php">View My Bookings</a>
        <a class="secondary" href="about.php#trips">Explore Packages</a>
      </div>
    </article>
  </main>
  <script src="script.js?v=<?= filemtime(__DIR__ . '/script.js') ?>"></script>
</body>
</html>