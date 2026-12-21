<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/booking-inventory.php';

require_customer('bookings.php');
release_expired_pending_bookings($pdo);

$customerId = (int)$_SESSION['user_id'];
$minTravelDate = date('Y-m-d', strtotime('+3 days'));
$flashSuccess = '';
$flashError = '';

/* ===========================
   HANDLE UPDATE / CANCEL POST
   =========================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_token_is_valid($_POST['csrf_token'] ?? null)) {
        $flashError = 'Your session expired. Please reload this page and try again.';
    } else {
        $action = $_POST['action'] ?? '';
        $bookingId = filter_var($_POST['booking_id'] ?? null, FILTER_VALIDATE_INT);

        if ($bookingId === false || $bookingId < 1) {
            $flashError = 'Invalid booking selected.';
        } else {
            // Verify booking belongs to logged-in customer
            $checkStmt = $pdo->prepare("
                SELECT booking_id, booking_reference, package_code, booking_status, travelers
                FROM bookings
                WHERE booking_id = :booking_id AND customer_id = :customer_id
            ");
            $checkStmt->execute([
                ':booking_id' => $bookingId,
                ':customer_id' => $customerId
            ]);
            $existing = $checkStmt->fetch(PDO::FETCH_ASSOC);

            if (!$existing) {
                $flashError = 'Booking not found.';
            } elseif ($existing['booking_status'] !== 'Pending') {
                $flashError = 'Only pending reservations can be modified or cancelled.';
            } elseif ($action === 'cancel') {
                $pdo->beginTransaction();
                try {
                    $cancelStmt = $pdo->prepare("
                        UPDATE bookings
                        SET booking_status = 'Cancelled'
                        WHERE booking_id = :booking_id
                          AND customer_id = :customer_id
                          AND booking_status = 'Pending'
                    ");
                    $cancelStmt->execute([
                        ':booking_id' => $bookingId,
                        ':customer_id' => $customerId
                    ]);

                    if ($cancelStmt->rowCount() === 1) {
                        $returnSlotsStmt = $pdo->prepare("
                            UPDATE package_inventory
                            SET available_slots = LEAST(total_slots, available_slots + :travelers)
                            WHERE package_code = :package_code
                        ");
                        $returnSlotsStmt->execute([
                            ':travelers' => (int)$existing['travelers'],
                            ':package_code' => $existing['package_code']
                        ]);
                    }

                    $pdo->commit();
                    $flashSuccess = 'Reservation cancelled and slots have been released.';
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $flashError = 'Could not cancel this reservation. Please try again.';
                }
            } elseif ($action === 'update') {
                $newDate = trim((string)($_POST['travel_date'] ?? ''));
                $dateObj = DateTime::createFromFormat('!Y-m-d', $newDate);

                if (!$dateObj || $dateObj->format('Y-m-d') !== $newDate || $newDate < $minTravelDate) {
                    $flashError = 'Travel date must be at least 3 days in advance (on or after ' . date('F j, Y', strtotime($minTravelDate)) . ').';
                } else {
                    $submittedPassengers = $_POST['passengers'] ?? [];
                    $passengerErrors = [];
                    $cleanPassengers = [];

                    if (is_array($submittedPassengers)) {
                        foreach ($submittedPassengers as $pData) {
                            if (!is_array($pData)) {
                                continue;
                            }
                            $first = trim((string)($pData['first_name'] ?? ''));
                            $last  = trim((string)($pData['last_name'] ?? ''));
                            $phone = trim((string)($pData['phone'] ?? ''));

                            if ($first === '' && $last === '' && $phone === '') {
                                continue;
                            }

                            $validFirst = preg_match("/^[A-Za-zÀ-ÿ\\s'-]{2,100}$/", $first) === 1;
                            $validLast  = preg_match("/^[A-Za-zÀ-ÿ\\s'-]{2,100}$/", $last) === 1;
                            $validPhone = preg_match('/^09\\d{8,9}$/', $phone) === 1;

                            if (!$validFirst || !$validLast || !$validPhone) {
                                $passengerErrors[] = 'Check name and Philippine mobile number (09...) for every traveler.';
                                break;
                            }

                            $cleanPassengers[] = [
                                'first_name' => $first,
                                'last_name'  => $last,
                                'phone'      => $phone
                            ];
                        }
                    }

                    $newTravelers = count($cleanPassengers);
                    if ($newTravelers < 1 || $newTravelers > 20) {
                        $passengerErrors[] = 'At least 1 traveler (up to 20) is required.';
                    }

                    if ($passengerErrors !== []) {
                        $flashError = implode(' ', $passengerErrors);
                    } else {
                        $pdo->beginTransaction();
                        try {
                            $lockInv = $pdo->prepare("
                                SELECT total_slots, available_slots
                                FROM package_inventory
                                WHERE package_code = :package_code
                                FOR UPDATE
                            ");
                            $lockInv->execute([':package_code' => $existing['package_code']]);
                            $inv = $lockInv->fetch(PDO::FETCH_ASSOC);
                            if (!$inv) {
                                throw new RuntimeException('Package inventory is unavailable.');
                            }

                            $oldTravelers = (int)$existing['travelers'];
                            $delta = $newTravelers - $oldTravelers;

                            if ($delta > 0) {
                                if ((int)$inv['available_slots'] < $delta) {
                                    throw new DomainException('Not enough remaining slots to add ' . $delta . ' traveler(s).');
                                }
                                $pdo->prepare("
                                    UPDATE package_inventory
                                    SET available_slots = available_slots - :delta
                                    WHERE package_code = :package_code
                                ")->execute([
                                    ':delta' => $delta,
                                    ':package_code' => $existing['package_code']
                                ]);
                            } elseif ($delta < 0) {
                                $release = abs($delta);
                                $pdo->prepare("
                                    UPDATE package_inventory
                                    SET available_slots = LEAST(total_slots, available_slots + :release)
                                    WHERE package_code = :package_code
                                ")->execute([
                                    ':release' => $release,
                                    ':package_code' => $existing['package_code']
                                ]);
                            }

                            // Recalculate total price from base_price + booking_addons
                            $rateStmt = $pdo->prepare('SELECT base_price FROM packages WHERE package_code = :package_code');
                            $rateStmt->execute([':package_code' => $existing['package_code']]);
                            $basePrice = (float)$rateStmt->fetchColumn();

                            $addonStmt = $pdo->prepare('SELECT addon_code, unit_price FROM booking_addons WHERE booking_id = :booking_id');
                            $addonStmt->execute([':booking_id' => $bookingId]);
                            $addons = $addonStmt->fetchAll(PDO::FETCH_ASSOC);

                            $addonUnitSum = 0.0;
                            foreach ($addons as $addon) {
                                $addonUnitSum += (float)$addon['unit_price'];
                            }
                            $newTotalPrice = ($basePrice + $addonUnitSum) * $newTravelers;

                            if ($addons !== []) {
                                $updAddon = $pdo->prepare('UPDATE booking_addons SET quantity = :qty WHERE booking_id = :booking_id AND addon_code = :code');
                                foreach ($addons as $addon) {
                                    $updAddon->execute([
                                        ':qty' => $newTravelers,
                                        ':booking_id' => $bookingId,
                                        ':code' => $addon['addon_code']
                                    ]);
                                }
                            }

                            // Replace passenger manifest rows in clean 1..N order
                            $pdo->prepare('DELETE FROM booking_passengers WHERE booking_id = :booking_id')
                                ->execute([':booking_id' => $bookingId]);

                            $insPax = $pdo->prepare("
                                INSERT INTO booking_passengers (booking_id, passenger_number, first_name, last_name, phone, is_lead)
                                VALUES (:booking_id, :num, :first_name, :last_name, :phone, :is_lead)
                            ");
                            foreach ($cleanPassengers as $i => $p) {
                                $insPax->execute([
                                    ':booking_id' => $bookingId,
                                    ':num' => $i + 1,
                                    ':first_name' => $p['first_name'],
                                    ':last_name'  => $p['last_name'],
                                    ':phone'      => $p['phone'],
                                    ':is_lead'    => $i === 0 ? 1 : 0
                                ]);
                            }

                            // Sync Lead Traveler, travel_date, travelers, and total_price to bookings
                            $lead = $cleanPassengers[0];
                            $pdo->prepare("
                                UPDATE bookings
                                SET travel_date = :travel_date,
                                    travelers = :travelers,
                                    total_price = :total_price,
                                    first_name = :first_name,
                                    last_name = :last_name,
                                    phone = :phone
                                WHERE booking_id = :booking_id
                                  AND customer_id = :customer_id
                                  AND booking_status = 'Pending'
                            ")->execute([
                                ':travel_date' => $newDate,
                                ':travelers'   => $newTravelers,
                                ':total_price' => $newTotalPrice,
                                ':first_name'  => $lead['first_name'],
                                ':last_name'   => $lead['last_name'],
                                ':phone'       => $lead['phone'],
                                ':booking_id'  => $bookingId,
                                ':customer_id' => $customerId
                            ]);

                            $pdo->commit();
                            $flashSuccess = 'Booking and passenger manifest updated successfully.';
                        } catch (DomainException $e) {
                            if ($pdo->inTransaction()) {
                                $pdo->rollBack();
                            }
                            $flashError = $e->getMessage();
                        } catch (Throwable $e) {
                            if ($pdo->inTransaction()) {
                                $pdo->rollBack();
                            }
                            $flashError = 'Could not update booking details. Please try again.';
                        }
                    }
                }
            }
        }
    }
}

/* ===========================
   SEARCH & FETCH BOOKINGS
   =========================== */
