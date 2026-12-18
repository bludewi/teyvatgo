<?php
require_once __DIR__ . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: about.php#trips');
    exit;
}

$packageCode = $_POST['package_code'] ?? '';
$knownPackages = ['MOND-01', 'LIYUE-02', 'INAZ-03', 'SUME-04', 'FONT-05', 'NATL-06', 'SNEZ-07'];
if (!is_string($packageCode) || !in_array($packageCode, $knownPackages, true)) {
    http_response_code(400);
    exit('Invalid package selection.');
}

$journeyUrl = 'booking-journey.php?package=' . rawurlencode($packageCode);
$firstName = $_POST['first_name'] ?? '';
$lastName = $_POST['last_name'] ?? '';
$email = $_POST['email'] ?? '';
$phone = $_POST['phone'] ?? '';
$travelDate = $_POST['travel_date'] ?? '';
$travelerInput = $_POST['travelers'] ?? null;
$travelers = is_string($travelerInput) || is_int($travelerInput)
    ? filter_var($travelerInput, FILTER_VALIDATE_INT)
    : false;
$firstName = is_string($firstName) ? trim($firstName) : '';
$lastName = is_string($lastName) ? trim($lastName) : '';
$email = is_string($email) ? trim($email) : '';
$phone = is_string($phone) ? trim($phone) : '';
$travelDate = is_string($travelDate) ? trim($travelDate) : '';
$date = DateTime::createFromFormat('!Y-m-d', $travelDate);

if (
    !csrf_token_is_valid($_POST['csrf_token'] ?? null) ||
    !preg_match("/^[A-Za-zÀ-ÿ\\s'-]{2,100}$/", $firstName) ||
    !preg_match("/^[A-Za-zÀ-ÿ\\s'-]{2,100}$/", $lastName) ||
    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    !preg_match('/^09\\d{8,9}$/', $phone) ||
    !$date ||
    $date->format('Y-m-d') !== $travelDate ||
    $travelDate < date('Y-m-d') ||
    $travelers === false ||
    $travelers < 1 ||
    $travelers > 20 ||
    !isset($_POST['agree_terms'])
) {
    $_SESSION['flash'] = ['type' => 'error', 'text' => 'Invalid booking details. Please check all required fields.'];
    header('Location: ' . booking_return_to($packageCode));
    exit;
}

$_SESSION['booking_drafts'][$packageCode] = [
    'travel_date' => $travelDate,
    'travelers' => $travelers,
    'add_ons' => [],
    'contact' => ['email' => $email, 'address' => ''],
    'passengers' => [
        1 => [
            'first_name' => $firstName,
            'last_name' => $lastName,
            'phone' => $phone
        ]
    ]
];

require_customer($journeyUrl . '&step=review');
header('Location: ' . $journeyUrl . '&step=travelers');
exit;
