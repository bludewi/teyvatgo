<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/booking-inventory.php';
require_once __DIR__ . '/includes/director-actions.php';
require_director();
release_expired_pending_bookings($pdo);

$assignedNation = current_assigned_nation();

$flash = $_SESSION['director_flash'] ?? null;
unset($_SESSION['director_flash']);
$search = $_GET['q'] ?? '';
$search = is_string($search) ? trim(substr($search, 0, 100)) : '';
$statusFilter = $_GET['status'] ?? '';
$allowedStatuses = ['Pending', 'Confirmed', 'Cancelled', 'Expired'];
if (!is_string($statusFilter) || !in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedSearch = $_POST['q'] ?? '';
    $postedStatus = $_POST['status_filter'] ?? '';
    $redirectQuery = [];
    if (is_string($postedSearch) && trim($postedSearch) !== '') {
        $redirectQuery['q'] = substr(trim($postedSearch), 0, 100);
    }
    if (is_string($postedStatus) && in_array($postedStatus, $allowedStatuses, true)) {
        $redirectQuery['status'] = $postedStatus;
    }

    if (!csrf_token_is_valid($_POST['csrf_token'] ?? null)) {
        $_SESSION['director_flash'] = ['type' => 'error', 'text' => 'Your session expired. Reload the page and try again.'];
    } else {
        $passengerId = filter_var($_POST['passenger_id'] ?? null, FILTER_VALIDATE_INT);
        $action = $_POST['action'] ?? '';
        try {
            if ($passengerId === false || $passengerId < 1) {
                throw new DomainException('Invalid passenger record.');
            }
            if ($assignedNation !== null) {
                $ownerCheck = $pdo->prepare("
                    SELECT p.nation_name
                    FROM booking_passengers bp
                    JOIN bookings b ON b.booking_id = bp.booking_id
                    JOIN packages p ON p.package_code = b.package_code
                    WHERE bp.passenger_id = :passenger_id
                    LIMIT 1
                ");
                $ownerCheck->execute([':passenger_id' => $passengerId]);
                $passengerNation = $ownerCheck->fetchColumn();
                if ($passengerNation !== $assignedNation) {
                    throw new DomainException('You can only manage passenger records assigned to your nation.');
                }
            }
            if ($action === 'update') {
                $firstName = $_POST['first_name'] ?? '';
                $lastName = $_POST['last_name'] ?? '';
                $phone = $_POST['phone'] ?? '';
                $firstName = is_string($firstName) ? trim($firstName) : '';
                $lastName = is_string($lastName) ? trim($lastName) : '';
                $phone = is_string($phone) ? trim($phone) : '';
                if (
                    preg_match("/^[\p{L}\s'-]{2,100}$/u", $firstName) !== 1 ||
                    preg_match("/^[\p{L}\s'-]{2,100}$/u", $lastName) !== 1 ||
                    preg_match('/^09\\d{8,9}$/', $phone) !== 1
                ) {
                    throw new DomainException('Enter valid passenger names and a Philippine mobile number.');
                }
                director_update_passenger($pdo, $passengerId, $firstName, $lastName, $phone);
                $_SESSION['director_flash'] = ['type' => 'success', 'text' => 'Passenger record updated.'];
            } elseif ($action === 'delete') {
                director_delete_passenger($pdo, $passengerId);
                $_SESSION['director_flash'] = ['type' => 'success', 'text' => 'Passenger record deleted and the booking total adjusted.'];
            } else {
                throw new DomainException('Invalid passenger action.');
            }
        } catch (DomainException $exception) {
            $_SESSION['director_flash'] = ['type' => 'error', 'text' => $exception->getMessage()];
        }
    }

    header('Location: director-passengers.php' . ($redirectQuery === [] ? '' : '?' . http_build_query($redirectQuery)));
    exit;
}

$conditions = [];
$parameters = [];
if ($assignedNation !== null) {
    $conditions[] = 'p.nation_name = :assigned_nation';
    $parameters[':assigned_nation'] = $assignedNation;
}
if ($search !== '') {
    $conditions[] = "(
        bp.first_name LIKE :search_first_name ESCAPE '!'
        OR bp.last_name LIKE :search_last_name ESCAPE '!'
        OR bp.phone LIKE :search_phone ESCAPE '!'
        OR COALESCE(b.booking_reference, '') LIKE :search_reference ESCAPE '!'
        OR b.invoice_reference LIKE :search_invoice ESCAPE '!'
        OR b.package_code LIKE :search_package ESCAPE '!'
    )";
    $escapedSearch = strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']);
    $needle = '%' . $escapedSearch . '%';
    $parameters[':search_first_name'] = $needle;
    $parameters[':search_last_name'] = $needle;
    $parameters[':search_phone'] = $needle;
    $parameters[':search_reference'] = $needle;
    $parameters[':search_invoice'] = $needle;
    $parameters[':search_package'] = $needle;
}
if ($statusFilter !== '') {
    $conditions[] = 'b.booking_status = :booking_status';
    $parameters[':booking_status'] = $statusFilter;
}

$passengerSql = "
    SELECT
        bp.passenger_id,
        bp.passenger_number,
        bp.first_name,
        bp.last_name,
        bp.phone,
        bp.is_lead,
        b.booking_id,
        b.booking_reference,
        b.invoice_reference,
        b.booking_status,
        b.travel_date,
        b.travelers,
        b.package_code,
        p.nation_name,
        (SELECT COUNT(*) FROM booking_passengers bp2 WHERE bp2.booking_id = b.booking_id) AS passenger_count
    FROM booking_passengers bp
    JOIN bookings b ON b.booking_id = bp.booking_id
    JOIN packages p ON p.package_code = b.package_code
