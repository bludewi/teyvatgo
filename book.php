<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/booking-inventory.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: about.php#trips');
    exit;
}

$packageCode = $_POST['package_code'] ?? '';
$packageCode = is_string($packageCode) ? strtoupper(trim($packageCode)) : '';
require_customer(booking_return_to($packageCode));

release_expired_pending_bookings($pdo);

$firstName = $_POST['first_name'] ?? '';
$lastName = $_POST['last_name'] ?? '';
$email = $_POST['email'] ?? '';
$phone = $_POST['phone'] ?? '';
$travelDate = $_POST['travel_date'] ?? '';
$travelers = filter_var($_POST['travelers'] ?? null, FILTER_VALIDATE_INT);
$date = is_string($travelDate) ? DateTime::createFromFormat('!Y-m-d', $travelDate) : false;
$dateErrors = DateTime::getLastErrors();
$validDate = $date instanceof DateTime
    && ($dateErrors === false || ($dateErrors['warning_count'] === 0 && $dateErrors['error_count'] === 0))
    && $date->format('Y-m-d') === $travelDate
    && $travelDate >= date('Y-m-d');

if (!csrf_token_is_valid($_POST['csrf_token'] ?? null)) {
    $_SESSION['flash'] = ['type' => 'error', 'text' => 'Your session expired. Please try again.'];
} elseif (
    !preg_match('/^[A-Z0-9-]{2,20}$/', $packageCode)
    || !is_string($firstName) || preg_match("/^[\\p{L}\\p{M}][\\p{L}\\p{M}\\s'-]{0,99}$/u", trim($firstName)) !== 1
    || !is_string($lastName) || preg_match("/^[\\p{L}\\p{M}][\\p{L}\\p{M}\\s'-]{0,99}$/u", trim($lastName)) !== 1
    || !is_string($email) || !filter_var(trim($email), FILTER_VALIDATE_EMAIL) || mb_strlen(trim($email)) > 150
    || !is_string($phone) || preg_match('/^[0-9+()\\-\\s]{7,20}$/', trim($phone)) !== 1
    || !$validDate
    || $travelers === false || $travelers < 1 || $travelers > 20
    || ($_POST['agree_terms'] ?? null) !== 'on'
) {
    $_SESSION['flash'] = ['type' => 'error', 'text' => 'Check the booking details and accept the booking terms before submitting.'];
} else {
    $pdo->beginTransaction();
    try {
        $inventoryStatement = $pdo->prepare("
            SELECT available_slots
            FROM package_inventory
            WHERE package_code = :package_code
            FOR UPDATE
        ");
        $inventoryStatement->execute([':package_code' => $packageCode]);
        $availableSlots = $inventoryStatement->fetchColumn();

        $packageStatement = $pdo->prepare("
            SELECT base_price, is_active
            FROM packages
            WHERE package_code = :package_code
            FOR UPDATE
        ");
        $packageStatement->execute([':package_code' => $packageCode]);
        $package = $packageStatement->fetch();

        if ($availableSlots === false || !$package || (int)$package['is_active'] !== 1) {
            $pdo->rollBack();
            $_SESSION['flash'] = ['type' => 'error', 'text' => 'This package is not currently available for booking.'];
        } elseif ((int)$availableSlots < $travelers) {
            $pdo->rollBack();
            $_SESSION['flash'] = ['type' => 'error', 'text' => 'There are not enough available slots for the selected number of travelers.'];
        } else {
            // 1. Booking Reference: short 6-char code without confusing 0/O/1/I/L
              // 1. Booking Reference: short 6-char code without confusing 0/O/1/I/L
                $chars = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
                $code = '';
                for ($i = 0; $i < 6; $i++) {
                    $code .= $chars[random_int(0, strlen($chars) - 1)];
                }
                $bookingReference = 'TG-' . $code;

                // 2. Temporary placeholder invoice reference before we know the auto-increment booking_id
                $tempInvoice = 'TMP-' . strtoupper(bin2hex(random_bytes(4)));
            $totalPrice = (float)$package['base_price'] * $travelers;

            $insertBooking = $pdo->prepare("
                INSERT INTO bookings (
                    booking_reference, invoice_reference, booking_status, payment_status,
                    payment_deadline, customer_id, package_code, first_name, last_name,
                    email, phone, travel_date, travelers, total_price
                ) VALUES (
                    :booking_reference, :invoice_reference, 'Pending', 'Pending',
                    DATE_ADD(NOW(), INTERVAL 24 HOUR), :customer_id, :package_code,
                    :first_name, :last_name, :email, :phone, :travel_date, :travelers, :total_price
                )
            ");
            $insertBooking->execute([
                ':booking_reference' => $bookingReference,
                ':invoice_reference' => $invoiceReference,
                ':customer_id' => (int)$_SESSION['user_id'],
                ':package_code' => $packageCode,
                ':first_name' => trim($firstName),
                ':last_name' => trim($lastName),
                ':email' => trim($email),
                ':phone' => trim($phone),
                ':travel_date' => $travelDate,
                ':travelers' => $travelers,
                ':total_price' => $totalPrice
            ]);
            $bookingId = (int)$pdo->lastInsertId();

            $invoiceReference = 'INV-' . date('Y') . '-' . str_pad((string)$bookingId, 4, '0', STR_PAD_LEFT);
            $pdo->prepare('UPDATE bookings SET invoice_reference = :inv WHERE booking_id = :id')
                ->execute([':inv' => $invoiceReference, ':id' => $bookingId]);
            $insertPassenger = $pdo->prepare("
                INSERT INTO booking_passengers (
                    booking_id, passenger_number, first_name, last_name, phone, is_lead
                ) VALUES (:booking_id, 1, :first_name, :last_name, :phone, 1)
            ");
            $insertPassenger->execute([
                ':booking_id' => $bookingId,
                ':first_name' => trim($firstName),
                ':last_name' => trim($lastName),
                ':phone' => trim($phone)
            ]);

            $deadlineStatement = $pdo->prepare('SELECT payment_deadline FROM bookings WHERE booking_id = :booking_id');
            $deadlineStatement->execute([':booking_id' => $bookingId]);
            $paymentDeadline = $deadlineStatement->fetchColumn();
            if ($paymentDeadline === false) {
                throw new RuntimeException('Could not read the payment deadline for the new reservation.');
            }

            $reserveSlots = $pdo->prepare("
                UPDATE package_inventory
                SET available_slots = available_slots - :travelers
                WHERE package_code = :package_code AND available_slots >= :minimum_slots
            ");
            $reserveSlots->execute([
                ':travelers' => $travelers,
                ':package_code' => $packageCode,
                ':minimum_slots' => $travelers
            ]);
            if ($reserveSlots->rowCount() !== 1) {
                throw new RuntimeException('Could not reserve the selected package slots.');
            }

            $pdo->commit();
            $_SESSION['flash'] = [
                'type' => 'success',
                'reservation_created' => true,
                'booking_reference' => $bookingReference,
                'invoice_reference' => $invoiceReference,
                'payment_deadline' => $paymentDeadline,
                'text' => 'Your reservation has been submitted and is pending payment.'
            ];
        }
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

header('Location: bookings.php');
exit;
