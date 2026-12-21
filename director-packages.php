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
$formError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_token_is_valid($_POST['csrf_token'] ?? null)) {
        $formError = 'Your session expired. Reload the page and try again.';
    } else {
        $action = $_POST['action'] ?? '';
        $packageCode = $_POST['package_code'] ?? '';
        $packageCode = is_string($packageCode) ? strtoupper(trim($packageCode)) : '';
        $nationName = $_POST['nation_name'] ?? '';
        $nationName = is_string($nationName) ? trim($nationName) : '';
        if ($assignedNation !== null) {
            $nationName = $assignedNation;
        }
        $duration = $_POST['duration'] ?? '';
        $duration = is_string($duration) ? trim($duration) : '';
        $priceInput = $_POST['base_price'] ?? '';
        $priceInput = is_string($priceInput) ? trim($priceInput) : '';
        $totalSlots = filter_var($_POST['total_slots'] ?? null, FILTER_VALIDATE_INT);
        $availableSlots = filter_var($_POST['available_slots'] ?? null, FILTER_VALIDATE_INT);
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        if (!in_array($action, ['create', 'update', 'delete'], true)) {
            $formError = 'Invalid package action.';
        } elseif (preg_match('/^[A-Z0-9][A-Z0-9-]{1,19}$/', $packageCode) !== 1) {
            $formError = 'Use a package code containing 2–20 uppercase letters, digits, or hyphens.';
        } elseif ($action !== 'delete' && (
            mb_strlen($nationName) < 2 ||
            mb_strlen($nationName) > 50 ||
            mb_strlen($duration) < 3 ||
            mb_strlen($duration) > 50 ||
            preg_match('/^\d{1,8}(?:\.\d{1,2})?$/', $priceInput) !== 1 ||
            (float)$priceInput <= 0 ||
            $totalSlots === false ||
            $totalSlots < 1 ||
            $totalSlots > 65535 ||
            $availableSlots === false ||
            $availableSlots < 0 ||
            $availableSlots > $totalSlots
        )) {
            $formError = 'Enter valid package details and ensure available slots do not exceed total capacity.';
        } else {
            try {
                if ($assignedNation !== null && in_array($action, ['update', 'delete'], true)) {
                    $ownerCheck = $pdo->prepare('SELECT nation_name FROM packages WHERE package_code = :package_code LIMIT 1');
                    $ownerCheck->execute([':package_code' => $packageCode]);
                    $packageNation = $ownerCheck->fetchColumn();
                    if ($packageNation !== $assignedNation) {
                        throw new DomainException('You can only manage packages assigned to your nation.');
                    }
                }

                if ($action === 'create') {
                    $pdo->beginTransaction();
                    $insertPackage = $pdo->prepare("
                        INSERT INTO packages (package_code, nation_name, duration, base_price, is_active)
                        VALUES (:package_code, :nation_name, :duration, :base_price, :is_active)
                    ");
                    $insertPackage->execute([
                        ':package_code' => $packageCode,
                        ':nation_name' => $nationName,
                        ':duration' => $duration,
                        ':base_price' => $priceInput,
                        ':is_active' => $isActive
                    ]);
                    $insertInventory = $pdo->prepare("
                        INSERT INTO package_inventory (package_code, total_slots, available_slots)
                        VALUES (:package_code, :total_slots, :available_slots)
                    ");
                    $insertInventory->execute([
                        ':package_code' => $packageCode,
                        ':total_slots' => $totalSlots,
                        ':available_slots' => $availableSlots
                    ]);
                    $pdo->commit();
                    $_SESSION['director_flash'] = ['type' => 'success', 'text' => 'Package and shared slot inventory created.'];
                } elseif ($action === 'update') {
                    $pdo->beginTransaction();
                    $inventoryStatement = $pdo->prepare("
                        SELECT total_slots
                        FROM package_inventory
                        WHERE package_code = :package_code
                        FOR UPDATE
                    ");
                    $inventoryStatement->execute([':package_code' => $packageCode]);
                    if ($inventoryStatement->fetchColumn() === false) {
                        throw new DomainException('Package not found.');
                    }

                    $reservedStatement = $pdo->prepare("
                        SELECT COALESCE(SUM(travelers), 0)
                        FROM bookings
                        WHERE package_code = :package_code
                          AND booking_reference IS NOT NULL
                          AND booking_status IN ('Pending', 'Confirmed')
                    ");
                    $reservedStatement->execute([':package_code' => $packageCode]);
                    $reservedSlots = (int)$reservedStatement->fetchColumn();
                    if ($totalSlots < $reservedSlots || $availableSlots > $totalSlots - $reservedSlots) {
                        throw new DomainException('Capacity and available slots cannot be lower than the travelers already reserved.');
                    }

                    $updatePackage = $pdo->prepare("
                        UPDATE packages
                        SET nation_name = :nation_name,
                            duration = :duration,
                            base_price = :base_price,
                            is_active = :is_active
                        WHERE package_code = :package_code
                    ");
                    $updatePackage->execute([
                        ':nation_name' => $nationName,
                        ':duration' => $duration,
                        ':base_price' => $priceInput,
                        ':is_active' => $isActive,
                        ':package_code' => $packageCode
                    ]);
                    $updateInventory = $pdo->prepare("
                        UPDATE package_inventory
                        SET total_slots = :total_slots, available_slots = :available_slots
                        WHERE package_code = :package_code
                    ");
                    $updateInventory->execute([
                        ':total_slots' => $totalSlots,
                        ':available_slots' => $availableSlots,
                        ':package_code' => $packageCode
                    ]);
                    $pdo->commit();
                    $_SESSION['director_flash'] = ['type' => 'success', 'text' => 'Package and slot inventory updated.'];
                } else {
                    $pdo->beginTransaction();
                    $bookingCount = $pdo->prepare('SELECT COUNT(*) FROM bookings WHERE package_code = :package_code');
                    $bookingCount->execute([':package_code' => $packageCode]);
                    if ((int)$bookingCount->fetchColumn() > 0) {
                        throw new DomainException('Packages with booking history cannot be deleted. Deactivate the package instead.');
                    }

                    foreach (['package_availability', 'package_departures'] as $relatedTable) {
                        $tableCheck = $pdo->prepare("
                            SELECT COUNT(*)
                            FROM information_schema.tables
                            WHERE table_schema = DATABASE() AND table_name = :table_name
                        ");
                        $tableCheck->execute([':table_name' => $relatedTable]);
                        if ((int)$tableCheck->fetchColumn() > 0) {
                            $deleteRelated = $pdo->prepare('DELETE FROM `' . $relatedTable . '` WHERE package_code = :package_code');
                            $deleteRelated->execute([':package_code' => $packageCode]);
                        }
                    }

                    $pdo->prepare('DELETE FROM package_inventory WHERE package_code = :package_code')
                        ->execute([':package_code' => $packageCode]);
                    $deletePackage = $pdo->prepare('DELETE FROM packages WHERE package_code = :package_code');
                    $deletePackage->execute([':package_code' => $packageCode]);
                    if ($deletePackage->rowCount() !== 1) {
                        throw new DomainException('Package not found.');
                    }
                    $pdo->commit();
                    $_SESSION['director_flash'] = ['type' => 'success', 'text' => 'Package and its unused slot records were deleted.'];
                }
            } catch (DomainException $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $formError = $exception->getMessage();
            } catch (PDOException $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($exception->getCode() === '23000') {
                    $formError = 'That package code already exists or is still referenced by related records.';
                } else {
                    throw $exception;
                }
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $exception;
            }
        }
    }

    if ($formError !== '') {
        $flash = ['type' => 'error', 'text' => $formError];
    } else {
        header('Location: director-packages.php');
        exit;
    }
}

if ($assignedNation !== null) {
    $packagesStmt = $pdo->prepare("
        SELECT p.package_code, p.nation_name, p.duration, p.base_price, p.is_active,
               i.total_slots, i.available_slots,
               (SELECT COUNT(*) FROM bookings b WHERE b.package_code = p.package_code) AS booking_count
        FROM packages p
        JOIN package_inventory i ON i.package_code = p.package_code
        WHERE p.nation_name = :nation
        ORDER BY p.nation_name, p.package_code
    ");
    $packagesStmt->execute([':nation' => $assignedNation]);
    $packages = $packagesStmt->fetchAll();
} else {
    $packages = $pdo->query("
        SELECT p.package_code, p.nation_name, p.duration, p.base_price, p.is_active,
               i.total_slots, i.available_slots,
               (SELECT COUNT(*) FROM bookings b WHERE b.package_code = p.package_code) AS booking_count
        FROM packages p
        JOIN package_inventory i ON i.package_code = p.package_code
        ORDER BY p.nation_name, p.package_code
    ")->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Packages &amp; Slots | Teyvat Go <?= $assignedNation !== null ? htmlspecialchars($assignedNation, ENT_QUOTES, 'UTF-8') : 'Director' ?></title>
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
        <h1>Tour Packages &amp; Slot Inventory</h1>
        <p><?= $assignedNation !== null ? 'Create, update, and manage packages for ' . htmlspecialchars($assignedNation, ENT_QUOTES, 'UTF-8') . '.' : 'Create, update, and remove packages and shared capacity.' ?></p>
      </div>
      <a class="director-button director-button-secondary" href="director-dashboard.php">Back to Dashboard</a>
    </header>

    <?php if ($flash): ?>
      <div class="director-alert <?= ($flash['type'] ?? '') === 'error' ? 'director-alert-error' : '' ?>" role="status">
        <?= htmlspecialchars((string)($flash['text'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
      </div>
    <?php endif; ?>

    <section class="director-card" aria-labelledby="create-package-title">
      <h2 id="create-package-title">Create Package</h2>
      <form class="director-form-grid" method="post">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="action" value="create">
        <div class="director-field"><label for="new-code">Package Code</label><input id="new-code" name="package_code" maxlength="20" pattern="[A-Z0-9-]{2,20}" required></div>
        <div class="director-field">
          <label for="new-nation">Nation</label>
          <input id="new-nation" name="nation_name" maxlength="50" value="<?= $assignedNation !== null ? htmlspecialchars($assignedNation, ENT_QUOTES, 'UTF-8') : '' ?>" <?= $assignedNation !== null ? 'readonly' : '' ?> required>
        </div>
        <div class="director-field"><label for="new-duration">Duration</label><input id="new-duration" name="duration" maxlength="50" required></div>
        <div class="director-field"><label for="new-price">Base Price (PHP)</label><input id="new-price" name="base_price" type="number" min="0.01" step="0.01" required></div>
        <div class="director-field"><label for="new-total-slots">Total Slots</label><input id="new-total-slots" name="total_slots" type="number" min="1" max="65535" required></div>
        <div class="director-field"><label for="new-available-slots">Available Slots</label><input id="new-available-slots" name="available_slots" type="number" min="0" max="65535" required></div>
        <div class="director-field">
          <label class="director-checkbox-label">
            <input type="checkbox" name="is_active" value="1" checked>
            <span>Active package</span>
          </label>
        </div>
        <button class="director-button" type="submit">Create Package</button>
      </form>
    </section>

    <section class="director-card" aria-labelledby="package-inventory-title">
      <h2 id="package-inventory-title">Package Inventory</h2>
      <div class="director-table-wrap">
        <table class="director-table">
          <thead>
            <tr>
              <th>Code</th>
              <th>Nation</th>
              <th>Duration</th>
              <th>Price</th>
              <th>Capacity</th>
              <th>Available</th>
              <th>Active</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($packages as $package): ?>
              <?php
                $code = htmlspecialchars($package['package_code'], ENT_QUOTES, 'UTF-8');
                $formId = 'update-' . preg_replace('/[^A-Za-z0-9_-]/', '-', $package['package_code']);
              ?>
              <tr>
                <td>
                  <strong><?= $code ?></strong>
                  <div style="font-size: 0.74rem; color: #64748b; margin-top: 0.2rem;"><?= (int)$package['booking_count'] ?> booking records</div>
                </td>
                <td>
                  <input form="<?= $formId ?>" name="nation_name" maxlength="50" value="<?= htmlspecialchars($package['nation_name'], ENT_QUOTES, 'UTF-8') ?>" <?= $assignedNation !== null ? 'readonly' : '' ?> required>
                </td>
                <td>
                  <input form="<?= $formId ?>" name="duration" maxlength="50" value="<?= htmlspecialchars($package['duration'], ENT_QUOTES, 'UTF-8') ?>" required>
                </td>
                <td>
                  <input form="<?= $formId ?>" name="base_price" type="number" min="0.01" step="0.01" value="<?= htmlspecialchars((string)$package['base_price'], ENT_QUOTES, 'UTF-8') ?>" required>
                </td>
                <td>
                  <input form="<?= $formId ?>" name="total_slots" type="number" min="1" max="65535" value="<?= (int)$package['total_slots'] ?>" required>
                </td>
                <td>
                  <input form="<?= $formId ?>" name="available_slots" type="number" min="0" max="65535" value="<?= (int)$package['available_slots'] ?>" required>
                </td>
                <td>
                  <label class="director-checkbox-label" style="min-height: unset;">
                    <input form="<?= $formId ?>" type="checkbox" name="is_active" value="1" <?= (int)$package['is_active'] === 1 ? 'checked' : '' ?>>
                    <span>Active</span>
                  </label>
                </td>
                <td>
                  <form id="<?= $formId ?>" method="post" style="display: none;">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="package_code" value="<?= $code ?>">
                  </form>
                  <div class="director-actions">
                    <button form="<?= $formId ?>" class="director-button" type="submit">Save</button>
                    <form method="post" onsubmit="return confirm('Delete this package and its slot records?')">
                      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="package_code" value="<?= $code ?>">
                      <button class="director-button director-button-danger" type="submit">Delete</button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
            <?php if ($packages === []): ?>
              <tr><td class="director-empty" colspan="8">No packages are configured.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
      <p class="director-pagination-note">A package with booking history cannot be deleted; deactivate it to remove it from active inventory.</p>
    </section>
  </main>
</body>
</html>