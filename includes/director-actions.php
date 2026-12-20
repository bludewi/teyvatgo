<?php
function director_set_booking_status(PDO $pdo, int $bookingId, string $newStatus): void
{
    if (!in_array($newStatus, ['Confirmed', 'Cancelled'], true)) {
        throw new DomainException('Choose a valid booking status.');
    }

    $candidateStatement = $pdo->prepare("
        SELECT booking_reference, booking_status, package_code
        FROM bookings
        WHERE booking_id = :booking_id
    ");
    $candidateStatement->execute([':booking_id' => $bookingId]);
    $candidate = $candidateStatement->fetch();
    if (!$candidate) {
        throw new DomainException('Booking not found.');
    }

    $pdo->beginTransaction();
    try {
        $mustReleaseInventory = $newStatus === 'Cancelled'
            && $candidate['booking_reference'] !== null
            && in_array($candidate['booking_status'], ['Pending', 'Confirmed'], true);

        if ($mustReleaseInventory) {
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

        $bookingStatement = $pdo->prepare("
            SELECT booking_reference, booking_status, payment_status, package_code, travelers
            FROM bookings
            WHERE booking_id = :booking_id
            FOR UPDATE
        ");
        $bookingStatement->execute([':booking_id' => $bookingId]);
        $booking = $bookingStatement->fetch();

        if (!$booking) {
            throw new DomainException('Booking not found.');
        }
        if ($booking['booking_status'] === $newStatus) {
            $pdo->commit();
            return;
        }
        if (
            !in_array($booking['booking_status'], ['Pending', 'Confirmed'], true) ||
            ($newStatus === 'Confirmed' && $booking['booking_status'] !== 'Pending')
        ) {
            throw new DomainException('This booking cannot transition to the selected status.');
        }

        if ($newStatus === 'Confirmed') {
            // Confirm 'Paid' matches your bookings.payment_status ENUM in teyvat-go.sql
            $updateBooking = $pdo->prepare("
                UPDATE bookings
                SET booking_status = 'Confirmed', payment_status = 'Paid'
                WHERE booking_id = :booking_id
            ");
            $updateBooking->execute([':booking_id' => $bookingId]);
        } else {
            // Optional: also update payment_status here once your ENUM's refund/cancelled value is confirmed
            $updateBooking = $pdo->prepare("
                UPDATE bookings
                SET booking_status = 'Cancelled'
                WHERE booking_id = :booking_id
            ");
            $updateBooking->execute([':booking_id' => $bookingId]);
        }

        if ($newStatus === 'Cancelled' && $booking['booking_reference'] !== null) {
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
                throw new RuntimeException('Could not release package inventory for the cancelled booking.');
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

function director_update_passenger(PDO $pdo, int $passengerId, string $firstName, string $lastName, string $phone): void
{
    $pdo->beginTransaction();
    try {
        $passengerStatement = $pdo->prepare("
            SELECT bp.booking_id, bp.is_lead, b.booking_reference, b.booking_status
            FROM booking_passengers bp
            JOIN bookings b ON b.booking_id = bp.booking_id
            WHERE bp.passenger_id = :passenger_id
            FOR UPDATE
        ");
        $passengerStatement->execute([':passenger_id' => $passengerId]);
        $passenger = $passengerStatement->fetch();
        if (!$passenger) {
            throw new DomainException('Passenger record not found.');
        }
        if (
            $passenger['booking_reference'] !== null
            && !in_array($passenger['booking_status'], ['Pending', 'Confirmed'], true)
        ) {
            throw new DomainException('Cannot edit passengers on a cancelled or expired booking.');
        }

        $updatePassenger = $pdo->prepare("
            UPDATE booking_passengers
            SET first_name = :first_name, last_name = :last_name, phone = :phone
            WHERE passenger_id = :passenger_id
        ");
        $updatePassenger->execute([
            ':first_name' => $firstName,
            ':last_name' => $lastName,
            ':phone' => $phone,
            ':passenger_id' => $passengerId
        ]);

        if ((int)$passenger['is_lead'] === 1) {
            $updateBooking = $pdo->prepare("
                UPDATE bookings
                SET first_name = :first_name, last_name = :last_name, phone = :phone
                WHERE booking_id = :booking_id
            ");
            $updateBooking->execute([
                ':first_name' => $firstName,
                ':last_name' => $lastName,
                ':phone' => $phone,
                ':booking_id' => (int)$passenger['booking_id']
            ]);
        }

        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function director_delete_passenger(PDO $pdo, int $passengerId): void
{
    $candidateStatement = $pdo->prepare("
        SELECT b.booking_id, b.booking_reference, b.booking_status, b.package_code
        FROM booking_passengers bp
        JOIN bookings b ON b.booking_id = bp.booking_id
        WHERE bp.passenger_id = :passenger_id
    ");
    $candidateStatement->execute([':passenger_id' => $passengerId]);
    $candidate = $candidateStatement->fetch();
    if (!$candidate) {
        throw new DomainException('Passenger record not found.');
    }

    $pdo->beginTransaction();
    try {
        $holdsInventory = $candidate['booking_reference'] !== null
            && in_array($candidate['booking_status'], ['Pending', 'Confirmed'], true);

        if ($candidate['booking_reference'] !== null && !$holdsInventory) {
            throw new DomainException('Cannot remove passengers from a cancelled or expired booking.');
        }

        if ($holdsInventory) {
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

        $bookingStatement = $pdo->prepare("
            SELECT booking_id, booking_reference, booking_status, package_code, travelers, total_price
            FROM bookings
            WHERE booking_id = :booking_id
            FOR UPDATE
        ");
        $bookingStatement->execute([':booking_id' => (int)$candidate['booking_id']]);
        $booking = $bookingStatement->fetch();
        if (!$booking) {
            throw new DomainException('Booking not found.');
        }

        $passengersStatement = $pdo->prepare("
            SELECT passenger_id, passenger_number, first_name, last_name, phone
            FROM booking_passengers
            WHERE booking_id = :booking_id
            ORDER BY passenger_number
            FOR UPDATE
        ");
        $passengersStatement->execute([':booking_id' => (int)$booking['booking_id']]);
        $passengers = $passengersStatement->fetchAll();
        if (count($passengers) !== (int)$booking['travelers']) {
            throw new DomainException('The passenger manifest does not match the booking traveler count. Reconcile the manifest before deleting a passenger.');
        }
        if (count($passengers) <= 1 || (int)$booking['travelers'] <= 1) {
            throw new DomainException('A booking must retain at least one passenger. Cancel the booking instead.');
        }

        $removedPassenger = null;
        $remainingPassengers = [];
        foreach ($passengers as $passenger) {
            if ((int)$passenger['passenger_id'] === $passengerId) {
                $removedPassenger = $passenger;
            } else {
                $remainingPassengers[] = $passenger;
            }
        }
        if ($removedPassenger === null) {
            throw new DomainException('Passenger record not found.');
        }

        $pdo->prepare('DELETE FROM booking_passengers WHERE passenger_id = :passenger_id')
            ->execute([':passenger_id' => $passengerId]);

        $setTemporaryNumber = $pdo->prepare("
            UPDATE booking_passengers
            SET passenger_number = :passenger_number
            WHERE passenger_id = :passenger_id
        ");
        foreach ($remainingPassengers as $index => $passenger) {
            $setTemporaryNumber->execute([
                ':passenger_number' => 100 + $index,
                ':passenger_id' => (int)$passenger['passenger_id']
            ]);
        }

        $setFinalNumber = $pdo->prepare("
            UPDATE booking_passengers
            SET passenger_number = :passenger_number, is_lead = :is_lead
            WHERE passenger_id = :passenger_id
        ");
        foreach ($remainingPassengers as $index => $passenger) {
            $setFinalNumber->execute([
                ':passenger_number' => $index + 1,
                ':is_lead' => $index === 0 ? 1 : 0,
                ':passenger_id' => (int)$passenger['passenger_id']
            ]);
        }

        // Preserve the booking's original per-traveler rate rather than repricing at today's base_price
        $oldTravelerCount = (int)$booking['travelers'];
        $newTravelerCount = $oldTravelerCount - 1;
        $unitTotal = (float)$booking['total_price'] / $oldTravelerCount;
        $totalPrice = round($unitTotal * $newTravelerCount, 2);

        $updateBooking = $pdo->prepare("
            UPDATE bookings
            SET travelers = :travelers,
                total_price = :total_price,
                first_name = :first_name,
                last_name = :last_name,
                phone = :phone
            WHERE booking_id = :booking_id
        ");
        $leadPassenger = $remainingPassengers[0];
        $updateBooking->execute([
            ':travelers' => $newTravelerCount,
            ':total_price' => $totalPrice,
            ':first_name' => $leadPassenger['first_name'],
            ':last_name' => $leadPassenger['last_name'],
            ':phone' => $leadPassenger['phone'],
            ':booking_id' => (int)$booking['booking_id']
        ]);
        $pdo->prepare('UPDATE booking_addons SET quantity = :quantity WHERE booking_id = :booking_id')
            ->execute([
                ':quantity' => $newTravelerCount,
                ':booking_id' => (int)$booking['booking_id']
            ]);

        if ($holdsInventory && $booking['booking_reference'] !== null) {
            $releaseSlots = $pdo->prepare("
                UPDATE package_inventory
                SET available_slots = LEAST(total_slots, available_slots + 1)
                WHERE package_code = :package_code
            ");
            $releaseSlots->execute([':package_code' => $booking['package_code']]);
            if ($releaseSlots->rowCount() !== 1) {
                throw new RuntimeException('Could not release the removed passenger slot.');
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