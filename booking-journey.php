<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/booking-inventory.php';
release_expired_pending_bookings($pdo);

$packages = [
    'MOND-01' => [
        'nation' => 'Mondstadt',
        'duration' => '3 days / 2 nights',
        'price' => 12500,
        'image' => 'images/mondstadt-hero.webp',
        'stops' => 'Cider Lake, Windrise, Cathedral of Mondstadt'
    ],
    'LIYUE-02' => [
        'nation' => 'Liyue',
        'duration' => '4 days / 3 nights',
        'price' => 15000,
        'image' => 'images/liyue-hero.jpg',
        'stops' => 'Liyue Harbor, Mt. Aocang, Wangshu Inn'
    ],
    'INAZ-03' => [
        'nation' => 'Inazuma',
        'duration' => '4 days / 3 nights',
        'price' => 18000,
        'image' => 'images/hero-inazuma.webp',
        'stops' => 'Nakurami Grand Shrine, Ritou Trading Port, Tenshukaku'
    ],
    'SUME-04' => [
        'nation' => 'Sumeru',
        'duration' => '3 days / 3 nights',
        'price' => 14000,
        'image' => 'images/hero-sumeru.webp',
        'stops' => 'Sumeru City Academy, Gandharva Village, Caravan Ribat'
    ],
    'FONT-05' => [
        'nation' => 'Fontaine',
        'duration' => '5 days / 4 nights',
        'price' => 20000,
        'image' => 'images/hero-fontaine.webp',
        'stops' => 'Court of Fontaine, Opera Epiclese, Lucine Fountain'
    ],
    'NATL-06' => [
        'nation' => 'Natlan',
        'duration' => '4 days / 3 nights',
        'price' => 16500,
        'image' => 'images/hero-natlan.webp',
        'stops' => 'Tepecac Stadium, Children of the Echoes Canyon, People of the Springs'
    ],
    'SNEZ-07' => [
        'nation' => 'Snezhnaya',
        'duration' => '5 days / 4 nights',
        'price' => 22000,
        'image' => 'images/hero-snezhnaya.png',
        'stops' => 'Zapolyarny Palace Outskirts, Frost-bound Valleys, Glacial Outposts'
    ]
];

$packageCode = $_GET['package'] ?? 'MOND-01';
if (!is_string($packageCode) || !isset($packages[$packageCode])) {
    http_response_code(404);
    exit('Package not found.');
}

$step = $_GET['step'] ?? 'trip';
if (!in_array($step, ['trip', 'travelers', 'review'], true)) {
    $step = 'trip';
}

$package = $packages[$packageCode];
$packagePriceStatement = $pdo->prepare('SELECT base_price FROM packages WHERE package_code = :package_code');
$packagePriceStatement->execute([':package_code' => $packageCode]);
$databasePrice = $packagePriceStatement->fetchColumn();
if ($databasePrice === false) {
    http_response_code(404);
    exit('Package not found.');
}
$package['price'] = (float)$databasePrice;

