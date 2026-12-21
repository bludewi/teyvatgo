<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/booking-inventory.php';
require_once __DIR__ . '/includes/director-actions.php';
require_director();
release_expired_pending_bookings($pdo);

$assignedNation = current_assigned_nation();

$search = $_GET['q'] ?? '';
$search = is_string($search) ? trim(substr($search, 0, 100)) : '';
$statusFilter = $_GET['status'] ?? '';
$allowedStatuses = ['Pending', 'Confirmed', 'Cancelled', 'Expired'];
if (!is_string($statusFilter) || !in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}
$packageFilter = $_GET['package'] ?? '';
$packageFilter = is_string($packageFilter) ? trim($packageFilter) : '';

if ($assignedNation !== null) {
    $pkgStmt = $pdo->prepare('SELECT package_code FROM packages WHERE nation_name = :nation ORDER BY package_code');
    $pkgStmt->execute([':nation' => $assignedNation]);
    $packageCodes = $pkgStmt->fetchAll(PDO::FETCH_COLUMN);
} else {
    $packageCodes = $pdo->query('SELECT package_code FROM packages ORDER BY package_code')->fetchAll(PDO::FETCH_COLUMN);
}

if ($packageFilter !== '' && !in_array($packageFilter, $packageCodes, true)) {
    $packageFilter = '';
}