$packageMeta = [
    'MOND-01' => ['nation' => 'Mondstadt', 'duration' => '3 days / 2 nights'],
    'LIYUE-02' => ['nation' => 'Liyue', 'duration' => '4 days / 3 nights'],
    'INAZ-03' => ['nation' => 'Inazuma', 'duration' => '4 days / 3 nights'],
    'SUME-04' => ['nation' => 'Sumeru', 'duration' => '3 days / 3 nights'],
    'FONT-05' => ['nation' => 'Fontaine', 'duration' => '5 days / 4 nights'],
    'NATL-06' => ['nation' => 'Natlan', 'duration' => '4 days / 3 nights'],
    'SNEZ-07' => ['nation' => 'Snezhnaya', 'duration' => '5 days / 4 nights']
];

$rawSearch = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$searchQuery = mb_substr(preg_replace('/[\x00-\x1F\x7F]/', '', $rawSearch), 0, 60);
$isSearching = $searchQuery !== '';

if ($isSearching) {
    $escapedLike = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $searchQuery);
    $likePattern = '%' . $escapedLike . '%';
    $bookingsStmt = $pdo->prepare("
        SELECT b.*,
               p.nation_name,
               p.duration,
               GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), b.payment_deadline)) AS seconds_remaining
        FROM bookings b
        JOIN packages p ON b.package_code = p.package_code
        WHERE b.customer_id = :customer_id
          AND (
               b.booking_reference LIKE :q1 ESCAPE '\\\\'
            OR b.invoice_reference LIKE :q2 ESCAPE '\\\\'
            OR b.package_code LIKE :q3 ESCAPE '\\\\'
            OR p.nation_name LIKE :q4 ESCAPE '\\\\'
            OR CONCAT(b.first_name, ' ', b.last_name) LIKE :q5 ESCAPE '\\\\'
            OR b.email LIKE :q6 ESCAPE '\\\\'
            OR EXISTS (
                SELECT 1
                FROM booking_passengers bp
                WHERE bp.booking_id = b.booking_id
                  AND (
                       CONCAT(bp.first_name, ' ', bp.last_name) LIKE :q7 ESCAPE '\\\\'
                    OR bp.phone LIKE :q8 ESCAPE '\\\\'
                  )
            )
          )
        ORDER BY b.created_at DESC, b.booking_id DESC
    ");
    $bookingsStmt->execute([
        ':customer_id' => $customerId,
        ':q1' => $likePattern,
        ':q2' => $likePattern,
        ':q3' => $likePattern,
        ':q4' => $likePattern,
        ':q5' => $likePattern,
        ':q6' => $likePattern,
        ':q7' => $likePattern,
        ':q8' => $likePattern
    ]);
} else {
    $bookingsStmt = $pdo->prepare("
        SELECT b.*,
               p.nation_name,
               p.duration,
               GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), b.payment_deadline)) AS seconds_remaining
        FROM bookings b
        JOIN packages p ON b.package_code = p.package_code
        WHERE b.customer_id = :customer_id
        ORDER BY b.created_at DESC, b.booking_id DESC
    ");
    $bookingsStmt->execute([':customer_id' => $customerId]);
}

