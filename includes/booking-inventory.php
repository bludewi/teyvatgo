<?php
function release_expired_pending_bookings(PDO $pdo): void
{
    $pdo->beginTransaction();

    try {
        $packages = $pdo->query("
            SELECT DISTINCT package_code
            FROM bookings
            WHERE booking_reference IS NOT NULL
              AND booking_status = 'Pending'
              AND payment_deadline IS NOT NULL
              AND payment_deadline <= NOW()
            ORDER BY package_code
        ")->fetchAll(PDO::FETCH_COLUMN);

        $lockInventory = $pdo->prepare("
            SELECT package_code
            FROM package_inventory
            WHERE package_code = :package_code
            FOR UPDATE
        ");
        foreach ($packages as $packageCode) {
            $lockInventory->execute([':package_code' => $packageCode]);
            if ($lockInventory->fetchColumn() === false) {
                throw new RuntimeException('Inventory is missing for an expired booking.');
            }
        }

        $expiredBookings = $pdo->query("
            SELECT booking_id, package_code, travelers
            FROM bookings
            WHERE booking_reference IS NOT NULL
              AND booking_status = 'Pending'
              AND payment_deadline IS NOT NULL
              AND payment_deadline <= NOW()
            ORDER BY package_code, booking_id
            FOR UPDATE
        ")->fetchAll();

        $expireBooking = $pdo->prepare("
            UPDATE bookings
            SET booking_status = 'Expired', payment_status = 'Expired'
            WHERE booking_id = :booking_id AND booking_status = 'Pending'
        ");
        $releaseSlots = $pdo->prepare("
            UPDATE package_inventory
            SET available_slots = LEAST(total_slots, available_slots + :travelers)
            WHERE package_code = :package_code
        ");

        foreach ($expiredBookings as $booking) {
            $expireBooking->execute([':booking_id' => (int)$booking['booking_id']]);
            if ($expireBooking->rowCount() !== 1) {
                continue;
            }

            $releaseSlots->execute([
                ':travelers' => (int)$booking['travelers'],
                ':package_code' => $booking['package_code']
            ]);
            if ($releaseSlots->rowCount() !== 1) {
                throw new RuntimeException('Could not release inventory for an expired booking.');
            }
        }

        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $exception;
    }
}

function get_package_availability(PDO $pdo): array
{
    $stmt = $pdo->query("
        SELECT pi.package_code, pi.available_slots
        FROM package_inventory pi
        JOIN packages p ON p.package_code = pi.package_code
        WHERE p.is_active = 1
    ");

    $availability = [];
    foreach ($stmt->fetchAll() as $row) {
        $availability[$row['package_code']] = (int)$row['available_slots'];
    }

    return $availability;
}

function cancel_pending_booking(PDO $pdo, int $bookingId, int $customerId): bool
{
    if ($bookingId < 1 || $customerId < 1) {
        return false;
    }

    $candidateStmt = $pdo->prepare("
        SELECT booking_reference, booking_status, package_code
        FROM bookings
        WHERE booking_id = :booking_id
          AND customer_id = :customer_id
    ");
    $candidateStmt->execute([
        ':booking_id' => $bookingId,
        ':customer_id' => $customerId
    ]);
    $candidate = $candidateStmt->fetch();
    if (!$candidate || $candidate['booking_reference'] === null || $candidate['booking_status'] !== 'Pending') {
        return false;
    }

    $pdo->beginTransaction();
    try {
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

        $lockBooking = $pdo->prepare("
            SELECT booking_reference, booking_status, package_code, travelers
            FROM bookings
            WHERE booking_id = :booking_id
              AND customer_id = :customer_id
            FOR UPDATE
        ");
        $lockBooking->execute([
            ':booking_id' => $bookingId,
            ':customer_id' => $customerId
        ]);
        $booking = $lockBooking->fetch();
        if (!$booking || $booking['booking_reference'] === null || $booking['booking_status'] !== 'Pending') {
            $pdo->commit();
            return false;
        }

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
        if ($cancelStmt->rowCount() !== 1) {
            $pdo->commit();
            return false;
        }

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
            throw new RuntimeException('Could not release inventory for the cancelled booking.');
        }

        $pdo->commit();
        return true;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}