$flash = $_SESSION['director_flash'] ?? null;
unset($_SESSION['director_flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedSearch = $_POST['q'] ?? '';
    $postedStatus = $_POST['status_filter'] ?? '';
    $postedPackage = $_POST['package_filter'] ?? '';
    $redirectQuery = [];
    if (is_string($postedSearch) && trim($postedSearch) !== '') {
        $redirectQuery['q'] = substr(trim($postedSearch), 0, 100);
    }
    if (is_string($postedStatus) && in_array($postedStatus, $allowedStatuses, true)) {
        $redirectQuery['status'] = $postedStatus;
    }
    if (is_string($postedPackage) && in_array($postedPackage, $packageCodes, true)) {
        $redirectQuery['package'] = $postedPackage;
    }

    if (!csrf_token_is_valid($_POST['csrf_token'] ?? null)) {
        $_SESSION['director_flash'] = ['type' => 'error', 'text' => 'Your session expired. Reload the page and try again.'];
    } else {
        $bookingId = filter_var($_POST['booking_id'] ?? null, FILTER_VALIDATE_INT);
        $newStatus = $_POST['booking_status'] ?? '';
        if ($bookingId === false || $bookingId < 1 || !is_string($newStatus)) {
            $_SESSION['director_flash'] = ['type' => 'error', 'text' => 'Invalid booking update.'];
        } else {
            try {
                if ($assignedNation !== null) {
                    $ownerCheck = $pdo->prepare("
                        SELECT p.nation_name
                        FROM bookings b
                        JOIN packages p ON p.package_code = b.package_code
                        WHERE b.booking_id = :booking_id
                        LIMIT 1
                    ");
                    $ownerCheck->execute([':booking_id' => $bookingId]);
                    $bookingNation = $ownerCheck->fetchColumn();
                    if ($bookingNation !== $assignedNation) {
                        throw new DomainException('You can only manage bookings assigned to your nation.');
                    }
                }
                director_set_booking_status($pdo, $bookingId, $newStatus);
                $_SESSION['director_flash'] = ['type' => 'success', 'text' => 'Booking status updated.'];
            } catch (DomainException $exception) {
                $_SESSION['director_flash'] = ['type' => 'error', 'text' => $exception->getMessage()];
            }
        }
    }

    header('Location: director-dashboard.php' . ($redirectQuery === [] ? '' : '?' . http_build_query($redirectQuery)));
    exit;
}

if ($assignedNation !== null) {
    $metricsStmt = $pdo->prepare("
        SELECT
            COUNT(*) AS total_bookings,
            COALESCE(SUM(b.booking_status = 'Pending'), 0) AS pending_bookings,
            COALESCE(SUM(b.booking_status = 'Confirmed'), 0) AS confirmed_bookings,
            COALESCE(SUM(CASE WHEN b.payment_status = 'Paid' AND b.booking_status = 'Confirmed' THEN b.total_price ELSE 0 END), 0) AS total_revenue
        FROM bookings b
        JOIN packages p ON p.package_code = b.package_code
        WHERE p.nation_name = :nation
    ");
    $metricsStmt->execute([':nation' => $assignedNation]);
    $metrics = $metricsStmt->fetch();

    $activePkgStmt = $pdo->prepare('SELECT COUNT(*) FROM packages WHERE is_active = 1 AND nation_name = :nation');
    $activePkgStmt->execute([':nation' => $assignedNation]);
    $metrics['active_packages'] = (int)$activePkgStmt->fetchColumn();
} else {
    $metrics = $pdo->query("
        SELECT
            COUNT(*) AS total_bookings,
            COALESCE(SUM(booking_status = 'Pending'), 0) AS pending_bookings,
            COALESCE(SUM(booking_status = 'Confirmed'), 0) AS confirmed_bookings,
            COALESCE(SUM(CASE WHEN payment_status = 'Paid' AND booking_status = 'Confirmed' THEN total_price ELSE 0 END), 0) AS total_revenue
        FROM bookings
    ")->fetch();
    $metrics['active_packages'] = (int)$pdo->query('SELECT COUNT(*) FROM packages WHERE is_active = 1')->fetchColumn();
}

$conditions = [];
$parameters = [];
if ($assignedNation !== null) {
    $conditions[] = 'p.nation_name = :assigned_nation';
    $parameters[':assigned_nation'] = $assignedNation;
}
if ($search !== '') {
    $conditions[] = "(
        COALESCE(b.booking_reference, '') LIKE :search_reference ESCAPE '!'
        OR b.invoice_reference LIKE :search_invoice ESCAPE '!'
        OR b.first_name LIKE :search_first_name ESCAPE '!'
        OR b.last_name LIKE :search_last_name ESCAPE '!'
        OR b.email LIKE :search_email ESCAPE '!'
        OR b.package_code LIKE :search_package ESCAPE '!'
    )";
    $escapedSearch = strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']);
    $needle = '%' . $escapedSearch . '%';
    $parameters[':search_reference'] = $needle;
    $parameters[':search_invoice'] = $needle;
    $parameters[':search_first_name'] = $needle;
    $parameters[':search_last_name'] = $needle;
    $parameters[':search_email'] = $needle;
    $parameters[':search_package'] = $needle;
}
if ($statusFilter !== '') {
    $conditions[] = 'b.booking_status = :booking_status';
    $parameters[':booking_status'] = $statusFilter;
}
if ($packageFilter !== '') {
    $conditions[] = 'b.package_code = :package_code';
    $parameters[':package_code'] = $packageFilter;
}

$bookingSql = "
    SELECT
        b.booking_id,
        b.booking_reference,
        b.invoice_reference,
        b.booking_status,
        b.payment_status,
        b.payment_deadline,
        b.package_code,
        b.first_name,
        b.last_name,
        b.email,
        b.phone,
        b.travel_date,
        b.travelers,
        b.total_price,
        b.created_at,
        p.nation_name,
        COALESCE(passenger_counts.passenger_count, 0) AS passenger_count
    FROM bookings b
    JOIN packages p ON p.package_code = b.package_code
    LEFT JOIN (
        SELECT booking_id, COUNT(*) AS passenger_count
        FROM booking_passengers
        GROUP BY booking_id
    ) passenger_counts ON passenger_counts.booking_id = b.booking_id
";
if ($conditions !== []) {
    $bookingSql .= ' WHERE ' . implode(' AND ', $conditions);
}
$bookingSql .= ' ORDER BY b.created_at DESC, b.booking_id DESC LIMIT 100';
$bookingStatement = $pdo->prepare($bookingSql);
$bookingStatement->execute($parameters);
$bookings = $bookingStatement->fetchAll();

$statusClass = [
    'Pending' => 'director-status-pending',
    'Cancelled' => 'director-status-cancelled',
    'Expired' => 'director-status-expired'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= $assignedNation !== null ? htmlspecialchars($assignedNation, ENT_QUOTES, 'UTF-8') . ' Staff Dashboard' : 'Director Dashboard' ?> | Teyvat Go</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Fredoka:wght@700&family=Freeman&family=Inter:wght@400;500;600;700;800&family=Roboto+Slab:wght@900&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
  <link rel="stylesheet" href="director-portal.css?v=<?= filemtime(__DIR__ . '/director-portal.css') ?>">
</head>
<body>
  <div class="header-wrapper"><?php require __DIR__ . '/includes/navbar.php'; ?></div>
  <main class="director-page">
    <header class="director-heading">
      <div>
        <h1><?= $assignedNation !== null ? htmlspecialchars($assignedNation, ENT_QUOTES, 'UTF-8') . ' Operations Dashboard' : 'Director Dashboard' ?></h1>
        <p>Welcome, <?= htmlspecialchars($_SESSION['full_name'], ENT_QUOTES, 'UTF-8') ?>. <?= $assignedNation !== null ? 'Review reservations assigned to ' . htmlspecialchars($assignedNation, ENT_QUOTES, 'UTF-8') . '.' : 'Review reservations and agency performance.' ?></p>
      </div>
      <a class="director-button director-button-secondary" href="director-packages.php">Manage Packages &amp; Slots</a>
    </header>

    <?php if (is_array($flash)): ?>
      <div class="director-alert <?= ($flash['type'] ?? '') === 'error' ? 'director-alert-error' : '' ?>" role="status">
        <?= htmlspecialchars((string)($flash['text'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
      </div>
    <?php endif; ?>

    <section class="director-kpis" aria-label="Agency performance metrics">
      <article class="director-kpi"><span>Total Bookings</span><strong><?= (int)$metrics['total_bookings'] ?></strong></article>
      <article class="director-kpi"><span>Pending Bookings</span><strong><?= (int)$metrics['pending_bookings'] ?></strong></article>
      <article class="director-kpi"><span>Confirmed Bookings</span><strong><?= (int)$metrics['confirmed_bookings'] ?></strong></article>
      <article class="director-kpi"><span>Active Packages</span><strong><?= (int)$metrics['active_packages'] ?></strong></article>
      <article class="director-kpi"><span>Total Revenue</span><strong><?= number_format((float)$metrics['total_revenue'], 2) ?> PHP</strong></article>
    </section>

    <section class="director-card" aria-labelledby="booking-queue-title">
      <h2 id="booking-queue-title">Booking Queue</h2>
      <form class="director-filters" method="get" action="director-dashboard.php">
        <div class="director-field">
          <label for="booking-search">Search</label>
          <input id="booking-search" type="search" name="q" value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>"
            placeholder="Reference, customer, email, package">
        </div>
        <div class="director-field">
          <label for="booking-status">Status</label>
          <select id="booking-status" name="status">
            <option value="">All statuses</option>
            <?php foreach ($allowedStatuses as $status): ?>
              <option value="<?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?>" <?= $statusFilter === $status ? 'selected' : '' ?>>
                <?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="director-field">
          <label for="booking-package">Package</label>
          <select id="booking-package" name="package">
            <option value="">All packages</option>
            <?php foreach ($packageCodes as $code): ?>
              <option value="<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>" <?= $packageFilter === $code ? 'selected' : '' ?>>
                <?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <button class="director-button" type="submit">Apply Filters</button>
      </form>

      <div class="director-table-wrap" style="margin-top: 1.25rem;">
        <table class="director-table">
          <thead>
            <tr>
              <th>Reference</th>
              <th>Customer</th>
              <th>Package</th>
              <th>Travel Date</th>
              <th>Passengers</th>
              <th>Total</th>
              <th>Status</th>
              <th>Payment Deadline</th>
              <th>Action</th>
            </tr>
          </thead>
          <tbody>
            <?php if ($bookings === []): ?>
              <tr><td class="director-empty" colspan="9">No bookings match these filters.</td></tr>
            <?php else: ?>
              <?php foreach ($bookings as $booking): ?>
                <tr>
                  <td>
                    <strong><?= htmlspecialchars($booking['booking_reference'] ?: 'BK-' . $booking['booking_id'], ENT_QUOTES, 'UTF-8') ?></strong><br>
                    <small style="color: #64748b;">Invoice: <?= htmlspecialchars($booking['invoice_reference'] ?: '—', ENT_QUOTES, 'UTF-8') ?></small>
                  </td>
                  <td>
                    <?= htmlspecialchars($booking['first_name'] . ' ' . $booking['last_name'], ENT_QUOTES, 'UTF-8') ?><br>
                    <small style="color: #64748b;"><?= htmlspecialchars($booking['email'], ENT_QUOTES, 'UTF-8') ?></small>
                  </td>
                  <td><?= htmlspecialchars($booking['package_code'] . ' · ' . $booking['nation_name'], ENT_QUOTES, 'UTF-8') ?></td>
                  <td><?= htmlspecialchars(date('M j, Y', strtotime($booking['travel_date'])), ENT_QUOTES, 'UTF-8') ?></td>
                  <td><?= (int)$booking['passenger_count'] ?> / <?= (int)$booking['travelers'] ?></td>
                  <td><?= number_format((float)$booking['total_price'], 2) ?> PHP</td>
                  <td>
                    <span class="director-status <?= htmlspecialchars($statusClass[$booking['booking_status']] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                      <?= htmlspecialchars($booking['booking_status'], ENT_QUOTES, 'UTF-8') ?>
                    </span>
                  </td>
                  <td>
                    <?= $booking['payment_deadline']
                      ? htmlspecialchars(date('M j, Y g:i A', strtotime($booking['payment_deadline'])), ENT_QUOTES, 'UTF-8')
                      : '—' ?>
                  </td>
                  <td>
                    <?php if ($booking['booking_status'] === 'Pending'): ?>
                      <form method="post" action="director-dashboard.php">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="booking_id" value="<?= (int)$booking['booking_id'] ?>">
                        <input type="hidden" name="q" value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="status_filter" value="<?= htmlspecialchars($statusFilter, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="package_filter" value="<?= htmlspecialchars($packageFilter, ENT_QUOTES, 'UTF-8') ?>">
                        <button class="director-button" name="booking_status" value="Confirmed" type="submit">Confirm</button>
                        <button class="director-button director-button-danger" name="booking_status" value="Cancelled" type="submit">Cancel</button>
                      </form>
                    <?php elseif ($booking['booking_status'] === 'Confirmed'): ?>
                      <form method="post" action="director-dashboard.php">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="booking_id" value="<?= (int)$booking['booking_id'] ?>">
                        <input type="hidden" name="q" value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="status_filter" value="<?= htmlspecialchars($statusFilter, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="package_filter" value="<?= htmlspecialchars($packageFilter, ENT_QUOTES, 'UTF-8') ?>">
                        <button class="director-button director-button-danger" name="booking_status" value="Cancelled" type="submit">Cancel</button>
                      </form>
                    <?php else: ?>
                      —
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
      <p class="director-pagination-note">Showing up to 100 newest matching bookings.</p>
    </section>
  </main>
</body>
</html>