";
if ($conditions !== []) {
    $passengerSql .= ' WHERE ' . implode(' AND ', $conditions);
}
$passengerSql .= ' ORDER BY b.created_at DESC, b.booking_id DESC, bp.passenger_number LIMIT 200';
$passengerStatement = $pdo->prepare($passengerSql);
$passengerStatement->execute($parameters);
$passengers = $passengerStatement->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Passenger Records | Teyvat Go <?= $assignedNation !== null ? htmlspecialchars($assignedNation, ENT_QUOTES, 'UTF-8') : 'Director' ?></title>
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
        <h1>Passenger Records</h1>
        <p><?= $assignedNation !== null ? 'Review and maintain traveler manifests for ' . htmlspecialchars($assignedNation, ENT_QUOTES, 'UTF-8') . '.' : 'Review and maintain traveler manifests linked to reservations.' ?></p>
      </div>
      <a class="director-button director-button-secondary" href="director-dashboard.php">Back to Dashboard</a>
    </header>

    <?php if ($flash): ?>
      <div class="director-alert <?= ($flash['type'] ?? '') === 'error' ? 'director-alert-error' : '' ?>" role="status">
        <?= htmlspecialchars((string)($flash['text'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
      </div>
    <?php endif; ?>

    <section class="director-card" aria-labelledby="passenger-list-title">
      <h2 id="passenger-list-title">Passenger Manifest</h2>
      <form class="director-filters" method="get" action="director-passengers.php">
        <div class="director-field">
          <label for="passenger-search">Search</label>
          <input id="passenger-search" type="search" name="q" value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>"
            placeholder="Passenger, phone, booking reference">
        </div>
        <div class="director-field">
          <label for="passenger-status">Booking Status</label>
          <select id="passenger-status" name="status">
            <option value="">All statuses</option>
            <?php foreach ($allowedStatuses as $status): ?>
              <option value="<?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?>" <?= $statusFilter === $status ? 'selected' : '' ?>>
                <?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <button class="director-button" type="submit">Apply Filters</button>
      </form>

      <div class="director-table-wrap" style="margin-top: 1.25rem;">
        <table class="director-table">
          <thead><tr><th>Booking</th><th>Package / Date</th><th>Passenger</th><th>Contact</th><th>Actions</th></tr></thead>
          <tbody>
            <?php if ($passengers === []): ?>
              <tr><td class="director-empty" colspan="5">No passenger records match these filters.</td></tr>
            <?php else: ?>
              <?php foreach ($passengers as $passenger): ?>
                <tr>
                  <td>
                    <strong><?= htmlspecialchars($passenger['booking_reference'] ?: 'BK-' . $passenger['booking_id'], ENT_QUOTES, 'UTF-8') ?></strong><br>
                    <small>Invoice: <?= htmlspecialchars($passenger['invoice_reference'], ENT_QUOTES, 'UTF-8') ?></small><br>
                    <span class="director-status"><?= htmlspecialchars($passenger['booking_status'], ENT_QUOTES, 'UTF-8') ?></span>
                  </td>
                  <td><?= htmlspecialchars($passenger['package_code'] . ' · ' . $passenger['nation_name'], ENT_QUOTES, 'UTF-8') ?><br>
                    <small><?= htmlspecialchars(date('M j, Y', strtotime($passenger['travel_date'])), ENT_QUOTES, 'UTF-8') ?></small></td>
                  <td>
                    #<?= (int)$passenger['passenger_number'] ?><?= (int)$passenger['is_lead'] === 1 ? ' · Lead' : '' ?><br>
                    <?= htmlspecialchars($passenger['first_name'] . ' ' . $passenger['last_name'], ENT_QUOTES, 'UTF-8') ?>
                  </td>
                  <td><?= htmlspecialchars($passenger['phone'], ENT_QUOTES, 'UTF-8') ?></td>
                  <td>
                    <form method="post" action="director-passengers.php" style="align-items: flex-end;">
                      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                      <input type="hidden" name="passenger_id" value="<?= (int)$passenger['passenger_id'] ?>">
                      <input type="hidden" name="action" value="update">
                      <input type="hidden" name="q" value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>">
                      <input type="hidden" name="status_filter" value="<?= htmlspecialchars($statusFilter, ENT_QUOTES, 'UTF-8') ?>">
                      <input name="first_name" aria-label="Passenger first name" maxlength="100" value="<?= htmlspecialchars($passenger['first_name'], ENT_QUOTES, 'UTF-8') ?>" required>
                      <input name="last_name" aria-label="Passenger last name" maxlength="100" value="<?= htmlspecialchars($passenger['last_name'], ENT_QUOTES, 'UTF-8') ?>" required>
                      <input name="phone" aria-label="Passenger phone" maxlength="11" pattern="09[0-9]{8,9}" value="<?= htmlspecialchars($passenger['phone'], ENT_QUOTES, 'UTF-8') ?>" required>
                      <button class="director-button" type="submit">Save</button>
                    </form>
                    <form method="post" action="director-passengers.php" style="margin-top: 0.45rem;"
                      onsubmit="return confirm('Remove this passenger and adjust the booking total?')">
                      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                      <input type="hidden" name="passenger_id" value="<?= (int)$passenger['passenger_id'] ?>">
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="q" value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>">
                      <input type="hidden" name="status_filter" value="<?= htmlspecialchars($statusFilter, ENT_QUOTES, 'UTF-8') ?>">
                      <button class="director-button director-button-danger" type="submit"
                        <?= (int)$passenger['passenger_count'] <= 1 || (int)$passenger['passenger_count'] !== (int)$passenger['travelers'] ? 'disabled' : '' ?>>Delete Passenger</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
      <p class="director-pagination-note">Showing up to 200 passenger records. A booking must retain at least one passenger.</p>
    </section>
  </main>
</body>
</html>