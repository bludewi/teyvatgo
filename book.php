<?php
require_once 'db.php';
requireLogin();

$ADDON_CATALOG = [
    'insurance' => ['label' => 'Travel Insurance', 'price' => 800.00],
    'meals'     => ['label' => 'Lunch & Dinner Package', 'price' => 2000.00],
    'transfer'  => ['label' => 'Premium Transfer Service', 'price' => 1500.00],
];

$packageCode = strtoupper(trim($_REQUEST['package'] ?? ($_SESSION['booking_draft']['package_code'] ?? '')));

if ($packageCode === '') {
    $_SESSION['flash'] = ['type' => 'error', 'text' => 'Please select a tour package first.'];
    header('Location: about.php#trips');
    exit;
}

$pkgStmt = $pdo->prepare("SELECT * FROM packages WHERE package_code = :code LIMIT 1");
$pkgStmt->execute([':code' => $packageCode]);
$package = $pkgStmt->fetch();

if (!$package) {
    $_SESSION['flash'] = ['type' => 'error', 'text' => 'Selected travel package does not exist.'];
    header('Location: about.php#trips');
    exit;
}

// Block selection/booking if package has 0 slots available
if ((int)$package['slots'] <= 0) {
    unset($_SESSION['booking_draft']);
    $_SESSION['flash'] = [
        'type' => 'error',
        'text' => "{$package['nation_name']} ({$package['package_code']}) currently has 0 slots available and cannot be booked."
    ];
    header('Location: about.php#trips');
    exit;
}

if (
    ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['package']) && !isset($_GET['step'])) ||
    (($_SESSION['booking_draft']['package_code'] ?? '') !== $package['package_code'])
) {
    $_SESSION['booking_draft'] = [
        'package_code' => $package['package_code'],
        'step1_done'   => false,
        'step2_done'   => false,
        'step1'        => [
            'travel_date' => '',
            'travelers'   => 1,
            'addons'      => []
        ],
        'step2'        => []
    ];
}

