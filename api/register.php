<?php
require_once '../config.php';

$data = json_decode(file_get_contents('php://input'), true);

$firstName = $data['firstName'] ?? '';
$lastName = $data['lastName'] ?? '';
$middleName = $data['middleName'] ?? '';
$nickname = $data['nickname'] ?? '';
$sex = $data['sex'] ?? '';
$civilStatus = $data['civilStatus'] ?? '';
$username = $data['username'] ?? '';
$password = $data['password'] ?? '';
$contact = $data['contact'] ?? '';
$cellphone = $data['cellphone'] ?? '';
$dateOfBirth = $data['dateOfBirth'] ?? '';
$gmail = trim($data['gmail'] ?? '');
$otp = trim($data['otp'] ?? '');
$address = $data['address'] ?? '';
$residencePurok = $data['residencePurok'] ?? '';
$residenceBarangay = $data['residenceBarangay'] ?? '';
$residenceMunCity = $data['residenceMunCity'] ?? '';
$residenceProvince = $data['residenceProvince'] ?? '';
$birthPlacePurok = $data['birthPlacePurok'] ?? '';
$birthPlaceBarangay = $data['birthPlaceBarangay'] ?? '';
$birthPlaceMunCity = $data['birthPlaceMunCity'] ?? '';
$birthPlaceProvince = $data['birthPlaceProvince'] ?? '';
$payorName = $data['payorName'] ?? '';
$religion = $data['religion'] ?? '';
$collectionAddress = $data['collectionAddress'] ?? '';
$occupation = $data['occupation'] ?? '';
$validIdType = $data['validIdType'] ?? '';
$validIdNo = $data['validIdNo'] ?? '';
$validIdImage = $data['validIdImage'] ?? '';
$residenceImage = $data['residenceImage'] ?? '';
$planHolderContact = $data['planHolderContact'] ?? '';
$beneficiaryContact = $data['beneficiaryContact'] ?? '';
$insuranceAvailDate = $data['insuranceAvailDate'] ?? date('Y-m-d');
$entryAmount = floatval($data['entryAmount'] ?? 0);
$termsAccepted = $data['termsAccepted'] ?? false;
$beneficiaries = $data['beneficiaries'] ?? [];

// Validate terms acceptance
if (!$termsAccepted) {
    echo json_encode(['success' => false, 'message' => 'You must agree to the Terms and Conditions.']);
    exit;
}

if (!preg_match('/^[A-Z0-9._%+-]+@gmail\.com$/i', $gmail)) {
    echo json_encode(['success' => false, 'message' => 'A valid Gmail address is required.']);
    exit;
}
if (strlen($password) < 16 || !preg_match('/[A-Z]/', $password) || !preg_match('/[a-z]/', $password) || !preg_match('/[0-9]/', $password) || !preg_match('/[^A-Za-z0-9]/', $password)) {
    echo json_encode(['success' => false, 'message' => 'Password must be at least 16 characters and include uppercase, lowercase, number, and symbol.']);
    exit;
}
if (empty($_SESSION['registration_otp']) || $_SESSION['registration_otp']['email'] !== strtolower($gmail) || $_SESSION['registration_otp']['expires'] < time() || !hash_equals($_SESSION['registration_otp']['code'], $otp)) {
    echo json_encode(['success' => false, 'message' => 'Invalid or expired Gmail OTP.']);
    exit;
}
unset($_SESSION['registration_otp']);

if (empty($validIdType) || empty($validIdNo) || empty($validIdImage) || empty($residenceImage)) {
    echo json_encode(['success' => false, 'message' => 'ID type, ID number, ID image, and residence image are required.']);
    exit;
}

function saveRegistrationImage($dataUrl, $prefix) {
    if (!preg_match('/^data:image\/([a-zA-Z0-9]+);base64,([A-Za-z0-9+\/=]+)$/', $dataUrl, $matches)) {
        throw new RuntimeException('Only JPG, PNG, or WebP images are allowed.');
    }
    $imageData = base64_decode($matches[2], true);
    if ($imageData === false) {
        throw new RuntimeException('Invalid image data encoding.');
    }

    // Deep Binary Image Inspection
    $inspection = inspectImageBinary($imageData);
    if (!$inspection['valid']) {
        throw new RuntimeException('Binary inspection error: ' . $inspection['error']);
    }

    // Save in secure private storage folder outside direct public access
    $extension = $inspection['extension'];
    $uploadDir = dirname(__DIR__) . '/storage/private_uploads/';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0700, true)) {
        throw new RuntimeException('Unable to create the secure private upload directory.');
    }
    $filename = $prefix . '_' . bin2hex(random_bytes(16)) . '.' . $extension;
    if (file_put_contents($uploadDir . $filename, $imageData) === false) {
        throw new RuntimeException('Unable to securely save the uploaded citizen document.');
    }
    return 'storage/private_uploads/' . $filename;
}

// Validate contact: exactly 11 digits
if (!preg_match('/^\d{11}$/', $cellphone)) {
    echo json_encode(['success' => false, 'message' => 'Cellphone number must be exactly 11 digits.']);
    exit;
}

// Validate date of birth
if (empty($dateOfBirth)) {
    echo json_encode(['success' => false, 'message' => 'Date of birth is required.']);
    exit;
}

// Validate insurance avail date
if (empty($insuranceAvailDate)) {
    $insuranceAvailDate = date('Y-m-d');
}

