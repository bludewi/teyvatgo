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
