<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/auth.php';

$requestedPackage = is_string($_GET['package'] ?? null) ? strtoupper(trim($_GET['package'])) : '';
$returnTo = $requestedPackage !== ''
    ? 'booking-journey.php?package=' . $requestedPackage
    : 'about.php';
require_customer($returnTo);

require_once __DIR__ . '/includes/booking-inventory.php';
release_expired_pending_bookings($pdo);

$packages = [
    'MOND-01' => [
        'nation' => 'Mondstadt',
        'page' => 'mondstadt.php',
        'duration' => '3 days / 2 nights',
        'price' => 12500,
        'image' => 'images/mondstadt-hero.webp',
        'stops' => 'Cider Lake, Windrise, Cathedral of Mondstadt',
        'stop_items' => [
            ['label' => 'Cider Lake', 'image' => 'images/cider-lake.webp'],
            ['label' => 'Windrise', 'image' => 'images/windrise.webp'],
            ['label' => 'Cathedral of Mondstadt', 'image' => 'images/cathedral-of-mondstadt.webp']
        ]
    ],
    'LIYUE-02' => [
        'nation' => 'Liyue',
        'page' => 'liyue.php',
        'duration' => '4 days / 3 nights',
        'price' => 15000,
        'image' => 'images/liyue-hero.jpg',
        'stops' => 'Liyue Harbor, Mt. Aocang, Wangshu Inn',
        'stop_items' => [
            ['label' => 'Liyue Harbor', 'image' => 'images/liyue-harbor.png'],
            ['label' => 'Mt. Aocang', 'image' => 'images/mt.aocang.png'],
            ['label' => 'Wangshu Inn', 'image' => 'images/wangshu-inn.webp']
        ]
    ],
    'INAZ-03' => [
        'nation' => 'Inazuma',
        'page' => 'inazuma.php',
        'duration' => '4 days / 3 nights',
        'price' => 18000,
        'image' => 'images/hero-inazuma.webp',
        'stops' => 'Nakurami Grand Shrine, Ritou Trading Port, Tenshukaku',
        'stop_items' => [
            ['label' => 'Nakurami Grand Shrine', 'image' => 'images/nakurami-grand-shrine.webp'],
            ['label' => 'Ritou Trading Port', 'image' => 'images/ritou-trading-port.webp'],
            ['label' => 'Tenshukaku', 'image' => 'images/tenshukaku__inazuma_city.webp']
        ]
    ],
    'SUME-04' => [
        'nation' => 'Sumeru',
        'page' => 'sumeru.php',
        'duration' => '3 days / 3 nights',
        'price' => 14000,
        'image' => 'images/hero-sumeru.webp',
        'stops' => 'Sumeru City Academy, Gandharva Village, Caravan Ribat',
        'stop_items' => [
            ['label' => 'Sumeru City Academy', 'image' => 'images/sumeru-city-academy.jpg'],
            ['label' => 'Gandharva Village', 'image' => 'images/gandharva-village.png'],
            ['label' => 'Caravan Ribat', 'image' => 'images/caravan-ribat.png']
        ]
    ],
    'FONT-05' => [
        'nation' => 'Fontaine',
        'page' => 'fontaine.php',
        'duration' => '5 days / 4 nights',
        'price' => 20000,
        'image' => 'images/hero-fontaine.webp',
        'stops' => 'Court of Fontaine, Opera Epiclese, Lucine Fountain',
        'stop_items' => [
            ['label' => 'Court of Fontaine', 'image' => 'images/court-of-fontaine.png'],
            ['label' => 'Opera Epiclese', 'image' => 'images/opera-epiclese.webp'],
            ['label' => 'Lucine Fountain', 'image' => 'images/lucine-fountain.png']
        ]
    ],
    'NATL-06' => [
        'nation' => 'Natlan',
        'page' => 'natlan.php',
        'duration' => '4 days / 3 nights',
        'price' => 16500,
        'image' => 'images/hero-natlan.webp',
        'stops' => 'Tepecac Stadium, Children of the Echoes Canyon, People of the Springs',
        'stop_items' => [
            ['label' => 'Tepecac Stadium', 'image' => 'images/tepecac-stadium.png'],
            ['label' => 'Children of the Echoes Canyon', 'image' => 'images/children-of-the-echoes-canyon.png'],
            ['label' => 'People of the Springs', 'image' => 'images/people-of-the-spring.png']
        ]
    ],
    'SNEZ-07' => [
        'nation' => 'Snezhnaya',
        'page' => 'snezhnaya.php',
        'duration' => '5 days / 4 nights',
        'price' => 22000,
        'image' => 'images/hero-snezhnaya.png',
        'stops' => 'Zapolyarny Palace Outskirts, Frost-bound Valleys, Glacial Outposts',
        'stop_items' => [
            ['label' => 'Zapolyarny Palace Outskirts', 'image' => 'images/zapolyarny.png'],
            ['label' => 'Frost-bound Valleys', 'image' => 'images/frost-bound-valleys.png'],
            ['label' => 'Glacial Outposts', 'image' => 'images/glacial-outposts.png']
        ]
    ]
];