// Validate at least 1 beneficiary
$validBeneficiaries = [];
foreach ($beneficiaries as $b) {
    if (!empty($b['firstName']) && !empty($b['lastName']) && !empty($b['dateOfBirth'])) {
        // Check beneficiary is 18+
        $bDob = new DateTime($b['dateOfBirth']);
        $today = new DateTime();
        $age = $today->diff($bDob)->y;
        if ($age < 18) {
            echo json_encode(['success' => false, 'message' => 'Beneficiary "' . $b['firstName'] . ' ' . $b['lastName'] . '" must be at least 18 years old.']);
            exit;
        }
        $validBeneficiaries[] = $b;
    }
}

if (count($validBeneficiaries) < 1) {
    echo json_encode(['success' => false, 'message' => 'At least 1 beneficiary (18 years or above) is required.']);
    exit;
}

if (count($validBeneficiaries) > 5) {
    echo json_encode(['success' => false, 'message' => 'Maximum of 5 beneficiaries allowed.']);
    exit;
}

// Check if email exists
$stmt = $pdo->prepare("SELECT id FROM users WHERE username = ?");
$stmt->execute([$username]);
if ($stmt->fetch()) {
    echo json_encode(['success' => false, 'message' => 'Username already taken.']);
    exit;
}

// Calculate dates based on insurance avail date
$membershipDate = $insuranceAvailDate;
$contestabilityEnd = date('Y-m-d', strtotime($insuranceAvailDate . ' +1 year'));
$hashedPassword = password_hash($password, PASSWORD_DEFAULT);

// Generate sequential member ID (e.g. M-01, M-02...)
$stmt = $pdo->query("SELECT MAX(CAST(SUBSTRING(member_id, 3) AS UNSIGNED)) as max_id FROM users WHERE member_id LIKE 'M-%'");
$row = $stmt->fetch();
$nextId = ($row['max_id'] ? (int)$row['max_id'] : 0) + 1;
$memberId = 'M-' . str_pad($nextId, 2, '0', STR_PAD_LEFT);

// Build beneficiary summary string (for legacy column)
$beneficiarySummary = implode(', ', array_map(function($b) {
    return $b['firstName'] . ' ' . ($b['middleName'] ?? '') . ' ' . $b['lastName'];
}, $validBeneficiaries));

try {
    $pdo->beginTransaction();

    $validIdImagePath = saveRegistrationImage($validIdImage, 'valid_id');
    $residenceImagePath = saveRegistrationImage($residenceImage, 'residence');

    $encValidIdNo = encryptField($validIdNo);
    $encCellphone = encryptField($cellphone);
    $encDob = encryptField($dateOfBirth);
    $encPlanHolderContact = encryptField($planHolderContact);
    $encBeneficiaryContact = encryptField($beneficiaryContact);

    // Insert user
    $stmt = $pdo->prepare("INSERT INTO users (member_id, first_name, last_name, middle_name, nickname, sex, civil_status, contact, cellphone, date_of_birth, gmail, address, residence_purok, residence_barangay, residence_mun_city, residence_province, birth_place_purok, birth_place_barangay, birth_place_mun_city, birth_place_province, payor_name, religion, collection_address, occupation, valid_id_type, valid_id_no, valid_id_image, residence_image, plan_holder_contact, beneficiary_contact, membership_date, contestability_end, insurance_avail_date, beneficiary, membership_type, entry_amount, status, username, password, role) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'regular', ?, 'pending', ?, ?, 'member')");
    $stmt->execute([$memberId, $firstName, $lastName, $middleName, $nickname, $sex, $civilStatus, $encCellphone, $encCellphone, $encDob, $gmail, $address, $residencePurok, $residenceBarangay, $residenceMunCity, $residenceProvince, $birthPlacePurok, $birthPlaceBarangay, $birthPlaceMunCity, $birthPlaceProvince, $payorName, $religion, $collectionAddress, $occupation, $validIdType, $encValidIdNo, $validIdImagePath, $residenceImagePath, $encPlanHolderContact, $encBeneficiaryContact, $membershipDate, $contestabilityEnd, $insuranceAvailDate, $beneficiarySummary, $entryAmount, $username, $hashedPassword]);
    
    $userId = $pdo->lastInsertId();

    // Insert beneficiaries
    $bStmt = $pdo->prepare("INSERT INTO beneficiaries (user_id, first_name, last_name, middle_name, cellphone, date_of_birth, relation, civil_status, beneficiary_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
    foreach ($validBeneficiaries as $i => $b) {
        $bStmt->execute([
            $userId,
            $b['firstName'] ?? '',
            $b['lastName'] ?? '',
            $b['middleName'] ?? '',
            encryptField($b['cellphone'] ?? ''),
            encryptField($b['dateOfBirth'] ?? null),
            $b['relation'] ?? '',
            $b['civilStatus'] ?? '',
            $i + 1
        ]);
    }

    // Record entry amount as initial payment if > 0
    // Use the insurance avail date month so it appears as the first ledger entry
    if ($entryAmount > 0) {
        $payStmt = $pdo->prepare("INSERT INTO payments (user_id, amount, payment_method, payment_mode, payment_date, month_covered, status, notes) VALUES (?, ?, ?, 'face_to_face', CURDATE(), ?, 'paid', 'Entry amount upon registration')");
        $entryMonth = date('Y-m', strtotime($insuranceAvailDate));
        $payStmt->execute([$userId, $entryAmount, 'cash', $entryMonth]);
    }

    $pdo->commit();
    auditLog('registration_submitted', 'New registration submitted for admin review', $userId, $username);
    echo json_encode(['success' => true, 'message' => 'Registration successful! Wait for admin approval.']);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode(['success' => false, 'message' => 'Registration failed: ' . $e->getMessage()]);
}
?>