$draft = &$_SESSION['booking_draft'];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedStep = (int)($_POST['step'] ?? 1);

    // STEP 1: TRIP
    if ($submittedStep === 1) {
        $travelDate = trim($_POST['travel_date'] ?? '');
        $travelers  = (int)($_POST['travelers'] ?? 1);
        $rawAddons  = $_POST['addons'] ?? [];

        if ($travelDate === '' || $travelDate < date('Y-m-d')) {
            $errors[] = 'Please select today or a future travel date.';
        }

        if ($travelers < 1 || $travelers > (int)$package['slots']) {
            $errors[] = "Number of travelers must be between 1 and {$package['slots']} available slots.";
        }

        $selectedAddons = [];
        if (is_array($rawAddons)) {
            foreach ($rawAddons as $code) {
                if (isset($ADDON_CATALOG[$code])) {
                    $selectedAddons[] = $code;
                }
            }
        }

        if (empty($errors)) {
            if (($draft['step1']['travelers'] ?? 0) !== $travelers) {
                $draft['step2_done'] = false;
                $draft['step2'] = [];
            }

            $draft['step1'] = [
                'travel_date' => $travelDate,
                'travelers'   => $travelers,
                'addons'      => $selectedAddons
            ];
            $draft['step1_done'] = true;

            header('Location: book.php?package=' . urlencode($package['package_code']) . '&step=2');
            exit;
        }
    }

    // STEP 2: TRAVELERS
    if ($submittedStep === 2) {
        if (empty($draft['step1_done'])) {
            header('Location: book.php?package=' . urlencode($package['package_code']) . '&step=1');
            exit;
        }

        $travelers    = (int)$draft['step1']['travelers'];
        $contactFirst = trim($_POST['contact_first_name'] ?? '');
        $contactLast  = trim($_POST['contact_last_name'] ?? '');
        $contactEmail = trim($_POST['contact_email'] ?? '');
        $contactPhone = trim($_POST['contact_phone'] ?? '');
        $completeAddr = trim($_POST['complete_address'] ?? '');
        $rawPassengers = $_POST['passengers'] ?? [];

        if (
            containsDisallowedMarkup($contactFirst) ||
            containsDisallowedMarkup($contactLast) ||
            containsDisallowedMarkup($contactEmail) ||
            containsDisallowedMarkup($contactPhone) ||
            containsDisallowedMarkup($completeAddr)
        ) {
            $errors[] = 'HTML tags or JavaScript inputs are not allowed.';
        }

        if (!preg_match("/^[A-Za-zÀ-ÿ\s'.-]{2,100}$/", $contactFirst)) {
            $errors[] = 'Please enter a valid primary contact first name.';
        }
        if (!preg_match("/^[A-Za-zÀ-ÿ\s'.-]{2,100}$/", $contactLast)) {
            $errors[] = 'Please enter a valid primary contact last name.';
        }
        if (!filter_var($contactEmail, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid confirmation email address.';
        }
        if (!preg_match("/^09\d{8,9}$/", $contactPhone)) {
            $errors[] = 'Please enter a valid Philippine mobile number (09XXXXXXXXX).';
        }
        if (mb_strlen($completeAddr) < 5) {
            $errors[] = 'Please enter your complete address.';
        }

        $validatedPassengers = [];
        for ($i = 1; $i <= $travelers; $i++) {
            $pFirst = trim($rawPassengers[$i]['first_name'] ?? '');
            $pLast  = trim($rawPassengers[$i]['last_name'] ?? '');
            $pPhone = trim($rawPassengers[$i]['contact_number'] ?? '');

            if (
                containsDisallowedMarkup($pFirst) ||
                containsDisallowedMarkup($pLast) ||
                containsDisallowedMarkup($pPhone)
            ) {
                $errors[] = "Traveler #{$i}: HTML tags or JavaScript inputs are not allowed.";
                continue;
            }

            if (
                !preg_match("/^[A-Za-zÀ-ÿ\s'.-]{2,100}$/", $pFirst) ||
                !preg_match("/^[A-Za-zÀ-ÿ\s'.-]{2,100}$/", $pLast) ||
                !preg_match("/^09\d{8,9}$/", $pPhone)
            ) {
                $errors[] = "Please complete valid details (first name, last name, 09XXXXXXXXX contact) for Traveler #{$i}.";
            } else {
                $validatedPassengers[$i] = [
                    'traveler_number' => $i,
                    'is_lead'         => ($i === 1) ? 1 : 0,
                    'first_name'      => $pFirst,
                    'last_name'       => $pLast,
                    'contact_number'  => $pPhone
                ];
            }
        }

        if (empty($errors)) {
            $draft['step2'] = [
                'contact_first_name' => $contactFirst,
                'contact_last_name'  => $contactLast,
                'contact_email'      => $contactEmail,
                'contact_phone'      => $contactPhone,
                'complete_address'   => $completeAddr,
                'passengers'         => $validatedPassengers
            ];
            $draft['step2_done'] = true;

            header('Location: book.php?package=' . urlencode($package['package_code']) . '&step=3');
            exit;
        }
    }

    // STEP 3: REVIEW & ATOMIC COMMIT
    if ($submittedStep === 3) {
        if (empty($draft['step1_done']) || empty($draft['step2_done'])) {
            header('Location: book.php?package=' . urlencode($package['package_code']) . '&step=1');
            exit;
        }

        if (!isset($_POST['agree_terms'])) {
            $errors[] = 'You must agree to the booking terms before confirming your reservation.';
        }

        if (empty($errors)) {
            $travelers  = (int)$draft['step1']['travelers'];
            $travelDate = $draft['step1']['travel_date'];
            $addonKeys  = $draft['step1']['addons'];
            $step2      = $draft['step2'];

            try {
                $pdo->beginTransaction();

                $lockStmt = $pdo->prepare("
                    SELECT package_code, nation_name, base_price, slots
                    FROM packages
                    WHERE package_code = :code
                    FOR UPDATE
                ");
                $lockStmt->execute([':code' => $package['package_code']]);
                $lockedPkg = $lockStmt->fetch();

                if (!$lockedPkg || (int)$lockedPkg['slots'] < $travelers) {
                    $pdo->rollBack();
                    $errors[] = 'Sorry, available slots changed and there are no longer enough slots for this group size.';
                } else {
                    $baseSubtotal = (float)$lockedPkg['base_price'] * $travelers;
                    $addonTotal   = 0.00;
                    $addonLabels  = [];

                    foreach ($addonKeys as $key) {
                        if (isset($ADDON_CATALOG[$key])) {
                            $addonTotal += $ADDON_CATALOG[$key]['price'] * $travelers;
                            $addonLabels[] = $ADDON_CATALOG[$key]['label'];
                        }
                    }

                    $grandTotal       = $baseSubtotal + $addonTotal;
                    $addonsText       = !empty($addonLabels) ? implode(', ', $addonLabels) : 'None';
                    $datePart         = date('Ymd');
                    $randomPart       = strtoupper(bin2hex(random_bytes(2)));
                    $bookingReference = "BK-{$datePart}-{$randomPart}";
                    $invoiceNumber    = "INV-{$datePart}-{$randomPart}";
                    $paymentDeadline  = date('Y-m-d H:i:s', strtotime('+24 hours'));

                    $insertBooking = $pdo->prepare("
                        INSERT INTO bookings (
                            user_id, booking_reference, invoice_number, package_code,
                            first_name, last_name, email, phone, complete_address,
                            travel_date, travelers, addons, total_price, status, payment_deadline
                        ) VALUES (
                            :user_id, :booking_reference, :invoice_number, :package_code,
                            :first_name, :last_name, :email, :phone, :complete_address,
                            :travel_date, :travelers, :addons, :total_price, 'Pending', :payment_deadline
                        )
                    ");
                    $insertBooking->execute([
                        ':user_id'           => (int)$_SESSION['user_id'],
                        ':booking_reference' => $bookingReference,
                        ':invoice_number'    => $invoiceNumber,
                        ':package_code'      => $lockedPkg['package_code'],
                        ':first_name'        => $step2['contact_first_name'],
                        ':last_name'         => $step2['contact_last_name'],
                        ':email'             => $step2['contact_email'],
                        ':phone'             => $step2['contact_phone'],
                        ':complete_address'  => $step2['complete_address'],
                        ':travel_date'       => $travelDate,
                        ':travelers'         => $travelers,
                        ':addons'            => $addonsText,
                        ':total_price'       => $grandTotal,
                        ':payment_deadline'  => $paymentDeadline
                    ]);

                    $newBookingId = (int)$pdo->lastInsertId();

                    $insertPassenger = $pdo->prepare("
                        INSERT INTO passengers (booking_id, traveler_number, is_lead, first_name, last_name, contact_number)
                        VALUES (:booking_id, :traveler_number, :is_lead, :first_name, :last_name, :contact_number)
                    ");
                    foreach ($step2['passengers'] as $pax) {
                        $insertPassenger->execute([
                            ':booking_id'      => $newBookingId,
                            ':traveler_number' => $pax['traveler_number'],
                            ':is_lead'         => $pax['is_lead'],
                            ':first_name'      => $pax['first_name'],
                            ':last_name'       => $pax['last_name'],
                            ':contact_number'  => $pax['contact_number']
                        ]);
                    }

                    $deductStmt = $pdo->prepare("
                        UPDATE packages
                        SET slots = slots - :travelers
                        WHERE package_code = :code
                    ");
                    $deductStmt->execute([
                        ':travelers' => $travelers,
                        ':code'      => $lockedPkg['package_code']
                    ]);

                    $pdo->commit();

                    unset($_SESSION['booking_draft']);
                    $_SESSION['flash'] = [
                        'type'                => 'success',
                        'reservation_created' => true,
                        'booking_reference'   => $bookingReference,
                        'invoice_number'      => $invoiceNumber,
                        'status'              => 'Pending',
                        'payment_deadline'    => $paymentDeadline,
                        'total_price'         => $grandTotal
                    ];

                    header('Location: about.php');
                    exit;
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errors[] = 'Could not complete reservation. Please try again.';
            }
        }
    }
}

$currentStep = (int)($_POST['step'] ?? ($_GET['step'] ?? 1));
if ($currentStep < 1 || $currentStep > 3) {
    $currentStep = 1;
}
if ($currentStep === 2 && empty($draft['step1_done'])) {
    $currentStep = 1;
}
if ($currentStep === 3 && (empty($draft['step1_done']) || empty($draft['step2_done']))) {
    $currentStep = empty($draft['step1_done']) ? 1 : 2;
}

$selectedDate      = $draft['step1']['travel_date'] ?? '';
$selectedTravelers = (int)($draft['step1']['travelers'] ?? 1);
$selectedAddons    = $draft['step1']['addons'] ?? [];
$basePrice         = (float)$package['base_price'];
$baseSubtotal      = $basePrice * $selectedTravelers;
$addonsSubtotal    = 0.00;
$selectedAddonList = [];

foreach ($selectedAddons as $code) {
    if (isset($ADDON_CATALOG[$code])) {
        $lineCost = $ADDON_CATALOG[$code]['price'] * $selectedTravelers;
        $addonsSubtotal += $lineCost;
        $selectedAddonList[] = [
            'label' => $ADDON_CATALOG[$code]['label'],
            'cost'  => $lineCost
        ];
    }
}
$estimatedTotal = $baseSubtotal + $addonsSubtotal;

$nameParts    = explode(' ', trim($_SESSION['full_name'] ?? ''), 2);
$defaultFirst = $draft['step2']['contact_first_name'] ?? ($nameParts[0] ?? '');
$defaultLast  = $draft['step2']['contact_last_name'] ?? ($nameParts[1] ?? '');
$defaultEmail = $draft['step2']['contact_email'] ?? ($_SESSION['email'] ?? '');
$defaultPhone = $draft['step2']['contact_phone'] ?? ($_SESSION['phone'] ?? '');
$defaultAddr  = $draft['step2']['complete_address'] ?? ($_SESSION['complete_address'] ?? '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Book <?= e($package['nation_name']) ?> | Teyvat Go</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Fredoka:wght@700&family=Inter:wght@500;600;700;800&family=Roboto+Slab:wght@900&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="style.css?v=<?= filemtime('style.css') ?>">
</head>
<body>
  <div class="header-wrapper">
    <header class="navbar">
      <a href="about.php" class="logo">
        <svg class="brand-icon" viewBox="0 0 44 30" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
          <defs>
            <linearGradient id="forward-icon" x1="0" y1="0" x2="0" y2="30" gradientUnits="userSpaceOnUse">
              <stop offset="0%" stop-color="#83aae8" />
              <stop offset="100%" stop-color="#0d3b73" />
            </linearGradient>
          </defs>
          <path d="M2 4.5C2 2.6 4.1 1.5 5.7 2.5L22.5 13C24 13.9 24 16.1 22.5 17L5.7 27.5C4.1 28.5 2 27.4 2 25.5V4.5Z" fill="url(#forward-icon)" />
          <path d="M18 4.5C18 2.6 20.1 1.5 21.7 2.5L38.5 13C40 13.9 40 16.1 38.5 17L21.7 27.5C20.1 28.5 18 27.4 18 25.5V4.5Z" fill="url(#forward-icon)" />
        </svg>
        <span class="brand-text">teyvat<span class="brand-highlight">go</span></span>
      </a>

      <nav class="nav-links">
        <details class="destination-menu">
          <summary>DESTINATIONS</summary>
          <div class="destination-dropdown">
            <a href="mondstadt.php">MONDSTADT</a>
            <a href="liyue.php">LIYUE</a>
            <a href="inazuma.php">INAZUMA</a>
            <a href="sumeru.php">SUMERU</a>
            <a href="fontaine.php">FONTAINE</a>
            <a href="natlan.php">NATLAN</a>
            <a href="snezhnaya.php">SNEZHNAYA</a>
          </div>
        </details>

        <a href="about.php">ABOUT US</a>
        <a href="bookings.php">MY BOOKINGS</a>
        <a href="about.php#contact" class="btn-contact">CONTACT</a>

        <details class="profile-menu">
          <summary aria-label="Profile menu">
            <svg class="profile-avatar-icon" viewBox="0 0 36 36" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
              <circle cx="18" cy="18" r="16" stroke="currentColor" stroke-width="2.6" />
              <circle cx="18" cy="13.5" r="5" fill="currentColor" />
              <path d="M8.5 29.2C10.6 25.4 14.1 23.5 18 23.5C21.9 23.5 25.4 25.4 27.5 29.2C24.9 31.8 21.6 33.4 18 33.4C14.4 33.4 11.1 31.8 8.5 29.2Z" fill="currentColor" />
            </svg>
            <span class="profile-name">
              <?= !empty($_SESSION['user_id']) ? e($_SESSION['full_name'] ?? 'Traveler') : 'Guest' ?>
            </span>
          </summary>

          <div class="profile-dropdown">
            <?php if (!empty($_SESSION['user_id'])): ?>
              <?php if (($_SESSION['role'] ?? '') === 'Director'): ?>
                <a href="director.php">DIRECTOR CONSOLE</a>
              <?php endif; ?>
              <a href="logout.php" class="profile-logout-link">LOGOUT</a>
            <?php else: ?>
              <a href="login.php">LOGIN</a>
              <a href="register.php">SIGN UP</a>
            <?php endif; ?>
          </div>
        </details>
      </nav>
    </header>
  </div>

  <div class="page-scroll">
    <main class="wizard-wrapper">
      <ol class="wizard-stepper" aria-label="Booking progress">
        <li class="stepper-item <?= $currentStep >= 1 ? 'active' : '' ?> <?= $currentStep > 1 ? 'completed' : '' ?>">
          <span class="stepper-circle"><?= $currentStep > 1 ? '&#10003;' : '1' ?></span>
          <span class="stepper-label">Trip</span>
        </li>
        <li class="stepper-line <?= $currentStep >= 2 ? 'active' : '' ?>" aria-hidden="true"></li>
        <li class="stepper-item <?= $currentStep >= 2 ? 'active' : '' ?> <?= $currentStep > 2 ? 'completed' : '' ?>">
          <span class="stepper-circle"><?= $currentStep > 2 ? '&#10003;' : '2' ?></span>
          <span class="stepper-label">Travelers</span>
        </li>
        <li class="stepper-line <?= $currentStep >= 3 ? 'active' : '' ?>" aria-hidden="true"></li>
        <li class="stepper-item <?= $currentStep === 3 ? 'active' : '' ?>">
          <span class="stepper-circle">3</span>
          <span class="stepper-label">Review</span>
        </li>
      </ol>

      <?php if (!empty($errors)): ?>
        <div class="wizard-errors" role="alert">
          <?php foreach ($errors as $err): ?>
            <p><?= e($err) ?></p>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <div class="wizard-grid">
        <!-- Left Package Summary Card -->
        <aside class="wizard-summary-card">
          <div class="wizard-card-img">
            <img src="<?= e($package['image_path']) ?>" alt="<?= e($package['nation_name']) ?>">
          </div>
          <div class="wizard-card-body">
            <h2><?= e($package['package_code'] . ' / ' . strtoupper($package['nation_name'])) ?></h2>
            <p><strong>Duration:</strong> <?= e($package['duration']) ?></p>
            <p><strong>Your Stops:</strong> <?= e($package['stops']) ?></p>
            <p><strong>Available Slots:</strong> <?= (int)$package['slots'] ?> remaining</p>

            <?php if ($currentStep >= 2): ?>
              <hr class="wizard-divider">
              <h3>YOUR TRIP</h3>
              <p><strong>Travel Date</strong><br><?= e(date('F j, Y', strtotime($selectedDate))) ?></p>
              <p><strong>Travelers</strong><br><?= $selectedTravelers ?></p>
              <p><strong>Selected Add-Ons</strong><br>
                <?= !empty($selectedAddonList)
                    ? e(implode(', ', array_column($selectedAddonList, 'label')))
                    : 'None' ?>
              </p>
              <?php if ($currentStep === 2): ?>
                <div class="wizard-sidebar-total">
                  <span>Total</span>
                  <strong><?= number_format($estimatedTotal, 0) ?> PHP</strong>
                </div>
              <?php endif; ?>
            <?php endif; ?>
          </div>
        </aside>

        <!-- Right Active Step Panel -->
        <section class="wizard-main-panel">
          <?php if ($currentStep === 1): ?>
            <form id="wizard-step1-form" action="book.php?package=<?= urlencode($package['package_code']) ?>&step=1" method="POST">
              <input type="hidden" name="step" value="1">
              <input type="hidden" id="wizard-base-price" value="<?= (float)$package['base_price'] ?>">
              <input type="hidden" id="wizard-max-slots" value="<?= (int)$package['slots'] ?>">

              <div class="wizard-row-2col">
                <div class="wizard-field">
                  <label for="wizard-travel-date">Travel Date</label>
                  <input
                    type="date"
                    id="wizard-travel-date"
                    name="travel_date"
                    min="<?= date('Y-m-d') ?>"
                    value="<?= e($selectedDate) ?>"
                    required
                  >
                </div>

                <div class="wizard-field">
                  <label for="wizard-traveler-count">Number of Travelers (Max <?= (int)$package['slots'] ?>)</label>
                  <div class="stepper-counter">
                    <button type="button" id="btn-dec-travelers" aria-label="Decrease travelers">&minus;</button>
                    <input
                      type="number"
                      id="wizard-traveler-count"
                      name="travelers"
                      min="1"
                      max="<?= (int)$package['slots'] ?>"
                      value="<?= $selectedTravelers ?>"
                      required
                    >
                    <button type="button" id="btn-inc-travelers" aria-label="Increase travelers">+</button>
                  </div>
                </div>
              </div>

              <div class="wizard-addons-block">
                <h3>Optional Expedition Add-Ons</h3>
                <div class="wizard-addons-grid">
                  <?php foreach ($ADDON_CATALOG as $key => $addon): ?>
                    <label class="addon-option">
                      <input
                        type="checkbox"
                        class="wizard-addon-checkbox"
                        name="addons[]"
                        value="<?= e($key) ?>"
                        data-label="<?= e($addon['label']) ?>"
                        data-price="<?= (float)$addon['price'] ?>"
                        <?= in_array($key, $selectedAddons, true) ? 'checked' : '' ?>
                      >
                      <span>
                        <strong><?= e($addon['label']) ?></strong>
                        <small>&#8369;<?= number_format($addon['price'], 0) ?> per traveler</small>
                      </span>
                    </label>
                  <?php endforeach; ?>
                </div>
              </div>

              <div class="wizard-breakdown-box">
                <div class="breakdown-row">
                  <span>Travelers</span>
                  <span id="wizard-base-line">x <?= $selectedTravelers ?> = <?= number_format($baseSubtotal, 0) ?></span>
                </div>
                <div id="wizard-addon-lines">
                  <?php foreach ($selectedAddonList as $item): ?>
                    <div class="breakdown-row">
                      <span><?= e($item['label']) ?></span>
                      <span>&#8369;<?= number_format($item['cost'], 0) ?></span>
                    </div>
                  <?php endforeach; ?>
                </div>
                <hr>
                <div class="breakdown-total">
                  <strong>Estimated Total</strong>
                  <strong id="wizard-estimated-total"><?= number_format($estimatedTotal, 0) ?> PHP</strong>
                </div>
              </div>

              <div class="wizard-actions">
                <button type="submit" class="btn-wizard-primary">Next: Travelers &gt;</button>
              </div>
            </form>

          <?php elseif ($currentStep === 2): ?>
            <form id="wizard-step2-form" action="book.php?package=<?= urlencode($package['package_code']) ?>&step=2" method="POST">
              <input type="hidden" name="step" value="2">

              <h2 class="wizard-section-heading">YOUR DETAILS</h2>
              <div class="wizard-row-2col">
                <div class="wizard-field">
                  <label for="contact-first">First Name</label>
                  <input type="text" id="contact-first" name="contact_first_name" value="<?= e($defaultFirst) ?>" required>
                </div>
                <div class="wizard-field">
                  <label for="contact-last">Last Name</label>
                  <input type="text" id="contact-last" name="contact_last_name" value="<?= e($defaultLast) ?>" required>
                </div>
              </div>

              <div class="wizard-row-2col">
                <div class="wizard-field">
                  <label for="contact-email">Email Address</label>
                  <input type="email" id="contact-email" name="contact_email" value="<?= e($defaultEmail) ?>" required>
                </div>
                <div class="wizard-field">
                  <label for="contact-phone">Contact Number</label>
                  <input type="tel" id="contact-phone" name="contact_phone" value="<?= e($defaultPhone) ?>" placeholder="09171234567" required>
                </div>
              </div>

              <div class="wizard-field" style="margin-bottom: 1.5rem;">
                <label for="contact-address">Complete Address</label>
                <input type="text" id="contact-address" name="complete_address" value="<?= e($defaultAddr) ?>" required>
              </div>

              <h3 class="wizard-sub-heading">Travelers</h3>
              <?php
                $savedPax = $draft['step2']['passengers'] ?? [];
                for ($i = 1; $i <= $selectedTravelers; $i++):
                  $paxFirst = $savedPax[$i]['first_name'] ?? ($i === 1 ? $defaultFirst : '');
                  $paxLast  = $savedPax[$i]['last_name'] ?? ($i === 1 ? $defaultLast : '');
                  $paxPhone = $savedPax[$i]['contact_number'] ?? ($i === 1 ? $defaultPhone : '');
              ?>
                <div class="traveler-group-box">
                  <label class="traveler-group-title">
                    Traveler #<?= $i ?><?= $i === 1 ? ' (Lead Traveler)' : '' ?>
                  </label>
                  <div class="wizard-row-3col">
                    <input
                      type="text"
                      name="passengers[<?= $i ?>][first_name]"
                      placeholder="First Name"
                      value="<?= e($paxFirst) ?>"
                      required
                    >
                    <input
                      type="text"
                      name="passengers[<?= $i ?>][last_name]"
                      placeholder="Last Name"
                      value="<?= e($paxLast) ?>"
                      required
                    >
                    <input
                      type="tel"
                      name="passengers[<?= $i ?>][contact_number]"
                      placeholder="Contact Number (09...)"
                      value="<?= e($paxPhone) ?>"
                      required
                    >
                  </div>
                </div>
              <?php endfor; ?>

              <div class="wizard-actions space-between">
                <a href="book.php?package=<?= urlencode($package['package_code']) ?>&step=1" class="btn-wizard-secondary">&lt; Back: Trip</a>
                <button type="submit" class="btn-wizard-primary">Next: Review &gt;</button>
              </div>
            </form>

          <?php elseif ($currentStep === 3): ?>
            <?php $step2 = $draft['step2']; ?>
            <form action="book.php?package=<?= urlencode($package['package_code']) ?>&step=3" method="POST">
              <input type="hidden" name="step" value="3">

              <div class="review-block">
                <p class="review-label">Travel Date</p>
                <p class="review-value"><?= e(date('F j, Y', strtotime($selectedDate))) ?></p>
              </div>

              <div class="review-block">
                <p class="review-label">Lead Traveler</p>
                <p class="review-value">
                  <?= e($step2['passengers'][1]['first_name'] . ' ' . $step2['passengers'][1]['last_name']) ?>
                </p>
              </div>

              <div class="review-block">
                <p class="review-label">Number of Travelers</p>
                <p class="review-value"><?= $selectedTravelers ?></p>
              </div>

              <hr class="wizard-divider">

              <div class="review-block">
                <p class="review-label">Traveler List</p>
                <ul class="review-traveler-list">
                  <?php foreach ($step2['passengers'] as $pax): ?>
                    <li>
                      <?= e($pax['first_name'] . ' ' . $pax['last_name']) ?>
                      <small>(<?= e($pax['contact_number']) ?>)</small>
                    </li>
                  <?php endforeach; ?>
                </ul>
              </div>

              <hr class="wizard-divider">

              <div class="wizard-breakdown-box">
                <p class="review-label" style="margin-bottom: 0.5rem;">Payment Summary</p>
                <div class="breakdown-row">
                  <span>Package Price</span>
                  <span>x <?= $selectedTravelers ?> = <?= number_format($baseSubtotal, 0) ?></span>
                </div>
                <?php foreach ($selectedAddonList as $item): ?>
                  <div class="breakdown-row">
                    <span><?= e($item['label']) ?></span>
                    <span>&#8369;<?= number_format($item['cost'], 0) ?></span>
                  </div>
                <?php endforeach; ?>
                <hr>
                <div class="breakdown-total">
                  <strong>Total</strong>
                  <strong><?= number_format($estimatedTotal, 0) ?> PHP</strong>
                </div>
              </div>

              <label class="wizard-terms-check">
                <input type="checkbox" name="agree_terms" required>
                <span>I agree to the booking terms.</span>
              </label>

              <div class="wizard-actions space-between">
                <a href="book.php?package=<?= urlencode($package['package_code']) ?>&step=2" class="btn-wizard-secondary">&lt; Back: Travelers</a>
                <button type="submit" class="btn-wizard-primary">Confirm Reservation</button>
              </div>
            </form>
          <?php endif; ?>
        </section>
      </div>
    </main>
  </div>

  <script src="script.js?v=<?= filemtime('script.js') ?>"></script>
</body>
</html>