$packageCode = $_GET['package'] ?? 'MOND-01';
if (!is_string($packageCode) || preg_match('/^[A-Z0-9][A-Z0-9-]{1,19}$/', $packageCode) !== 1) {
    http_response_code(404);
    exit('Package not found.');
}

$step = $_GET['step'] ?? 'trip';
if (!in_array($step, ['trip', 'travelers', 'review'], true)) {
    $step = 'trip';
}

$packagePriceStatement = $pdo->prepare('
    SELECT nation_name, duration, base_price, is_active
    FROM packages
    WHERE package_code = :package_code
');
$packagePriceStatement->execute([':package_code' => $packageCode]);
$pkgRow = $packagePriceStatement->fetch();
if (!$pkgRow || (int)$pkgRow['is_active'] !== 1) {
    http_response_code(404);
    exit('Package not available.');
}

$package = $packages[$packageCode] ?? [
    'nation' => (string)$pkgRow['nation_name'],
    'page' => 'about.php#trips',
    'duration' => (string)$pkgRow['duration'],
    'price' => (float)$pkgRow['base_price'],
    'image' => 'images/mondstadt-hero.webp',
    'stops' => 'Custom itinerary — see package details',
    'stop_items' => []
];
$package['nation'] = (string)$pkgRow['nation_name'];
$package['duration'] = (string)$pkgRow['duration'];
$package['price'] = (float)$pkgRow['base_price'];

$packageGallery = [
    [
        'label' => $package['nation'] . ' Overview',
        'image' => $package['image'],
        'alt' => $package['nation'] . ' tour destination overview'
    ]
];
foreach ($package['stop_items'] as $stopItem) {
    $candidateImage = $stopItem['image'];
    $resolvedImage = (is_string($candidateImage) && $candidateImage !== '' && is_file(__DIR__ . '/' . $candidateImage))
        ? $candidateImage
        : $package['image'];
    $packageGallery[] = [
        'label' => $stopItem['label'],
        'image' => $resolvedImage,
        'alt' => $stopItem['label'] . ' in ' . $package['nation']
    ];
}

$availability = get_package_availability($pdo);
if (!array_key_exists($packageCode, $availability)) {
    http_response_code(503);
    exit('Package availability is unavailable. Please try again later.');
}
$availableSlots = $availability[$packageCode];
$price = number_format($package['price']);
$tripUrl = 'booking-journey.php?package=' . rawurlencode($packageCode);
$packagePage = $package['page'];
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

if ($step === 'travelers' && $_SERVER['REQUEST_METHOD'] !== 'POST' && customer_is_authenticated()) {
    $profileStmt = $pdo->prepare("
        SELECT full_name, first_name, last_name, email, phone, address
        FROM users
        WHERE user_id = :user_id AND role = 'customer'
        LIMIT 1
    ");
    $profileStmt->execute([':user_id' => (int)$_SESSION['user_id']]);
    $profile = $profileStmt->fetch();

    if ($profile) {
        if ($contactEmail === '' && !empty($profile['email'])) {
            $contactEmail = (string)$profile['email'];
        }
        if ($contactAddress === '' && !empty($profile['address'])) {
            $contactAddress = (string)$profile['address'];
        }

        $pfFirst = trim((string)($profile['first_name'] ?? ''));
        $pfLast = trim((string)($profile['last_name'] ?? ''));
        if ($pfFirst === '' && $pfLast === '' && !empty($profile['full_name'])) {
            $full = trim((string)$profile['full_name']);
            $pos = strrpos($full, ' ');
            $pfFirst = $pos !== false ? trim(substr($full, 0, $pos)) : $full;
            $pfLast = $pos !== false ? trim(substr($full, $pos + 1)) : '';
        }

        if ($passengerRecords[1]['first_name'] === '') {
            $passengerRecords[1]['first_name'] = $pfFirst;
        }
        if ($passengerRecords[1]['last_name'] === '') {
            $passengerRecords[1]['last_name'] = $pfLast;
        }
        if ($passengerRecords[1]['phone'] === '' && !empty($profile['phone'])) {
            $passengerRecords[1]['phone'] = (string)$profile['phone'];
        }
    }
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

        $travelDate = is_string($submittedDate) ? trim($submittedDate) : '';
        $date = DateTime::createFromFormat('!Y-m-d', $travelDate);
        $dateErrors = DateTime::getLastErrors();
        $validDate = $date instanceof DateTime
            && ($dateErrors === false || ($dateErrors['warning_count'] === 0 && $dateErrors['error_count'] === 0))
            && $date->format('Y-m-d') === $travelDate
            && $travelDate >= date('Y-m-d');

        if (!$validDate) {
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
            $existingDraft = $_SESSION['booking_drafts'][$packageCode] ?? [];
            $_SESSION['booking_drafts'][$packageCode] = [
                'travel_date' => $travelDate,
                'travelers' => $travelers,
                'add_ons' => $selectedAddOns,
                'contact' => is_array($existingDraft['contact'] ?? null) ? $existingDraft['contact'] : [],
                'passengers' => is_array($existingDraft['passengers'] ?? null) ? $existingDraft['passengers'] : []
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
        if (
            $contactAddress === ''
            || mb_strlen($contactAddress) > 255
            || preg_match('/[<>]/', $contactAddress) === 1
            || preg_match('/[\x00-\x1F\x7F]/', $contactAddress) === 1
            || strip_tags($contactAddress) !== $contactAddress
        ) {
            $errors[] = 'Enter a complete address of no more than 255 characters without HTML tags or angle brackets.';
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
                $firstName = is_string($submittedPassenger['first_name'] ?? null) ? trim($submittedPassenger['first_name']) : '';
                $lastName = is_string($submittedPassenger['last_name'] ?? null) ? trim($submittedPassenger['last_name']) : '';
                $phone = is_string($submittedPassenger['phone'] ?? null) ? trim($submittedPassenger['phone']) : '';

                $passengerRecords[$travelerNumber] = [
                    'first_name' => $firstName,
                    'last_name' => $lastName,
                    'phone' => $phone
                ];

                $validFirstName = preg_match("/^[\p{L}\s'-]{2,100}$/u", $firstName) === 1;
                $validLastName = preg_match("/^[\p{L}\s'-]{2,100}$/u", $lastName) === 1;
                $validPhone = preg_match('/^09\d{8,9}$/', $phone) === 1;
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
        $dateErrors = DateTime::getLastErrors();
        $validTravelDate = $travelDateObject instanceof DateTime
            && ($dateErrors === false || ($dateErrors['warning_count'] === 0 && $dateErrors['error_count'] === 0))
            && $travelDateObject->format('Y-m-d') === $travelDate
            && $travelDate >= date('Y-m-d');
        $validContact = filter_var($contactEmail, FILTER_VALIDATE_EMAIL)
            && strlen($contactEmail) <= 150
            && $contactAddress !== ''
            && mb_strlen($contactAddress) <= 255
            && preg_match('/[<>]/', $contactAddress) === 0
            && preg_match('/[\x00-\x1F\x7F]/', $contactAddress) === 0
            && strip_tags($contactAddress) === $contactAddress;
        $validPassengers = count($passengerRecords) === $travelers;

        foreach ($passengerRecords as $passenger) {
            if (
                preg_match("/^[\p{L}\s'-]{2,100}$/u", $passenger['first_name']) !== 1 ||
                preg_match("/^[\p{L}\s'-]{2,100}$/u", $passenger['last_name']) !== 1 ||
                preg_match('/^09\d{8,9}$/', $passenger['phone']) !== 1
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

                $packageLockStatement = $pdo->prepare("
                    SELECT base_price, is_active
                    FROM packages
                    WHERE package_code = :package_code
                    FOR UPDATE
                ");
                $packageLockStatement->execute([':package_code' => $packageCode]);
                $lockedPackage = $packageLockStatement->fetch();

                if ($lockedAvailableSlots === false) {
                    throw new RuntimeException('Package inventory is unavailable for this reservation.');
                }

                $lockedAvailableSlots = (int)$lockedAvailableSlots;
                if (!$lockedPackage || (int)$lockedPackage['is_active'] !== 1) {
                    $pdo->rollBack();
                    $formError = 'This package is no longer available for booking.';
                } elseif ($travelers > $lockedAvailableSlots) {
                    $pdo->rollBack();
                    $availableSlots = $lockedAvailableSlots;
                    $formError = 'Only ' . $availableSlots . ' package slots remain. Return to Trip and update your traveler count.';
                } else {
                    $package['price'] = (float)$lockedPackage['base_price'];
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
  <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
</head>
<body>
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
          <span class="booking-step-number"><?= $position ?></span>
          <span><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
        <?php if ($position < count($steps)): ?><span class="booking-step-line" aria-hidden="true"></span><?php endif; ?>
      <?php endforeach; ?>
    </nav>

    <div class="booking-layout">
      <aside class="booking-package-card" aria-label="Selected tour package"
        data-stops-gallery="<?= htmlspecialchars(json_encode($packageGallery, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8') ?>">
        <div class="booking-media-carousel">
          <button type="button" class="booking-media-arrow booking-media-prev" data-stop-prev aria-label="Previous stop">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M15 18l-6-6 6-6"></path>
            </svg>
          </button>
          <button type="button" class="booking-media-zoom-trigger" data-stop-zoom
            aria-label="Zoom in on <?= htmlspecialchars($packageGallery[0]['label'], ENT_QUOTES, 'UTF-8') ?>">
            <img data-stop-image src="<?= htmlspecialchars($packageGallery[0]['image'], ENT_QUOTES, 'UTF-8') ?>"
              alt="<?= htmlspecialchars($packageGallery[0]['alt'], ENT_QUOTES, 'UTF-8') ?>">
            <span class="booking-zoom-hint" aria-hidden="true">
              <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="11" cy="11" r="7"></circle>
                <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                <line x1="11" y1="8" x2="11" y2="14"></line>
                <line x1="8" y1="11" x2="14" y2="11"></line>
              </svg>
            </span>
          </button>
          <button type="button" class="booking-media-arrow booking-media-next" data-stop-next aria-label="Next stop">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M9 18l6-6-6-6"></path>
            </svg>
          </button>
        </div>
        <div class="booking-stop-caption-bar" aria-live="polite">
          <span class="booking-stop-caption" data-stop-caption><?= htmlspecialchars($packageGallery[0]['label'], ENT_QUOTES, 'UTF-8') ?></span>
          <span class="booking-stop-counter" data-stop-counter>1 / <?= count($packageGallery) ?></span>
        </div>
        <h1><?= htmlspecialchars($packageCode . ' / ' . strtoupper($package['nation']), ENT_QUOTES, 'UTF-8') ?></h1>
        <p>Duration: <?= htmlspecialchars($package['duration'], ENT_QUOTES, 'UTF-8') ?></p>
        <p>Your Stops: <?= htmlspecialchars($package['stops'], ENT_QUOTES, 'UTF-8') ?></p>

        <?php if ($step === 'travelers'): ?>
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
            data-base-price="<?= (int)$package['price'] ?>" novalidate>
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
          <?php if ($formError !== ''): ?>
            <p class="booking-form-error" role="alert">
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
            <a class="booking-page-button booking-page-button-secondary"
              href="<?= htmlspecialchars($packagePage, ENT_QUOTES, 'UTF-8') ?>">&lt; Back</a>
            <button class="booking-page-button" type="submit" <?= $availableSlots === 0 ? 'disabled' : '' ?>>
              Next: Travelers &gt;
            </button>
          </div>
          </form>

        <?php elseif ($step === 'travelers'): ?>
          <form id="booking-travelers-form" method="post"
            action="<?= htmlspecialchars($tripUrl . '&step=travelers', ENT_QUOTES, 'UTF-8') ?>" novalidate>
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
            <?php if ($formError !== ''): ?>
              <p class="booking-form-error" role="alert">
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
          <form method="post" action="<?= htmlspecialchars($tripUrl . '&step=review', ENT_QUOTES, 'UTF-8') ?>" novalidate>
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
            <?php if ($formError !== ''): ?>
              <p class="booking-form-error" role="alert">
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

  <div id="booking-image-lightbox" class="booking-lightbox" role="dialog" aria-modal="true"
    aria-labelledby="booking-lightbox-caption" hidden>
    <button type="button" class="booking-lightbox-close" data-lightbox-close aria-label="Close zoomed image">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <line x1="18" y1="6" x2="6" y2="18"></line>
        <line x1="6" y1="6" x2="18" y2="18"></line>
      </svg>
    </button>
    <button type="button" class="booking-lightbox-arrow booking-lightbox-prev" data-lightbox-prev aria-label="Previous stop">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M15 18l-6-6 6-6"></path>
      </svg>
    </button>
    <div class="booking-lightbox-dialog">
      <div id="booking-lightbox-stage" class="booking-lightbox-stage">
        <img id="booking-lightbox-img"
          src="<?= htmlspecialchars($packageGallery[0]['image'], ENT_QUOTES, 'UTF-8') ?>"
          alt="<?= htmlspecialchars($packageGallery[0]['alt'], ENT_QUOTES, 'UTF-8') ?>">
      </div>
      <div class="booking-lightbox-footer">
        <span id="booking-lightbox-caption"><?= htmlspecialchars($packageGallery[0]['label'], ENT_QUOTES, 'UTF-8') ?></span>
        <span id="booking-lightbox-counter">1 / <?= count($packageGallery) ?></span>
      </div>
    </div>
    <button type="button" class="booking-lightbox-arrow booking-lightbox-next" data-lightbox-next aria-label="Next stop">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M9 18l6-6-6-6"></path>
      </svg>
    </button>
  </div>

  <script src="script.js?v=<?= filemtime(__DIR__ . '/script.js') ?>"></script>
</body>
</html>