$availability = get_package_availability($pdo);
if (!array_key_exists($packageCode, $availability)) {
    http_response_code(503);
    exit('Package availability is unavailable. Please try again later.');
}
$availableSlots = $availability[$packageCode];
$price = number_format($package['price']);
$tripUrl = 'booking-journey.php?package=' . rawurlencode($packageCode);
$addonOptions = [];
$addonStatement = $pdo->query("
    SELECT addon_code, addon_name, price_per_traveler
    FROM addons
    ORDER BY display_order, addon_code
");
foreach ($addonStatement->fetchAll() as $addon) {
    $addonOptions[$addon['addon_code']] = [
        'label' => $addon['addon_name'],
        'price' => (float)$addon['price_per_traveler']
    ];
}

$drafts = $_SESSION['booking_drafts'] ?? [];
$draft = isset($drafts[$packageCode]) && is_array($drafts[$packageCode])
    ? $drafts[$packageCode]
    : [];
$travelDate = is_string($draft['travel_date'] ?? null) ? $draft['travel_date'] : '';
$storedTravelers = filter_var($draft['travelers'] ?? 1, FILTER_VALIDATE_INT);
$travelers = $storedTravelers !== false && $storedTravelers >= 1
    ? min($storedTravelers, max(1, $availableSlots))
    : 1;
$selectedAddOns = array_values(array_intersect(
    is_array($draft['add_ons'] ?? null) ? $draft['add_ons'] : [],
    array_keys($addonOptions)
));
$formError = '';
$contactDraft = is_array($draft['contact'] ?? null) ? $draft['contact'] : [];
$contactEmail = is_string($contactDraft['email'] ?? null) ? $contactDraft['email'] : '';
$contactAddress = is_string($contactDraft['address'] ?? null) ? $contactDraft['address'] : '';
$storedPassengers = is_array($draft['passengers'] ?? null) ? $draft['passengers'] : [];
$passengerRecords = [];

for ($travelerNumber = 1; $travelerNumber <= $travelers; $travelerNumber++) {
    $passenger = $storedPassengers[$travelerNumber] ?? [];
    $passenger = is_array($passenger) ? $passenger : [];
    $passengerRecords[$travelerNumber] = [
        'first_name' => is_string($passenger['first_name'] ?? null) ? $passenger['first_name'] : '',
        'last_name' => is_string($passenger['last_name'] ?? null) ? $passenger['last_name'] : '',
        'phone' => is_string($passenger['phone'] ?? null) ? $passenger['phone'] : ''
    ];
}

if ($availableSlots > 0 && $storedTravelers !== false && $storedTravelers > $availableSlots) {
    $formError = 'Package availability changed. The traveler count has been adjusted to the remaining slots.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $step === 'trip') {
    if ($availableSlots === 0) {
        $formError = 'This package is fully booked. Please choose another package.';
    } elseif (!csrf_token_is_valid($_POST['csrf_token'] ?? null)) {
        $formError = 'Your session expired. Please reload this page and try again.';
    } else {
        $submittedDate = $_POST['travel_date'] ?? '';
        $submittedTravelersInput = $_POST['travelers'] ?? null;
        $submittedTravelers = is_string($submittedTravelersInput) || is_int($submittedTravelersInput)
            ? filter_var($submittedTravelersInput, FILTER_VALIDATE_INT)
            : false;
        $submittedAddOns = $_POST['add_ons'] ?? [];
        $hasErrors = false;

        if (is_string($submittedDate)) {
            $travelDate = trim($submittedDate);
        } else {
            $travelDate = '';
        }

        $date = DateTime::createFromFormat('!Y-m-d', $travelDate);
        if (!$date || $date->format('Y-m-d') !== $travelDate || $travelDate < date('Y-m-d')) {
            $formError = 'Choose a valid travel date today or later.';
            $hasErrors = true;
        }

        if ($submittedTravelers === false || $submittedTravelers < 1 || $submittedTravelers > $availableSlots) {
            $formError = 'Choose between 1 and ' . $availableSlots . ' travelers; only ' . $availableSlots . ' package slots are available.';
            $hasErrors = true;
        } else {
            $travelers = $submittedTravelers;
        }

        if (!is_array($submittedAddOns)) {
            $formError = 'One or more selected add-ons are invalid.';
            $hasErrors = true;
            $selectedAddOns = [];
        } else {
            $selectedAddOns = [];
            foreach ($submittedAddOns as $addon) {
                if (!is_string($addon) || !isset($addonOptions[$addon])) {
                    $formError = 'One or more selected add-ons are invalid.';
                    $hasErrors = true;
                    continue;
                }

                $selectedAddOns[] = $addon;
            }
            $selectedAddOns = array_values(array_unique($selectedAddOns));
        }

        if (!$hasErrors) {
            $_SESSION['booking_drafts'][$packageCode] = [
                'travel_date' => $travelDate,
                'travelers' => $travelers,
                'add_ons' => $selectedAddOns
            ];
            header('Location: ' . $tripUrl . '&step=travelers');
            exit;
        }
    }
}

if ($step !== 'trip' && $travelDate === '') {
    header('Location: ' . $tripUrl . '&step=trip');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $step === 'travelers') {
    if (!csrf_token_is_valid($_POST['csrf_token'] ?? null)) {
        $formError = 'Your session expired. Please reload this page and try again.';
    } else {
        $errors = [];
        $submittedEmail = $_POST['contact_email'] ?? '';
        $submittedAddress = $_POST['contact_address'] ?? '';
        $contactEmail = is_string($submittedEmail) ? trim($submittedEmail) : '';
        $contactAddress = is_string($submittedAddress) ? trim($submittedAddress) : '';

        if (!filter_var($contactEmail, FILTER_VALIDATE_EMAIL) || strlen($contactEmail) > 150) {
            $errors[] = 'Enter a valid contact email address.';
        }
        if ($contactAddress === '' || mb_strlen($contactAddress) > 255) {
            $errors[] = 'Enter a complete address of no more than 255 characters.';
        }

        $submittedPassengers = $_POST['passengers'] ?? null;
        if (!is_array($submittedPassengers)) {
            $errors[] = 'Enter the required details for every traveler.';
        } else {
            if (count($submittedPassengers) !== $travelers) {
                $errors[] = 'Traveler details must match the selected traveler count.';
            }
            $passengerRecords = [];
            for ($travelerNumber = 1; $travelerNumber <= $travelers; $travelerNumber++) {
                $submittedPassenger = $submittedPassengers[$travelerNumber] ?? [];
                $submittedPassenger = is_array($submittedPassenger) ? $submittedPassenger : [];
                $firstName = $submittedPassenger['first_name'] ?? '';
                $lastName = $submittedPassenger['last_name'] ?? '';
                $phone = $submittedPassenger['phone'] ?? '';
                $firstName = is_string($firstName) ? trim($firstName) : '';
                $lastName = is_string($lastName) ? trim($lastName) : '';
                $phone = is_string($phone) ? trim($phone) : '';

                $passengerRecords[$travelerNumber] = [
                    'first_name' => $firstName,
                    'last_name' => $lastName,
                    'phone' => $phone
                ];

                $validFirstName = preg_match("/^[A-Za-zÀ-ÿ\\s'-]{2,100}$/", $firstName) === 1;
                $validLastName = preg_match("/^[A-Za-zÀ-ÿ\\s'-]{2,100}$/", $lastName) === 1;
                $validPhone = preg_match('/^09\\d{8,9}$/', $phone) === 1;
                if (!$validFirstName || !$validLastName || !$validPhone) {
                    $errors[] = 'Complete valid names and a Philippine mobile number for Traveler #' . $travelerNumber . '.';
                }
            }
        }

        if ($errors === []) {
            $_SESSION['booking_drafts'][$packageCode]['contact'] = [
                'email' => $contactEmail,
                'address' => $contactAddress
            ];
            $_SESSION['booking_drafts'][$packageCode]['passengers'] = $passengerRecords;
            header('Location: ' . $tripUrl . '&step=review');
            exit;
        }

        $formError = implode(' ', $errors);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $step === 'review') {
    require_customer($tripUrl . '&step=review');

    if (!csrf_token_is_valid($_POST['csrf_token'] ?? null)) {
        $formError = 'Your session expired. Please reload this page and try again.';
    } elseif (($_POST['agree_terms'] ?? null) !== '1') {
        $formError = 'Please agree to the booking terms before confirming your reservation.';
    } else {
        $travelDateObject = DateTime::createFromFormat('!Y-m-d', $travelDate);
        $validTravelDate = $travelDateObject
            && $travelDateObject->format('Y-m-d') === $travelDate
            && $travelDate >= date('Y-m-d');
        $validContact = filter_var($contactEmail, FILTER_VALIDATE_EMAIL)
            && strlen($contactEmail) <= 150
            && $contactAddress !== ''
            && mb_strlen($contactAddress) <= 255;
        $validPassengers = count($passengerRecords) === $travelers;

        foreach ($passengerRecords as $passenger) {
            if (
                preg_match("/^[A-Za-zÀ-ÿ\\s'-]{2,100}$/", $passenger['first_name']) !== 1 ||
                preg_match("/^[A-Za-zÀ-ÿ\\s'-]{2,100}$/", $passenger['last_name']) !== 1 ||
                preg_match('/^09\\d{8,9}$/', $passenger['phone']) !== 1
            ) {
                $validPassengers = false;
                break;
            }
        }

        if (!$validTravelDate || !$validContact || !$validPassengers) {
            $formError = 'Some booking details are missing or invalid. Please review the traveler information.';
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
                $lockedAvailableSlots = $inventoryStatement->fetchColumn();

                if ($lockedAvailableSlots === false) {
                    throw new RuntimeException('Package inventory is unavailable for this reservation.');
                }

                $lockedAvailableSlots = (int)$lockedAvailableSlots;
                if ($travelers > $lockedAvailableSlots) {
                    $pdo->rollBack();
                    $availableSlots = $lockedAvailableSlots;
                    $formError = 'Only ' . $availableSlots . ' package slots remain. Return to Trip and update your traveler count.';
                } else {
                    $leadTraveler = $passengerRecords[1];
                    $bookingReference = 'TGV-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(5)));
                    $invoiceReference = 'INV-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(5)));

                    $bookingStatement = $pdo->prepare("
                        INSERT INTO bookings (
                            booking_reference, invoice_reference, booking_status, payment_status, payment_deadline,
                            customer_id, package_code, first_name, last_name, email, phone,
                            address, travel_date, travelers, total_price
                        ) VALUES (
                            :booking_reference, :invoice_reference, 'Pending', 'Pending', DATE_ADD(NOW(), INTERVAL 24 HOUR),
                            :customer_id, :package_code, :first_name, :last_name, :email, :phone,
                            :address, :travel_date, :travelers, :total_price
                        )
                    ");

                    $addonUnitTotal = 0;
                    foreach ($selectedAddOns as $addon) {
                        $addonUnitTotal += $addonOptions[$addon]['price'];
                    }
                    $totalPrice = ($package['price'] + $addonUnitTotal) * $travelers;

                    $bookingStatement->execute([
                        ':booking_reference' => $bookingReference,
                        ':invoice_reference' => $invoiceReference,
                        ':customer_id' => (int)$_SESSION['user_id'],
                        ':package_code' => $packageCode,
                        ':first_name' => $leadTraveler['first_name'],
                        ':last_name' => $leadTraveler['last_name'],
                        ':email' => $contactEmail,
                        ':phone' => $leadTraveler['phone'],
                        ':address' => $contactAddress,
                        ':travel_date' => $travelDate,
                        ':travelers' => $travelers,
                        ':total_price' => $totalPrice
                    ]);
                    $bookingId = (int)$pdo->lastInsertId();

                    $passengerStatement = $pdo->prepare("
                        INSERT INTO booking_passengers (
                            booking_id, passenger_number, first_name, last_name, phone, is_lead
                        ) VALUES (
                            :booking_id, :passenger_number, :first_name, :last_name, :phone, :is_lead
                        )
                    ");
                    foreach ($passengerRecords as $travelerNumber => $passenger) {
                        $passengerStatement->execute([
                            ':booking_id' => $bookingId,
                            ':passenger_number' => (int)$travelerNumber,
                            ':first_name' => $passenger['first_name'],
                            ':last_name' => $passenger['last_name'],
                            ':phone' => $passenger['phone'],
                            ':is_lead' => $travelerNumber === 1 ? 1 : 0
                        ]);
                    }

                    $addonStatement = $pdo->prepare("
                        INSERT INTO booking_addons (
                            booking_id, addon_code, quantity, unit_price
                        ) VALUES (
                            :booking_id, :addon_code, :quantity, :unit_price
                        )
                    ");
                    foreach ($selectedAddOns as $addon) {
                        $unitPrice = $addonOptions[$addon]['price'];
                        $addonStatement->execute([
                            ':booking_id' => $bookingId,
                            ':addon_code' => $addon,
                            ':quantity' => $travelers,
                            ':unit_price' => $unitPrice
                        ]);
                    }

                    $reserveSlots = $pdo->prepare("
                        UPDATE package_inventory
                        SET available_slots = available_slots - :travelers
                        WHERE package_code = :package_code
                          AND available_slots >= :minimum_available
                    ");
                    $reserveSlots->execute([
                        ':travelers' => $travelers,
                        ':package_code' => $packageCode,
                        ':minimum_available' => $travelers
                    ]);
                    if ($reserveSlots->rowCount() !== 1) {
                        throw new RuntimeException('Could not reserve package inventory for this booking.');
                    }

                    $pdo->commit();
                    unset($_SESSION['booking_drafts'][$packageCode]);
                    header('Location: booking-confirmation.php?reference=' . rawurlencode($bookingReference));
                    exit;
                }
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                throw $exception;
            }
        }
    }
}

if ($step === 'review') {
    $savedContact = is_array($draft['contact'] ?? null) ? $draft['contact'] : [];
    $savedPassengers = is_array($draft['passengers'] ?? null) ? $draft['passengers'] : [];
    $hasEveryPassenger = count($savedPassengers) === $travelers;
    for ($travelerNumber = 1; $travelerNumber <= $travelers; $travelerNumber++) {
        if (!isset($savedPassengers[$travelerNumber]) || !is_array($savedPassengers[$travelerNumber])) {
            $hasEveryPassenger = false;
            break;
        }
    }

    if (
        !$hasEveryPassenger ||
        empty($savedContact['email']) ||
        empty($savedContact['address'])
    ) {
        header('Location: ' . $tripUrl . '&step=travelers');
        exit;
    }
}

$addonUnitTotal = 0;
foreach ($selectedAddOns as $addon) {
    $addonUnitTotal += $addonOptions[$addon]['price'];
}
$packageTotal = $package['price'] * $travelers;
$addonTotal = $addonUnitTotal * $travelers;
$estimatedTotal = $packageTotal + $addonTotal;
$travelDateDisplay = $travelDate !== ''
    ? date('F j, Y', strtotime($travelDate))
    : 'Not selected';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Book <?= htmlspecialchars($package['nation'], ENT_QUOTES, 'UTF-8') ?> | Teyvat Go</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Roboto+Slab:wght@900&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="style.css">
  <style>
    .booking-journey {
      min-height: calc(100vh - 4.5rem);
      padding: 2rem clamp(1.25rem, 4vw, 3.5rem) 4rem;
      color: #111;
      font-family: 'Inter', system-ui, sans-serif;
    }

    .booking-journey * {
      font-family: inherit;
    }

    .booking-steps {
      display: flex;
      align-items: center;
      justify-content: center;
      max-width: 62rem;
      margin: 0 auto 3.25rem;
    }

    .booking-step {
      display: flex;
      align-items: center;
      gap: 0.7rem;
      flex: 0 0 auto;
      color: #111;
      font-size: 1.15rem;
      font-weight: 700;
      white-space: nowrap;
    }

    .booking-step-number {
      display: grid;
      width: 2.4rem;
      height: 2.4rem;
      place-items: center;
      border-radius: 50%;
      background: #d7d7d7;
      color: #fff;
    }

    .booking-step-number img {
      width: 1.25rem;
      height: 1.25rem;
      filter: brightness(0) invert(1);
    }

    .booking-step.is-current .booking-step-number,
    .booking-step.is-complete .booking-step-number {
      background: #6791d4;
    }

    .booking-step-line {
      height: 1px;
      flex: 1 1 auto;
      min-width: 2rem;
      margin: 0 0.7rem;
      background: #444;
    }

    .booking-layout {
      display: grid;
      grid-template-columns: minmax(18rem, 34rem) minmax(0, 1fr);
      gap: clamp(2rem, 3.5vw, 3.5rem);
      max-width: 92rem;
      margin: 0 auto;
    }

    .booking-package-card {
      align-self: start;
      overflow: hidden;
      padding: 1.2rem;
      border: 1px solid #aaa;
      border-radius: 1.75rem;
      background: #fff;
    }

    .booking-package-card img {
      display: block;
      width: 100%;
      aspect-ratio: 1.55;
      border-radius: 1.5rem;
      object-fit: cover;
    }

    .booking-package-card h1 {
      margin: 1rem 0 0.8rem;
      color: #111;
      font-size: clamp(1.35rem, 2vw, 1.9rem);
      font-weight: 800;
      letter-spacing: 0.01em;
    }

    .booking-package-card p {
      margin-top: 0.45rem;
      color: #222;
      font-size: 1rem;
      line-height: 1.45;
    }

    .booking-trip-summary {
      margin-top: 1.5rem;
    }

    .booking-trip-summary h2,
    .booking-form-panel h2 {
      margin: 0 0 1.3rem;
      color: #111;
      font-size: 1.15rem;
      font-weight: 700;
      letter-spacing: 0;
    }

    .booking-fields {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 1.5rem 2rem;
    }

    .booking-field label {
      display: block;
      margin-bottom: 0.5rem;
      color: #053264;
      font-size: 0.95rem;
      font-weight: 600;
    }

    .booking-field input {
      width: 100%;
      min-height: 2.75rem;
      padding: 0.55rem 0.75rem;
      border: 1px solid #555;
      border-radius: 0;
      background: #fff;
      color: #111;
      font-size: 1rem;
    }

    .booking-field-wide {
      grid-column: 1 / -1;
    }

    .booking-traveler-control {
      display: inline-flex;
      min-height: 2.75rem;
      border: 1px solid #555;
      align-items: center;
    }

    .booking-traveler-control button,
    .booking-traveler-control input {
      display: grid;
      width: 2.6rem;
      height: 2.65rem;
      place-items: center;
      border: 0;
      background: #fff;
      color: #111;
      font: inherit;
      font-size: 1.15rem;
    }

    .booking-traveler-control input {
      width: 2.25rem;
      min-height: 0;
      padding: 0;
      appearance: textfield;
      text-align: center;
    }

    .booking-traveler-control input::-webkit-inner-spin-button,
    .booking-traveler-control input::-webkit-outer-spin-button {
      margin: 0;
      appearance: none;
    }

    .booking-availability-note {
      margin-top: 0.45rem;
      color: #555;
      font-size: 0.85rem;
    }

    .booking-availability-note.is-full {
      color: #8a1111;
      font-weight: 600;
    }

    .booking-addon-heading {
      margin: 2rem 0 1rem;
      color: #053264;
      font-size: 1.15rem;
      font-weight: 700;
    }

    .booking-addons {
      display: grid;
      grid-template-columns: repeat(3, minmax(0, 1fr));
      gap: 1rem;
    }

    .booking-addon {
      display: flex;
      align-items: flex-start;
      gap: 0.65rem;
      color: #111;
      font-size: 0.95rem;
      line-height: 1.4;
    }

    .booking-addon input {
      width: 1.2rem;
      height: 1.2rem;
      margin-top: 0.12rem;
      accent-color: #053264;
      flex: 0 0 auto;
    }

    .booking-addon small {
      display: block;
      color: #888;
      font-size: 0.85rem;
    }

    .booking-price-summary {
      margin-top: 2.25rem;
      color: #222;
      font-size: 0.9rem;
    }

    .booking-price-line,
    .booking-price-total {
      display: flex;
      align-items: baseline;
      justify-content: space-between;
      gap: 1rem;
      padding: 0.35rem 0;
    }

    .booking-price-total {
      margin-top: 0.35rem;
      border-top: 1px solid #777;
      color: #111;
      font-size: 1.1rem;
      font-weight: 700;
    }

    .booking-page-actions {
      display: flex;
      justify-content: flex-end;
      gap: 1rem;
      margin-top: 3rem;
    }

    .booking-page-button {
      display: inline-flex;
      min-height: 3rem;
      align-items: center;
      justify-content: center;
      padding: 0.7rem 1.5rem;
      border: 0;
      border-radius: 999px;
      background: #053264;
      color: #fff;
      font-size: 0.9rem;
      font-weight: 600;
      text-decoration: none;
    }

    .booking-page-button:hover {
      background: #084487;
    }

    .booking-page-button-secondary {
      border: 1px solid #053264;
      background: #fff;
      color: #053264;
    }

    .booking-traveler-list {
      margin-top: 3rem;
    }

    .booking-passenger-card {
      padding: 1.1rem 0;
      border-bottom: 1px solid #ccc;
    }

    .booking-passenger-card h3 {
      margin: 0 0 1rem;
      color: #053264;
      font-size: 1rem;
      font-weight: 600;
    }

    .booking-passenger-fields {
      display: grid;
      grid-template-columns: repeat(3, minmax(0, 1fr));
      gap: 1rem;
    }

    .booking-traveler-list h2 {
      margin-bottom: 1.2rem;
      color: #111;
      font-size: 1.15rem;
    }

    .booking-review-list {
      margin: 0;
    }

    .booking-review-list > div {
      padding: 1rem 0;
      border-bottom: 1px solid #aaa;
    }

    .booking-review-list dt {
      margin-bottom: 0.35rem;
      font-weight: 600;
    }

    .booking-review-list dd {
      margin: 0;
      color: #222;
    }

    .booking-review-passengers {
      margin: 0;
      padding-left: 1.25rem;
    }

    .booking-review-passengers li + li {
      margin-top: 0.4rem;
    }

    .booking-terms {
      display: flex;
      align-items: center;
      gap: 0.5rem;
      margin-top: 1.5rem;
      color: #222;
    }

    .booking-terms input {
      width: 1rem;
      height: 1rem;
      accent-color: #053264;
    }

    @media (max-width: 1050px) {
      .booking-layout {
        grid-template-columns: minmax(0, 1fr);
      }

      .booking-package-card {
        max-width: 38rem;
      }

      .booking-steps {
        margin-bottom: 2rem;
      }

      .booking-step {
        gap: 0.4rem;
        font-size: 0.9rem;
      }

      .booking-step-number {
        width: 2rem;
        height: 2rem;
      }

      .booking-step-line {
        min-width: 0.75rem;
        margin: 0 0.4rem;
      }
    }

    @media (max-width: 540px) {
      .booking-journey {
        padding: 1.5rem 1rem 3rem;
      }

      .booking-steps {
        margin-bottom: 1.75rem;
      }

      .booking-step {
        flex-direction: column;
        gap: 0.25rem;
        font-size: 0.72rem;
      }

      .booking-step-line {
        align-self: flex-start;
        margin-top: 1rem;
      }

      .booking-package-card {
        padding: 0.8rem;
        border-radius: 1.2rem;
      }

      .booking-package-card img {
        border-radius: 1rem;
      }

      .booking-fields,
      .booking-passenger-fields,
      .booking-addons {
        grid-template-columns: 1fr;
      }

      .booking-field-wide {
        grid-column: auto;
      }

      .booking-page-actions {
        justify-content: space-between;
      }
    }
  </style>
</head>
<body>
  <?php $navbarBrandOnly = true; ?>
  <div class="header-wrapper"><?php require __DIR__ . '/includes/navbar.php'; ?></div>

  <main class="booking-journey">
    <nav class="booking-steps" aria-label="Booking steps">
      <?php
      $steps = ['trip' => 'Trip', 'travelers' => 'Travelers', 'review' => 'Review'];
      $stepIndex = array_search($step, array_keys($steps), true);
      $position = 0;
      foreach ($steps as $key => $label):
          $isCurrent = $step === $key;
          $isComplete = array_search($key, array_keys($steps), true) < $stepIndex;
          $position++;
      ?>
        <div class="booking-step <?= $isCurrent ? 'is-current' : '' ?> <?= $isComplete ? 'is-complete' : '' ?>"
          <?= $isCurrent ? 'aria-current="step"' : '' ?>>
          <span class="booking-step-number">
            <?php if ($isComplete): ?>
              <img src="images/akar-icons--check.svg" alt="" aria-hidden="true">
            <?php else: ?>
              <?= $position ?>
            <?php endif; ?>
          </span>
          <span><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
        <?php if ($position < count($steps)): ?><span class="booking-step-line" aria-hidden="true"></span><?php endif; ?>
      <?php endforeach; ?>
    </nav>

    <div class="booking-layout">
      <aside class="booking-package-card" aria-label="Selected tour package">
        <img src="<?= htmlspecialchars($package['image'], ENT_QUOTES, 'UTF-8') ?>"
          alt="<?= htmlspecialchars($package['nation'], ENT_QUOTES, 'UTF-8') ?> tour destination">
        <h1><?= htmlspecialchars($packageCode . ' / ' . strtoupper($package['nation']), ENT_QUOTES, 'UTF-8') ?></h1>
        <p>Duration: <?= htmlspecialchars($package['duration'], ENT_QUOTES, 'UTF-8') ?></p>
        <p>Your Stops: <?= htmlspecialchars($package['stops'], ENT_QUOTES, 'UTF-8') ?></p>

        <?php if ($step !== 'trip'): ?>
          <section class="booking-trip-summary">
            <h2>YOUR TRIP</h2>
            <p>Travel Date<br><span><?= htmlspecialchars($travelDateDisplay, ENT_QUOTES, 'UTF-8') ?></span></p>
            <p>Travelers<br><span><?= (int)$travelers ?></span></p>
            <p>Selected Add-Ons<br><span>
              <?= $selectedAddOns === []
                ? 'None selected'
                : htmlspecialchars(implode(', ', array_map(function ($addon) use ($addonOptions) {
                    return $addonOptions[$addon]['label'];
                }, $selectedAddOns)), ENT_QUOTES, 'UTF-8') ?>
            </span></p>
          </section>
          <div class="booking-price-total">
            <span>Total</span><span><?= number_format($estimatedTotal) ?> PHP</span>
          </div>
        <?php endif; ?>
      </aside>

      <section class="booking-form-panel" aria-label="<?= htmlspecialchars($steps[$step], ENT_QUOTES, 'UTF-8') ?> details">
        <?php if ($step === 'trip'): ?>
          <form id="booking-trip-form" method="post"
            action="<?= htmlspecialchars($tripUrl . '&step=trip', ENT_QUOTES, 'UTF-8') ?>"
            data-base-price="<?= (int)$package['price'] ?>">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
          <?php if ($formError !== ''): ?>
            <p role="alert" style="margin-bottom: 1rem; color: #8a1111; font-weight: 600;">
              <?= htmlspecialchars($formError, ENT_QUOTES, 'UTF-8') ?>
            </p>
          <?php endif; ?>
          <div class="booking-fields">
            <div class="booking-field">
              <label for="travel-date">Travel Date</label>
              <input id="travel-date" name="travel_date" type="date"
                min="<?= htmlspecialchars(date('Y-m-d'), ENT_QUOTES, 'UTF-8') ?>"
                value="<?= htmlspecialchars($travelDate, ENT_QUOTES, 'UTF-8') ?>" required>
            </div>
            <div class="booking-field">
              <label for="traveler-count">Number of Travelers</label>
              <div class="booking-traveler-control">
                <button type="button" data-traveler-adjust="-1" aria-label="Decrease travelers"
                  <?= $travelers <= 1 || $availableSlots === 0 ? 'disabled' : '' ?>>−</button>
                <input id="traveler-count" name="travelers" type="number" min="1"
                  max="<?= max(1, (int)$availableSlots) ?>"
                  <?= $availableSlots === 0 ? 'disabled' : '' ?>
                  value="<?= (int)$travelers ?>" required>
                <button type="button" data-traveler-adjust="1" aria-label="Increase travelers"
                  <?= $travelers >= $availableSlots || $availableSlots === 0 ? 'disabled' : '' ?>>+</button>
              </div>
              <p class="booking-availability-note <?= $availableSlots === 0 ? 'is-full' : '' ?>" role="status">
                <?= $availableSlots === 0
                  ? 'This package is fully booked.'
                  : htmlspecialchars($availableSlots . ' package slots available.', ENT_QUOTES, 'UTF-8') ?>
              </p>
            </div>
          </div>

          <h2 class="booking-addon-heading">Optional Expedition Add-Ons</h2>
          <div class="booking-addons">
            <?php foreach ($addonOptions as $addonCode => $addon): ?>
              <label class="booking-addon">
                <input type="checkbox" name="add_ons[]"
                  value="<?= htmlspecialchars($addonCode, ENT_QUOTES, 'UTF-8') ?>"
                  data-addon-price="<?= htmlspecialchars((string)$addon['price'], ENT_QUOTES, 'UTF-8') ?>"
                  data-addon-label="<?= htmlspecialchars($addon['label'], ENT_QUOTES, 'UTF-8') ?>"
                  <?= in_array($addonCode, $selectedAddOns, true) ? 'checked' : '' ?>>
                <span>
                  <?= htmlspecialchars($addon['label'], ENT_QUOTES, 'UTF-8') ?>
                  <small><?= number_format($addon['price'], 2) ?> PHP per traveler</small>
                </span>
              </label>
            <?php endforeach; ?>
          </div>

          <div class="booking-price-summary" aria-live="polite">
            <div class="booking-price-line"><span>Package Price</span><span id="booking-base-total"><?= number_format($packageTotal) ?> PHP</span></div>
            <div id="booking-addon-lines">
              <?php if ($selectedAddOns === []): ?>
                <div class="booking-price-line"><span>Optional add-ons</span><span>₱0</span></div>
              <?php else: ?>
                <?php foreach ($selectedAddOns as $addon): ?>
                  <div class="booking-price-line">
                    <span><?= htmlspecialchars($addonOptions[$addon]['label'], ENT_QUOTES, 'UTF-8') ?></span>
                    <span><?= number_format($addonOptions[$addon]['price'] * $travelers) ?> PHP</span>
                  </div>
                <?php endforeach; ?>
              <?php endif; ?>
            </div>
            <div class="booking-price-total"><span>Estimated Total</span><span id="booking-estimated-total"><?= number_format($estimatedTotal) ?> PHP</span></div>
          </div>
          <div class="booking-page-actions">
            <button class="booking-page-button" type="submit" <?= $availableSlots === 0 ? 'disabled' : '' ?>>
              Next: Travelers &gt;
            </button>
          </div>
          </form>

        <?php elseif ($step === 'travelers'): ?>
          <form id="booking-travelers-form" method="post"
            action="<?= htmlspecialchars($tripUrl . '&step=travelers', ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
            <?php if ($formError !== ''): ?>
              <p role="alert" style="margin-bottom: 1rem; color: #8a1111; font-weight: 600;">
                <?= htmlspecialchars($formError, ENT_QUOTES, 'UTF-8') ?>
              </p>
            <?php endif; ?>

            <h2>YOUR DETAILS</h2>
            <div class="booking-fields">
              <div class="booking-field">
                <label for="contact-email">Email Address</label>
                <input id="contact-email" name="contact_email" type="email" maxlength="150"
                  value="<?= htmlspecialchars($contactEmail, ENT_QUOTES, 'UTF-8') ?>" required>
              </div>
              <div class="booking-field booking-field-wide">
                <label for="contact-address">Complete Address</label>
                <input id="contact-address" name="contact_address" type="text" maxlength="255"
                  value="<?= htmlspecialchars($contactAddress, ENT_QUOTES, 'UTF-8') ?>" required>
              </div>
            </div>

            <section class="booking-traveler-list">
              <h2>Travelers</h2>
              <?php for ($travelerNumber = 1; $travelerNumber <= $travelers; $travelerNumber++): ?>
                <?php $passenger = $passengerRecords[$travelerNumber]; ?>
                <div class="booking-passenger-card">
                  <h3>
                    Traveler #<?= $travelerNumber ?>
                    <?= $travelerNumber === 1 ? '(Lead Traveler / Primary Contact)' : '' ?>
                  </h3>
                  <div class="booking-passenger-fields">
                    <div class="booking-field">
                      <label for="traveler-<?= $travelerNumber ?>-first-name">First Name</label>
                      <input id="traveler-<?= $travelerNumber ?>-first-name"
                        name="passengers[<?= $travelerNumber ?>][first_name]" type="text"
                        maxlength="100" value="<?= htmlspecialchars($passenger['first_name'], ENT_QUOTES, 'UTF-8') ?>"
                        autocomplete="given-name" required>
                    </div>
                    <div class="booking-field">
                      <label for="traveler-<?= $travelerNumber ?>-last-name">Last Name</label>
                      <input id="traveler-<?= $travelerNumber ?>-last-name"
                        name="passengers[<?= $travelerNumber ?>][last_name]" type="text"
                        maxlength="100" value="<?= htmlspecialchars($passenger['last_name'], ENT_QUOTES, 'UTF-8') ?>"
                        autocomplete="family-name" required>
                    </div>
                    <div class="booking-field">
                      <label for="traveler-<?= $travelerNumber ?>-phone">Contact Number</label>
                      <input id="traveler-<?= $travelerNumber ?>-phone"
                        name="passengers[<?= $travelerNumber ?>][phone]" type="tel"
                        inputmode="numeric" pattern="09[0-9]{8,9}" maxlength="11"
                        value="<?= htmlspecialchars($passenger['phone'], ENT_QUOTES, 'UTF-8') ?>"
                        autocomplete="tel" required>
                    </div>
                  </div>
                </div>
              <?php endfor; ?>
            </section>

            <div class="booking-page-actions">
              <a class="booking-page-button booking-page-button-secondary"
                href="<?= htmlspecialchars($tripUrl . '&step=trip', ENT_QUOTES, 'UTF-8') ?>">&lt; Back</a>
              <button class="booking-page-button" type="submit">Next: Review &gt;</button>
            </div>
          </form>

        <?php else: ?>
          <form method="post" action="<?= htmlspecialchars($tripUrl . '&step=review', ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
            <?php if ($formError !== ''): ?>
              <p role="alert" style="margin-bottom: 1rem; color: #8a1111; font-weight: 600;">
                <?= htmlspecialchars($formError, ENT_QUOTES, 'UTF-8') ?>
              </p>
            <?php endif; ?>
            <h2>Review Your Reservation</h2>
            <dl class="booking-review-list">
              <div><dt>Selected Package</dt><dd>
                <?= htmlspecialchars($packageCode . ' — ' . $package['nation'], ENT_QUOTES, 'UTF-8') ?>
              </dd></div>
              <div><dt>Travel Date</dt><dd><?= htmlspecialchars($travelDateDisplay, ENT_QUOTES, 'UTF-8') ?></dd></div>
              <div><dt>Number of Travelers</dt><dd><?= (int)$travelers ?></dd></div>
              <div><dt>Contact Email</dt><dd><?= htmlspecialchars($contactEmail, ENT_QUOTES, 'UTF-8') ?></dd></div>
              <div><dt>Complete Address</dt><dd><?= htmlspecialchars($contactAddress, ENT_QUOTES, 'UTF-8') ?></dd></div>
              <div><dt>Traveler List</dt><dd>
                <ul class="booking-review-passengers">
                  <?php foreach ($passengerRecords as $travelerNumber => $passenger): ?>
                    <li>
                      Traveler #<?= (int)$travelerNumber ?><?= $travelerNumber === 1 ? ' (Lead Traveler)' : '' ?>:
                      <?= htmlspecialchars($passenger['first_name'] . ' ' . $passenger['last_name'], ENT_QUOTES, 'UTF-8') ?>
                      — <?= htmlspecialchars($passenger['phone'], ENT_QUOTES, 'UTF-8') ?>
                    </li>
                  <?php endforeach; ?>
                </ul>
              </dd></div>
            </dl>

            <section class="booking-traveler-list">
              <h2>Itemized Amount Due</h2>
              <div class="booking-price-line">
                <span><?= htmlspecialchars($package['nation'], ENT_QUOTES, 'UTF-8') ?> package × <?= (int)$travelers ?></span>
                <span><?= number_format($packageTotal, 2) ?> PHP</span>
              </div>
              <?php foreach ($selectedAddOns as $addon): ?>
                <div class="booking-price-line">
                  <span><?= htmlspecialchars($addonOptions[$addon]['label'], ENT_QUOTES, 'UTF-8') ?> × <?= (int)$travelers ?></span>
                  <span><?= number_format($addonOptions[$addon]['price'] * $travelers, 2) ?> PHP</span>
                </div>
              <?php endforeach; ?>
              <?php if ($selectedAddOns === []): ?>
                <div class="booking-price-line"><span>Optional add-ons</span><span>0.00 PHP</span></div>
              <?php endif; ?>
              <div class="booking-price-total"><span>Total Amount Due</span><span><?= number_format($estimatedTotal, 2) ?> PHP</span></div>
            </section>

            <label class="booking-terms">
              <input type="checkbox" name="agree_terms" value="1" required>
              <span>I agree to the booking terms and the 24-hour payment deadline.</span>
            </label>
            <div class="booking-page-actions">
              <a class="booking-page-button booking-page-button-secondary" href="<?= htmlspecialchars($tripUrl . '&step=travelers', ENT_QUOTES, 'UTF-8') ?>">&lt; Back</a>
              <button class="booking-page-button" type="submit">Confirm Reservation</button>
            </div>
          </form>
        <?php endif; ?>
      </section>
    </div>
  </main>
  <script>
    (function () {
      const form = document.getElementById('booking-trip-form');
      if (!form) return;

      const travelerInput = document.getElementById('traveler-count');
      const basePrice = Number(form.dataset.basePrice);
      const maxTravelers = Number(travelerInput.max);
      const addonInputs = Array.from(form.querySelectorAll('[data-addon-price]'));
      const addonLines = document.getElementById('booking-addon-lines');
      const baseTotal = document.getElementById('booking-base-total');
      const estimatedTotal = document.getElementById('booking-estimated-total');
      const numberFormat = new Intl.NumberFormat('en-PH', { maximumFractionDigits: 0 });
      function updateEstimate() {
        const parsedTravelers = Number.parseInt(travelerInput.value, 10);
        const travelers = Number.isInteger(parsedTravelers)
          ? Math.min(maxTravelers, Math.max(1, parsedTravelers))
          : 1;
        const selectedAddons = addonInputs.filter(function (input) {
          return input.checked;
        });
        const packageTotal = basePrice * travelers;
        const addonTotal = selectedAddons.reduce(function (total, input) {
          return total + Number(input.dataset.addonPrice) * travelers;
        }, 0);

        baseTotal.textContent = numberFormat.format(packageTotal) + ' PHP';
        estimatedTotal.textContent = numberFormat.format(packageTotal + addonTotal) + ' PHP';
        addonLines.replaceChildren();

        if (selectedAddons.length === 0) {
          const row = document.createElement('div');
          const label = document.createElement('span');
          const amount = document.createElement('span');
          row.className = 'booking-price-line';
          label.textContent = 'Optional add-ons';
          amount.textContent = '₱0';
          row.append(label, amount);
          addonLines.appendChild(row);
        } else {
          selectedAddons.forEach(function (input) {
            const row = document.createElement('div');
            const label = document.createElement('span');
            const amount = document.createElement('span');
            row.className = 'booking-price-line';
            label.textContent = input.dataset.addonLabel;
            amount.textContent = numberFormat.format(Number(input.dataset.addonPrice) * travelers) + ' PHP';
            row.append(label, amount);
            addonLines.appendChild(row);
          });
        }

        form.querySelector('[data-traveler-adjust="-1"]').disabled = travelers <= 1;
        form.querySelector('[data-traveler-adjust="1"]').disabled = travelers >= maxTravelers;
      }

      form.querySelectorAll('[data-traveler-adjust]').forEach(function (button) {
        button.addEventListener('click', function () {
          const current = Number.parseInt(travelerInput.value, 10) || 1;
          const adjustment = Number(button.dataset.travelerAdjust);
          travelerInput.value = String(Math.min(maxTravelers, Math.max(1, current + adjustment)));
          updateEstimate();
        });
      });

      travelerInput.addEventListener('input', updateEstimate);
      addonInputs.forEach(function (input) {
        input.addEventListener('change', updateEstimate);
      });
      updateEstimate();
    }());
  </script>
</body>
</html>