$bookings = $bookingsStmt->fetchAll(PDO::FETCH_ASSOC);

$passengersStmt = $pdo->prepare("
    SELECT passenger_number, first_name, last_name, phone, is_lead
    FROM booking_passengers
    WHERE booking_id = :booking_id
    ORDER BY passenger_number ASC
");

$addonsStmt = $pdo->prepare("
    SELECT a.addon_name, ba.quantity, (ba.unit_price * ba.quantity) AS line_total
    FROM booking_addons ba
    JOIN addons a ON a.addon_code = ba.addon_code
    WHERE ba.booking_id = :booking_id
    ORDER BY a.display_order, a.addon_code
");

$today = date('Y-m-d');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>My Bookings | Teyvat Go</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Roboto+Slab:wght@900&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
  <style>
    .bookings-page {
      max-width: 1050px;
      margin: 0 auto;
      padding: 2.5rem 1.5rem 4rem;
      font-family: 'Inter', system-ui, sans-serif;
    }

    .bookings-page h1 {
      margin: 0 0 1rem;
      color: #053264;
      font-size: 2rem;
      font-weight: 800;
    }

    .booking-search-form {
      display: flex;
      gap: 0.65rem;
      margin-bottom: 1.25rem;
      flex-wrap: wrap;
    }

    .booking-search-form input[type="search"] {
      flex: 1 1 280px;
      min-height: 2.6rem;
      padding: 0.5rem 0.9rem;
      border: 1px solid #b8c4d4;
      border-radius: 999px;
      background: #fff;
      font-size: 0.92rem;
    }

    .booking-search-form button {
      min-height: 2.6rem;
      padding: 0.5rem 1.35rem;
      border: 0;
      border-radius: 999px;
      background: #053264;
      color: #fff;
      font-size: 0.9rem;
      font-weight: 700;
      cursor: pointer;
    }

    .booking-search-clear {
      display: inline-flex;
      align-items: center;
      min-height: 2.6rem;
      padding: 0.5rem 1.15rem;
      border: 1px solid #b8c4d4;
      border-radius: 999px;
      background: #fff;
      color: #053264;
      font-size: 0.9rem;
      font-weight: 600;
      text-decoration: none;
    }

    .booking-search-status {
      margin: 0 0 1.25rem;
      color: #4b5563;
      font-size: 0.9rem;
    }

    .bookings-flash {
      margin: 1rem 0 1.25rem;
      padding: 0.85rem 1.15rem;
      border-radius: 10px;
      font-size: 0.92rem;
      font-weight: 600;
    }

    .bookings-flash.is-success {
      background: #e6f4ea;
      color: #137333;
      border: 1px solid #b7e1c4;
    }

    .bookings-flash.is-error {
      background: #fce8e6;
      color: #c5221f;
      border: 1px solid #f5c2bf;
    }

    .booking-filters {
      display: flex;
      gap: 0.65rem;
      margin-bottom: 1.5rem;
      flex-wrap: wrap;
    }

    .booking-filter-btn {
      padding: 0.45rem 1.15rem;
      border: 0;
      border-radius: 999px;
      background: #e2e6ec;
      color: #1f2937;
      font-size: 0.9rem;
      font-weight: 600;
      cursor: pointer;
    }

    .booking-filter-btn.active {
      background: #b8f2a6;
      color: #111;
    }

    /* Override global .booking-card flex rule from style.css */
    .bookings-page .booking-card {
      display: block !important;
      width: 100%;
      margin-bottom: 1.5rem;
      padding: 1.75rem;
      border: 1px solid #d7e0ec;
      border-radius: 16px;
      background: #ffffff;
      box-shadow: 0 6px 20px rgba(5, 50, 100, 0.06);
    }

    /* Ensure hidden attribute always wins over !important display rule */
    .bookings-page .booking-card[hidden],
    .bookings-page .booking-empty[hidden] {
      display: none !important;
    }

    .bookings-page .booking-card-header {
      display: flex;
      align-items: flex-start;
      justify-content: space-between;
      gap: 1rem;
      padding-bottom: 1.15rem;
      border-bottom: 1px solid #e6ecf3;
    }

    .bookings-page .booking-card-title {
      margin: 0;
      color: #053264;
      font-size: 1.35rem;
      font-weight: 800;
    }

    .bookings-page .booking-card-refs {
      margin: 0.35rem 0 0;
      color: #526277;
      font-size: 0.88rem;
    }

    .bookings-page .booking-header-right {
      display: flex;
      flex-direction: column;
      align-items: flex-end;
      gap: 0.45rem;
    }

    .bookings-page .booking-status-badge {
      padding: 0.35rem 0.9rem;
      border-radius: 999px;
      font-size: 0.8rem;
      font-weight: 700;
      white-space: nowrap;
    }

    .bookings-page .booking-status-badge.status-pending {
      background: #fff4d6;
      color: #8a5a00;
    }

    .bookings-page .booking-status-badge.status-confirmed {
      background: #e6f4ea;
      color: #137333;
    }

    .bookings-page .booking-status-badge.status-cancelled,
    .bookings-page .booking-status-badge.status-expired {
      background: #fce8e6;
      color: #c5221f;
    }

    .bookings-page .countdown-pill {
      display: inline-block;
      margin-top: 0.3rem;
      padding: 0.18rem 0.55rem;
      border-radius: 999px;
      background: #fff4d6;
      color: #8a5a00;
      font-size: 0.78rem;
      font-weight: 700;
    }

    .bookings-page .booking-invoice-link {
      color: #053264;
      font-size: 0.84rem;
      font-weight: 700;
      text-decoration: underline;
    }

    .bookings-page .booking-card-grid {
      display: grid;
      grid-template-columns: 1.25fr 0.9fr 0.95fr 0.9fr 1.6fr;
      gap: 1rem 1.25rem;
      padding: 1.25rem 0;
      border-bottom: 1px solid #e6ecf3;
    }

    .bookings-page .booking-meta-label {
      display: block;
      margin-bottom: 0.2rem;
      color: #6b7a8c;
      font-size: 0.76rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.03em;
    }

    .bookings-page .booking-meta-value {
      color: #111827;
      font-size: 0.94rem;
      font-weight: 600;
    }

    .bookings-page .booking-price {
      color: #053264;
      font-weight: 800;
    }

    .bookings-page .booking-addons-row {
      padding: 0.9rem 0;
      border-bottom: 1px solid #e6ecf3;
    }

    .bookings-page .booking-addons-list {
      display: flex;
      flex-wrap: wrap;
      gap: 0.5rem;
      margin: 0.4rem 0 0;
      padding: 0;
      list-style: none;
    }

    .bookings-page .booking-addons-list li {
      padding: 0.3rem 0.75rem;
      border-radius: 999px;
      background: #eef4fb;
      color: #053264;
      font-size: 0.82rem;
      font-weight: 600;
    }

    .bookings-page .booking-edit-row {
      display: grid;
      grid-template-columns: 240px 1fr;
      align-items: end;
      gap: 1.5rem;
      margin-top: 1.25rem;
    }

    .bookings-page .booking-input-group label {
      display: block;
      margin-bottom: 0.4rem;
      color: #053264;
      font-size: 0.85rem;
      font-weight: 700;
    }

    .bookings-page .booking-input-group input[type="date"] {
      width: 100%;
      min-height: 2.5rem;
      padding: 0.4rem 0.75rem;
      border: 1px solid #b8c4d4;
      border-radius: 8px;
      font-size: 0.95rem;
    }

    .bookings-page .booking-traveler-readonly {
      display: flex;
      align-items: center;
      min-height: 2.5rem;
      padding: 0.4rem 0;
      color: #111827;
      font-size: 1rem;
    }

    .bookings-page .booking-manifest {
      margin-top: 1.5rem;
      padding: 1.15rem 1.25rem;
      border-radius: 12px;
      background: #f5f8fc;
    }

    .bookings-page .booking-manifest-head {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 0.75rem;
      margin-bottom: 0.85rem;
      flex-wrap: wrap;
    }

    .bookings-page .booking-manifest-title {
      margin: 0;
      color: #053264;
      font-size: 0.95rem;
      font-weight: 700;
    }

    .bookings-page .btn-add-passenger {
      padding: 0.35rem 0.9rem;
      border: 1px solid #053264;
      border-radius: 999px;
      background: #fff;
      color: #053264;
      font-size: 0.82rem;
      font-weight: 700;
      cursor: pointer;
    }

    .bookings-page .booking-manifest-list {
      display: flex;
      flex-direction: column;
      gap: 0.65rem;
    }

    .bookings-page .booking-passenger-row {
      display: grid;
      grid-template-columns: 78px 1fr 1fr 1fr 82px;
      align-items: center;
      gap: 0.75rem;
    }

    .bookings-page .passenger-badge {
      color: #053264;
      font-size: 0.8rem;
      font-weight: 700;
    }

    .bookings-page .booking-passenger-row input {
      width: 100%;
      min-height: 2.4rem;
      padding: 0.4rem 0.75rem;
      border: 1px solid #c6d2e1;
      border-radius: 8px;
      background: #fff;
      font-size: 0.92rem;
    }

    .bookings-page .booking-passenger-row input:disabled {
      background: #eef2f6;
      color: #4b5563;
    }

    .bookings-page .btn-remove-passenger {
      padding: 0.4rem 0.75rem;
      border: 1px solid #e5b3ae;
      border-radius: 8px;
      background: #fff;
      color: #b42318;
      font-size: 0.8rem;
      font-weight: 700;
      cursor: pointer;
    }

    .bookings-page .booking-card-actions {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 1rem;
      margin-top: 1.5rem;
      padding-top: 1.15rem;
      border-top: 1px solid #e6ecf3;
    }

    .bookings-page .btn-booking-cancel,
    .bookings-page .btn-booking-update {
      min-height: 2.6rem;
      padding: 0.55rem 1.35rem;
      border: 0;
      border-radius: 999px;
      font-size: 0.9rem;
      font-weight: 700;
      cursor: pointer;
      transition: opacity 0.2s ease;
    }

    .bookings-page .btn-booking-cancel {
      background: #fff;
      color: #b42318;
      border: 1px solid #e5b3ae;
    }

    .bookings-page .btn-booking-update {
      background: #053264;
      color: #fff;
    }

    .bookings-page .btn-booking-cancel:hover,
    .bookings-page .btn-booking-update:hover {
      opacity: 0.88;
    }

    .bookings-page .booking-empty {
      padding: 2rem;
      border-radius: 14px;
      background: #f5f8fc;
      color: #4b5563;
      text-align: center;
      font-weight: 500;
    }

    @media (max-width: 900px) {
      .bookings-page .booking-card-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
      }
    }

    @media (max-width: 768px) {
      .bookings-page .booking-edit-row,
      .bookings-page .booking-passenger-row {
        grid-template-columns: 1fr;
      }

      .bookings-page .booking-card-actions {
        flex-direction: column-reverse;
        align-items: stretch;
      }

      .bookings-page .booking-header-right {
        align-items: flex-start;
      }
    }
  </style>
</head>
<body>
  <div class="header-wrapper"><?php require __DIR__ . '/includes/navbar.php'; ?></div>

  <main class="bookings-page">
    <h1>My Bookings</h1>

    <form class="booking-search-form" action="bookings.php" method="GET" role="search" aria-label="Look up a booking">
      <input type="search" name="q" maxlength="60"
        placeholder="Search Booking Ref (TGV-...), Invoice (INV-...), package, or traveler..."
        value="<?= htmlspecialchars($searchQuery, ENT_QUOTES, 'UTF-8') ?>">
      <button type="submit">Search</button>
      <?php if ($isSearching): ?>
        <a class="booking-search-clear" href="bookings.php">Clear</a>
      <?php endif; ?>
    </form>

    <?php if ($flashSuccess !== ''): ?>
      <div class="bookings-flash is-success" role="status">
        <?= htmlspecialchars($flashSuccess, ENT_QUOTES, 'UTF-8') ?>
      </div>
    <?php endif; ?>

    <?php if ($flashError !== ''): ?>
      <div class="bookings-flash is-error" role="alert">
        <?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?>
      </div>
    <?php endif; ?>

    <?php if ($isSearching): ?>
      <p class="booking-search-status" role="status">
        Showing <?= count($bookings) ?> matching booking<?= count($bookings) === 1 ? '' : 's' ?>
        for &ldquo;<?= htmlspecialchars($searchQuery, ENT_QUOTES, 'UTF-8') ?>&rdquo; across all statuses.
      </p>
    <?php else: ?>
      <div class="booking-filters" role="group" aria-label="Filter bookings by status">
        <button type="button" class="booking-filter-btn active" data-booking-filter="upcoming" aria-pressed="true">Upcoming</button>
        <button type="button" class="booking-filter-btn" data-booking-filter="past" aria-pressed="false">Past</button>
        <button type="button" class="booking-filter-btn" data-booking-filter="cancelled" aria-pressed="false">Cancelled</button>
      </div>
    <?php endif; ?>

    <div class="booking-empty" data-booking-empty <?= ($isSearching && count($bookings) === 0) ? '' : 'hidden' ?>>
      <p data-booking-empty-message>
        <?= $isSearching
          ? 'No bookings matched your search. Check the reference code and try again.'
          : 'No trips booked yet. Once you make a booking, your upcoming adventures will appear here.' ?>
      </p>
    </div>

    <?php foreach ($bookings as $booking): ?>
      <?php
        $code = $booking['package_code'];
        $meta = $packageMeta[$code] ?? [
            'nation' => $booking['nation_name'] ?? $code,
            'duration' => $booking['duration'] ?? '—'
        ];
        $statusRaw = $booking['booking_status'];
        $isPending = $statusRaw === 'Pending';

        if ($statusRaw === 'Cancelled' || $statusRaw === 'Expired') {
            $filterBucket = 'cancelled';
        } elseif ($booking['travel_date'] < $today) {
            $filterBucket = 'past';
        } else {
            $filterBucket = 'upcoming';
        }

        $passengersStmt->execute([':booking_id' => (int)$booking['booking_id']]);
        $passengers = $passengersStmt->fetchAll(PDO::FETCH_ASSOC);
        if ($passengers === []) {
            $passengers = [[
                'passenger_number' => 1,
                'first_name' => $booking['first_name'],
                'last_name' => $booking['last_name'],
                'phone' => $booking['phone'],
                'is_lead' => 1
            ]];
        }

        $addonsStmt->execute([':booking_id' => (int)$booking['booking_id']]);
        $addons = $addonsStmt->fetchAll(PDO::FETCH_ASSOC);
      ?>
      <article class="booking-card" data-booking-status="<?= htmlspecialchars($filterBucket, ENT_QUOTES, 'UTF-8') ?>">
        <div class="booking-card-header">
          <div>
            <h2 class="booking-card-title">
              <?= htmlspecialchars($code . ' — ' . $meta['nation'], ENT_QUOTES, 'UTF-8') ?>
            </h2>
            <p class="booking-card-refs">
              Booking Ref: <strong><?= htmlspecialchars($booking['booking_reference'] ?? '—', ENT_QUOTES, 'UTF-8') ?></strong>
              &nbsp;•&nbsp;
              Invoice: <strong><?= htmlspecialchars($booking['invoice_reference'] ?? '—', ENT_QUOTES, 'UTF-8') ?></strong>
            </p>
          </div>
          <div class="booking-header-right">
            <span class="booking-status-badge status-<?= htmlspecialchars(strtolower($statusRaw), ENT_QUOTES, 'UTF-8') ?>">
              <?= htmlspecialchars($statusRaw, ENT_QUOTES, 'UTF-8') ?>
              <?php if (!empty($booking['payment_status']) && strcasecmp($booking['payment_status'], $statusRaw) !== 0): ?>
                • <?= htmlspecialchars($booking['payment_status'], ENT_QUOTES, 'UTF-8') ?>
              <?php endif; ?>
            </span>
            <?php if (!empty($booking['booking_reference'])): ?>
              <a class="booking-invoice-link" href="booking-confirmation.php?reference=<?= rawurlencode($booking['booking_reference']) ?>">
                View Invoice &amp; Confirmation
              </a>
            <?php endif; ?>
          </div>
        </div>

        <div class="booking-card-grid">
          <div>
            <span class="booking-meta-label">Payment Deadline</span>
            <span class="booking-meta-value">
              <?= $booking['payment_deadline']
                ? htmlspecialchars(date('M j, Y g:i A', strtotime($booking['payment_deadline'])), ENT_QUOTES, 'UTF-8')
                : '—' ?>
            </span>
            <?php if ($isPending && !empty($booking['payment_deadline'])): ?>
              <span class="countdown-pill" data-seconds-remaining="<?= (int)($booking['seconds_remaining'] ?? 0) ?>" aria-live="off">
                Calculating...
              </span>
            <?php endif; ?>
          </div>
          <div>
            <span class="booking-meta-label">Duration</span>
            <span class="booking-meta-value"><?= htmlspecialchars($meta['duration'], ENT_QUOTES, 'UTF-8') ?></span>
          </div>
          <div>
            <span class="booking-meta-label">Lead Traveler</span>
            <span class="booking-meta-value">
              <?= htmlspecialchars($booking['first_name'] . ' ' . $booking['last_name'], ENT_QUOTES, 'UTF-8') ?>
            </span>
          </div>
          <div>
            <span class="booking-meta-label">Total Price</span>
            <span class="booking-meta-value booking-price">
              <?= number_format((float)$booking['total_price'], 2) ?> PHP
            </span>
          </div>
          <div>
            <span class="booking-meta-label">Contact Info</span>
            <span class="booking-meta-value">
              <?= htmlspecialchars($booking['email'], ENT_QUOTES, 'UTF-8') ?> &nbsp;|&nbsp;
              <?= htmlspecialchars($booking['phone'], ENT_QUOTES, 'UTF-8') ?>
            </span>
          </div>
        </div>

        <?php if ($addons !== []): ?>
          <div class="booking-addons-row">
            <span class="booking-meta-label">Selected Add-Ons</span>
            <ul class="booking-addons-list">
              <?php foreach ($addons as $addon): ?>
                <li>
                  <?= htmlspecialchars($addon['addon_name'], ENT_QUOTES, 'UTF-8') ?> &times; <?= (int)$addon['quantity'] ?>
                  (<?= htmlspecialchars(number_format((float)$addon['line_total'], 2), ENT_QUOTES, 'UTF-8') ?> PHP)
                </li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>

        <form method="post" action="bookings.php" class="booking-manage-form">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
          <input type="hidden" name="booking_id" value="<?= (int)$booking['booking_id'] ?>">

          <div class="booking-edit-row">
            <div class="booking-input-group">
              <label for="date-<?= (int)$booking['booking_id'] ?>">Travel Date</label>
              <input
                id="date-<?= (int)$booking['booking_id'] ?>"
                type="date"
                name="travel_date"
                min="<?= htmlspecialchars($minTravelDate, ENT_QUOTES, 'UTF-8') ?>"
                value="<?= htmlspecialchars($booking['travel_date'], ENT_QUOTES, 'UTF-8') ?>"
                <?= $isPending ? 'required' : 'disabled' ?>
              >
            </div>
            <div class="booking-input-group">
              <label>Travelers</label>
              <div class="booking-traveler-readonly">
                <strong data-pax-count><?= (int)$booking['travelers'] ?></strong>
              </div>
            </div>
          </div>

          <div class="booking-manifest">
            <div class="booking-manifest-head">
              <h3 class="booking-manifest-title">
                Passenger Manifest (<span data-pax-count><?= count($passengers) ?></span>)
              </h3>
              <?php if ($isPending): ?>
                <button type="button" class="btn-add-passenger" data-add-passenger>+ Add Traveler</button>
              <?php endif; ?>
            </div>
            <div class="booking-manifest-list" data-passenger-list>
              <?php foreach ($passengers as $idx => $p): ?>
                <div class="booking-passenger-row" data-passenger-row>
                  <span class="passenger-badge">
                    #<?= $idx + 1 ?><?= $idx === 0 ? ' Lead' : '' ?>
                  </span>
                  <input
                    type="text"
                    name="passengers[<?= $idx ?>][first_name]"
                    value="<?= htmlspecialchars($p['first_name'], ENT_QUOTES, 'UTF-8') ?>"
                    placeholder="First Name"
                    maxlength="100"
                    <?= $isPending ? 'required' : 'disabled' ?>
                  >
                  <input
                    type="text"
                    name="passengers[<?= $idx ?>][last_name]"
                    value="<?= htmlspecialchars($p['last_name'], ENT_QUOTES, 'UTF-8') ?>"
                    placeholder="Last Name"
                    maxlength="100"
                    <?= $isPending ? 'required' : 'disabled' ?>
                  >
                  <input
                    type="tel"
                    name="passengers[<?= $idx ?>][phone]"
                    value="<?= htmlspecialchars($p['phone'], ENT_QUOTES, 'UTF-8') ?>"
                    pattern="09[0-9]{8,9}"
                    maxlength="11"
                    placeholder="09XXXXXXXXX"
                    <?= $isPending ? 'required' : 'disabled' ?>
                  >
                  <?php if ($isPending && $idx > 0): ?>
                    <button type="button" class="btn-remove-passenger" data-remove-passenger>Remove</button>
                  <?php else: ?>
                    <span></span>
                  <?php endif; ?>
                </div>
              <?php endforeach; ?>
            </div>
          </div>

          <?php if ($isPending): ?>
            <div class="booking-card-actions">
              <button
                type="submit"
                name="action"
                value="cancel"
                class="btn-booking-cancel"
                onclick="return confirm('Are you sure you want to cancel this reservation?');"
              >
                Cancel Reservation
              </button>
              <button type="submit" name="action" value="update" class="btn-booking-update">
                Save Changes
              </button>
            </div>
          <?php endif; ?>
        </form>
      </article>
    <?php endforeach; ?>
  </main>

  <script>
    (function () {
      document.querySelectorAll('.booking-manage-form').forEach(function (form) {
        const list = form.querySelector('[data-passenger-list]');
        const addBtn = form.querySelector('[data-add-passenger]');
        const card = form.closest('.booking-card');
        if (!list) return;

        function reindex() {
          const rows = Array.from(list.querySelectorAll('[data-passenger-row]'));
          rows.forEach(function (row, idx) {
            const badge = row.querySelector('.passenger-badge');
            if (badge) badge.textContent = '#' + (idx + 1) + (idx === 0 ? ' Lead' : '');
            const inputs = row.querySelectorAll('input');
            if (inputs[0]) inputs[0].name = 'passengers[' + idx + '][first_name]';
            if (inputs[1]) inputs[1].name = 'passengers[' + idx + '][last_name]';
            if (inputs[2]) inputs[2].name = 'passengers[' + idx + '][phone]';
          });
          if (card) {
            card.querySelectorAll('[data-pax-count]').forEach(function (el) {
              el.textContent = String(rows.length);
            });
          }
          if (addBtn) addBtn.disabled = rows.length >= 20;
        }

        if (addBtn) {
          addBtn.addEventListener('click', function () {
            const rows = list.querySelectorAll('[data-passenger-row]');
            if (rows.length >= 20) return;

            const row = document.createElement('div');
            row.className = 'booking-passenger-row';
            row.setAttribute('data-passenger-row', '');

            const badge = document.createElement('span');
            badge.className = 'passenger-badge';

            const first = document.createElement('input');
            first.type = 'text';
            first.placeholder = 'First Name';
            first.maxLength = 100;
            first.required = true;

            const last = document.createElement('input');
            last.type = 'text';
            last.placeholder = 'Last Name';
            last.maxLength = 100;
            last.required = true;

            const phone = document.createElement('input');
            phone.type = 'tel';
            phone.placeholder = '09XXXXXXXXX';
            phone.pattern = '09[0-9]{8,9}';
            phone.maxLength = 11;
            phone.required = true;

            const removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'btn-remove-passenger';
            removeBtn.setAttribute('data-remove-passenger', '');
            removeBtn.textContent = 'Remove';

            row.append(badge, first, last, phone, removeBtn);
            list.appendChild(row);
            reindex();
          });
        }

        list.addEventListener('click', function (e) {
          const btn = e.target.closest('[data-remove-passenger]');
          if (!btn) return;
          const row = btn.closest('[data-passenger-row]');
          if (!row) return;
          row.remove();
          reindex();
        });
      });

      const filters = document.querySelectorAll('[data-booking-filter]');
      const cards = document.querySelectorAll('[data-booking-status]');
      const emptyState = document.querySelector('[data-booking-empty]');
      const emptyMessage = emptyState ? emptyState.querySelector('[data-booking-empty-message]') : null;

      if (filters.length && emptyState && emptyMessage) {
        const emptyMessages = {
          upcoming: 'No trips booked yet. Once you make a booking, your upcoming adventures will appear here.',
          past: 'You do not have any past trips yet.',
          cancelled: 'You do not have any cancelled trips.'
        };

        function showStatus(status) {
          let hasVisible = false;

          cards.forEach(function (card) {
            const isMatch = card.dataset.bookingStatus === status;
            card.hidden = !isMatch;
            if (isMatch) hasVisible = true;
          });

          emptyState.hidden = hasVisible;
          emptyMessage.textContent = emptyMessages[status] || emptyMessages.upcoming;

          filters.forEach(function (btn) {
            const active = btn.dataset.bookingFilter === status;
            btn.classList.toggle('active', active);
            btn.setAttribute('aria-pressed', String(active));
          });
        }

        filters.forEach(function (btn) {
          btn.addEventListener('click', function () {
            showStatus(btn.dataset.bookingFilter);
          });
        });

        showStatus('upcoming');
      }
    }());
  </script>
  <script src="script.js?v=<?= filemtime(__DIR__ . '/script.js') ?>"></script>
</body>
</html>