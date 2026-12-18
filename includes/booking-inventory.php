<?php
function release_expired_pending_bookings(PDO $pdo): void
{
    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) {
        $pdo->beginTransaction();
    }

    try {
        $packageStatement = $pdo->query("
            SELECT DISTINCT package_code
            FROM bookings
            WHERE booking_status = 'Pending'
              AND booking_reference IS NOT NULL
              AND payment_deadline IS NOT NULL
              AND payment_deadline <= NOW()
            ORDER BY package_code
        ");
        $packageCodes = $packageStatement->fetchAll(PDO::FETCH_COLUMN);
        $lockInventory = $pdo->prepare("
            SELECT package_code
            FROM package_inventory
            WHERE package_code = :package_code
            FOR UPDATE
        ");
        foreach ($packageCodes as $packageCode) {
            $lockInventory->execute([':package_code' => $packageCode]);
            if ($lockInventory->fetchColumn() === false) {
                throw new RuntimeException('Package inventory is missing for an expired booking.');
            }
        }

        $expiredBookings = $pdo->query("
            SELECT booking_id, package_code, travelers
            FROM bookings
            WHERE booking_status = 'Pending'
              AND booking_reference IS NOT NULL
              AND payment_deadline IS NOT NULL
              AND payment_deadline <= NOW()
            ORDER BY package_code, booking_id
            FOR UPDATE
        ")->fetchAll();

        if ($expiredBookings !== []) {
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
        }

        if ($ownsTransaction) {
            $pdo->commit();
        }
    } catch (Throwable $exception) {
        if ($ownsTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $exception;
    }
}

function get_package_availability(PDO $pdo): array
{
    $statement = $pdo->query("
        SELECT package_code, available_slots
        FROM package_inventory
        ORDER BY package_code
    ");

    $availability = [];
    foreach ($statement->fetchAll() as $row) {
        $availability[$row['package_code']] = (int)$row['available_slots'];
    }

    return $availability;
}

function cancel_pending_booking(PDO $pdo, int $bookingId, int $customerId): bool
{
    $pdo->beginTransaction();

    try {
        $candidateStatement = $pdo->prepare("
            SELECT booking_reference, booking_status, package_code
            FROM bookings
            WHERE booking_id = :booking_id AND customer_id = :customer_id
        ");
        $candidateStatement->execute([
            ':booking_id' => $bookingId,
            ':customer_id' => $customerId
        ]);
        $candidate = $candidateStatement->fetch();

        if (
            !$candidate ||
            $candidate['booking_reference'] === null ||
            $candidate['booking_status'] !== 'Pending'
        ) {
            $pdo->commit();
            return false;
        }

        $lockInventory = $pdo->prepare("
            SELECT package_code
            FROM package_inventory
            WHERE package_code = :package_code
            FOR UPDATE
        ");
        $lockInventory->execute([':package_code' => $candidate['package_code']]);
        if ($lockInventory->fetchColumn() === false) {
            throw new RuntimeException('Package inventory is missing for the pending booking.');
        }

        $bookingStatement = $pdo->prepare("
            SELECT booking_reference, booking_status, package_code, travelers
            FROM bookings
            WHERE booking_id = :booking_id AND customer_id = :customer_id
            FOR UPDATE
        ");
        $bookingStatement->execute([
            ':booking_id' => $bookingId,
            ':customer_id' => $customerId
        ]);
        $booking = $bookingStatement->fetch();

        if (
            !$booking ||
            $booking['booking_reference'] === null ||
            $booking['booking_status'] !== 'Pending'
        ) {
            $pdo->commit();
            return false;
        }

        $cancelStatement = $pdo->prepare("
            UPDATE bookings
            SET booking_status = 'Cancelled'
            WHERE booking_id = :booking_id AND booking_status = 'Pending'
        ");
        $cancelStatement->execute([':booking_id' => $bookingId]);
        if ($cancelStatement->rowCount() !== 1) {
            $pdo->commit();
            return false;
        }

        $releaseStatement = $pdo->prepare("
            UPDATE package_inventory
            SET available_slots = LEAST(total_slots, available_slots + :travelers)
            WHERE package_code = :package_code
        ");
        $releaseStatement->execute([
            ':travelers' => (int)$booking['travelers'],
            ':package_code' => $booking['package_code']
        ]);
        if ($releaseStatement->rowCount() !== 1) {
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
