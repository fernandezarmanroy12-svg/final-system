<?php

require_once __DIR__.'/../config.php';

if (! isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$data = $_POST;
if ($data === []) {
    $data = json_decode(file_get_contents('php://input'), true);
}
$data = is_array($data) ? $data : [];
$role = $_SESSION['role'];

if ($role === 'member') {
    http_response_code(503);
    echo json_encode([
        'success' => false,
        'message' => 'Online GCash and bank payments are paused until a payment provider can verify transactions directly. Please pay in person; authorized staff can record confirmed cash payments.',
    ]);
    exit;
}

$targetUserId = $data['userId'] ?? $_SESSION['user_id'];
$amountInput = $data['amount'] ?? 200.00;
$paymentMethodInput = $data['paymentMethod'] ?? $data['payment_method'] ?? 'cash';
$paymentMethodDetailsInput = $data['paymentMethodDetails'] ?? $data['payment_method_details'] ?? '';
$paymentModeInput = $data['paymentMode'] ?? $data['payment_mode'] ?? 'face_to_face';
$monthCovered = $data['monthCovered'] ?? date('Y-m');
$monthFrom = $data['monthFrom'] ?? $data['month_from'] ?? null;
$monthTo = $data['monthTo'] ?? $data['month_to'] ?? null;
$isMonthRange = array_key_exists('monthFrom', $data)
    || array_key_exists('month_from', $data)
    || array_key_exists('monthTo', $data)
    || array_key_exists('month_to', $data);
$referenceNo = $data['referenceNo'] ?? $data['reference_no'] ?? '';
$notes = $data['notes'] ?? '';
$status = $data['status'] ?? 'paid';

if (
    ! in_array($role, ['admin', 'member'], true)
    || ! is_numeric($amountInput)
    || (float) $amountInput <= 0
    || ! is_string($paymentMethodInput)
    || ! is_string($paymentMethodDetailsInput)
    || mb_strlen($paymentMethodDetailsInput) > 100
    || ! is_string($paymentModeInput)
    || (! $isMonthRange && (
        ! is_string($monthCovered)
        || ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $monthCovered)
    ))
    || ($isMonthRange && (
        ! is_string($monthFrom)
        || ! is_string($monthTo)
        || ! preg_match('/^[1-9]\d{3}-(0[1-9]|1[0-2])$/', $monthFrom)
        || ! preg_match('/^[1-9]\d{3}-(0[1-9]|1[0-2])$/', $monthTo)
        || $monthFrom > $monthTo
    ))
    || ! is_string($referenceNo)
    || ! is_string($notes)
    || strlen($referenceNo) > 100
    || strlen($notes) > 500
    || ! in_array($status, ['paid', 'pending'], true)
) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Invalid payment details.']);
    exit;
}

$notes = trim($notes);
$amount = (float) $amountInput;
$paymentMethod = strtolower($paymentMethodInput);
$paymentMethodDetails = $paymentMethod === 'other' ? trim($paymentMethodDetailsInput) : null;
$paymentMode = strtolower($paymentModeInput);
$referenceNo = strtoupper(trim($referenceNo));

if (
    ! in_array($paymentMethod, ['cash', 'other'], true)
    || $paymentMode !== 'face_to_face'
    || ($paymentMethod === 'other' && $paymentMethodDetails === '')
) {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => $paymentMethod === 'other' && $paymentMethodDetails === ''
            ? 'A description is required for an other in-office payment method.'
            : 'Only confirmed in-person cash or described in-office payments can be recorded until online payment verification is integrated.',
    ]);
    exit;
}

if ($role === 'admin') {
    $targetUserId = filter_var($targetUserId, FILTER_VALIDATE_INT);
    if ($targetUserId === false || $targetUserId < 1) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'A valid member is required for this payment.']);
        exit;
    }

    $memberCheck = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'member' LIMIT 1");
    $memberCheck->execute([$targetUserId]);
    if (! $memberCheck->fetch()) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'A valid member is required for this payment.']);
        exit;
    }
}

$receiptImageData = null;
$receiptExtension = null;
if (isset($_FILES['receipt']) && $_FILES['receipt']['error'] !== UPLOAD_ERR_NO_FILE) {
    $receiptUpload = $_FILES['receipt'];
    if ($receiptUpload['error'] !== UPLOAD_ERR_OK || $receiptUpload['size'] > 5 * 1024 * 1024) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'The payment receipt must be a valid image no larger than 5 MB.']);
        exit;
    }

    $receiptImageData = file_get_contents($receiptUpload['tmp_name']);
    if (! is_string($receiptImageData)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Could not read the uploaded payment receipt.']);
        exit;
    }

    $receiptInspection = inspectImageBinary($receiptImageData);
    if (! $receiptInspection['valid'] || ! in_array($receiptInspection['extension'], ['jpg', 'jpeg', 'png', 'webp'], true)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'The payment receipt must be a JPEG, PNG, or WebP image.']);
        exit;
    }

    $receiptExtension = $receiptInspection['extension'];
}

$receiptPath = null;
$receiptTargetPath = null;
$storeReceipt = static function () use ($receiptImageData, $receiptExtension, &$receiptPath, &$receiptTargetPath): ?string {
    if ($receiptImageData === null || $receiptExtension === null) {
        return null;
    }

    $uploadDir = __DIR__.'/../storage/app/private/receipts/';
    if (! is_dir($uploadDir) && ! mkdir($uploadDir, 0700, true) && ! is_dir($uploadDir)) {
        throw new RuntimeException('Unable to create private payment receipt storage.');
    }

    $filename = 'receipt_'.bin2hex(random_bytes(16)).'.'.$receiptExtension;
    $receiptTargetPath = $uploadDir.$filename;
    if (file_put_contents($receiptTargetPath, $receiptImageData, LOCK_EX) === false) {
        throw new RuntimeException('Unable to save the uploaded payment receipt.');
    }

    $receiptPath = 'private/receipts/'.$filename;

    return $receiptPath;
};
$removeReceipt = static function () use (&$receiptTargetPath): void {
    if ($receiptTargetPath !== null && is_file($receiptTargetPath) && ! unlink($receiptTargetPath)) {
        error_log('Could not remove unreferenced payment receipt: '.$receiptTargetPath);
    }
};

$referenceNo = null;

if ($isMonthRange) {
    $feeStmt = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = ? LIMIT 1');
    $feeStmt->execute(['monthly_fee']);
    $monthlyFeeInput = $feeStmt->fetchColumn();
    $monthlyFeeInput = $monthlyFeeInput === false ? 375 : $monthlyFeeInput;

    if (! is_numeric($monthlyFeeInput) || round((float) $monthlyFeeInput, 2) <= 0 || (float) $monthlyFeeInput > 99999999.99) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'The configured monthly fee is invalid.']);
        exit;
    }

    $monthlyFee = round((float) $monthlyFeeInput, 2);
    [$startYear, $startMonth] = array_map('intval', explode('-', $monthFrom));
    [$endYear, $endMonth] = array_map('intval', explode('-', $monthTo));
    $startMonthIndex = ($startYear * 12) + $startMonth - 1;
    $endMonthIndex = ($endYear * 12) + $endMonth - 1;
    $totalMonths = $endMonthIndex - $startMonthIndex + 1;
    $nextMonth = static function (string $month): string {
        [$year, $monthNumber] = array_map('intval', explode('-', $month));
        $monthIndex = ($year * 12) + $monthNumber;

        return sprintf('%04d-%02d', intdiv($monthIndex, 12), ($monthIndex % 12) + 1);
    };
    $appendMonthRange = static function (array &$ranges, string $month) use ($nextMonth): void {
        $lastRangeIndex = array_key_last($ranges);
        if ($lastRangeIndex !== null && $nextMonth($ranges[$lastRangeIndex]['through']) === $month) {
            $ranges[$lastRangeIndex]['through'] = $month;
            $ranges[$lastRangeIndex]['count']++;

            return;
        }

        $ranges[] = ['from' => $month, 'through' => $month, 'count' => 1];
    };
    $formatMonthRanges = static fn (array $ranges): string => implode(', ', array_map(
        static fn (array $range): string => $range['from'] === $range['through']
            ? $range['from']
            : $range['from'].' through '.$range['through'],
        $ranges
    ));
    $insertRows = static function (array $rows) use ($pdo): void {
        if ($rows === []) {
            return;
        }

        $columns = [
            'payment_id_code',
            'user_id',
            'amount',
            'payment_method',
            'payment_method_details',
            'payment_mode',
            'reference_no',
            'payment_date',
            'due_date',
            'month_covered',
            'status',
            'recorded_by',
            'notes',
            'receipt_path',
        ];
        $rowPlaceholder = '('.implode(',', array_fill(0, count($columns), '?')).')';
        $placeholders = implode(',', array_fill(0, count($rows), $rowPlaceholder));
        $values = [];
        foreach ($rows as $row) {
            array_push($values, ...$row);
        }

        $stmt = $pdo->prepare('INSERT INTO payments ('.implode(',', $columns).') VALUES '.$placeholders);
        $stmt->execute($values);
    };

    $recordedBy = (int) $_SESSION['user_id'];
    $batchToken = strtoupper(bin2hex(random_bytes(4)));
    $recordedRanges = [];
    $skippedRanges = [];
    $recordedCount = 0;
    $skippedCount = 0;
    $duplicateConflict = false;
    $storageError = null;
    $keepReceipt = false;

    try {
        $pdo->beginTransaction();
        $memberLock = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'member' FOR UPDATE");
        $memberLock->execute([$targetUserId]);
        if (! $memberLock->fetchColumn()) {
            throw new RuntimeException('The selected member no longer exists.');
        }

        $existingStmt = $pdo->prepare('SELECT month_covered FROM payments WHERE user_id = ? AND month_covered BETWEEN ? AND ? FOR UPDATE');
        $existingStmt->execute([$targetUserId, $monthFrom, $monthTo]);
        $existingMonths = $existingStmt->fetchAll(PDO::FETCH_COLUMN);
        $existingMonthLookup = array_fill_keys($existingMonths, true);
        $newMonthCount = $totalMonths - count($existingMonths);

        if ($newMonthCount < 0) {
            throw new RuntimeException('The selected member has duplicate payment records for a month.');
        }

        if ($newMonthCount === 0) {
            for ($monthIndex = $startMonthIndex; $monthIndex <= $endMonthIndex; $monthIndex++) {
                $year = intdiv($monthIndex, 12);
                $monthNumber = ($monthIndex % 12) + 1;
                $appendMonthRange($skippedRanges, sprintf('%04d-%02d', $year, $monthNumber));
            }
            $skippedCount = $totalMonths;
        } else {
            $storeReceipt();
            $paymentDate = date('Y-m-d');
            $paymentNumber = 0;
            $rows = [];

            for ($monthIndex = $startMonthIndex; $monthIndex <= $endMonthIndex; $monthIndex++) {
                $year = intdiv($monthIndex, 12);
                $monthNumber = ($monthIndex % 12) + 1;
                $month = sprintf('%04d-%02d', $year, $monthNumber);

                if (isset($existingMonthLookup[$month])) {
                    $skippedCount++;
                    $appendMonthRange($skippedRanges, $month);

                    continue;
                }

                $paymentNumber++;
                $recordedCount++;
                $appendMonthRange($recordedRanges, $month);
                $paymentCode = $newMonthCount === 1
                    ? 'PAY-'.date('ymd').'-'.strtoupper(bin2hex(random_bytes(3)))
                    : 'PAY-'.date('ymd').'-'.$batchToken.'-'.str_pad((string) $paymentNumber, 5, '0', STR_PAD_LEFT);
                $rows[] = [
                    $paymentCode,
                    $targetUserId,
                    $monthlyFee,
                    $paymentMethod,
                    $paymentMethodDetails,
                    'face_to_face',
                    null,
                    $paymentDate,
                    $month.'-05',
                    $month,
                    $status,
                    $recordedBy,
                    $notes,
                    $receiptPath,
                ];

                if (count($rows) === 100) {
                    $insertRows($rows);
                    $rows = [];
                }
            }

            $insertRows($rows);
        }

        $pdo->commit();
        $keepReceipt = $recordedCount > 0;
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        if ($exception->getCode() === '23000') {
            $duplicateConflict = true;
        } else {
            throw $exception;
        }
    } catch (RuntimeException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $storageError = $exception->getMessage();
    } finally {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if (! $keepReceipt) {
            $removeReceipt();
        }
    }

    if ($storageError !== null) {
        error_log('Payment range recording failed: '.$storageError);
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'The payment range could not be recorded. No partial payments were saved.']);
        exit;
    }

    if ($duplicateConflict) {
        http_response_code(409);
        echo json_encode([
            'success' => false,
            'message' => 'A payment was recorded for one of the selected months while this request was processing. Review the member payment history and try again.',
        ]);
        exit;
    }

    if ($recordedCount === 0) {
        http_response_code(409);
        echo json_encode([
            'success' => false,
            'message' => 'Every selected month already has a payment record. No new payment was recorded.',
            'skippedMonths' => $skippedRanges,
        ]);
        exit;
    }

    $totalAmount = ((int) round($monthlyFee * 100) * $recordedCount) / 100;
    $recordedDescription = $formatMonthRanges($recordedRanges);
    $skippedDescription = $formatMonthRanges($skippedRanges);
    $message = 'Recorded '.$recordedCount.' month(s) for ₱'.number_format($totalAmount, 2).' ('.$recordedDescription.').';
    if ($skippedCount > 0) {
        $message .= ' Skipped existing months: '.$skippedDescription.'.';
    }

    auditLog(
        'PAYMENT_RECORDED',
        'Manager recorded '.$recordedCount.' monthly payment(s) for '.$recordedDescription.'.',
        $targetUserId,
        $_SESSION['username'] ?? 'admin',
        null,
        [
            'months_recorded' => $recordedRanges,
            'months_skipped' => $skippedRanges,
            'amount_per_month' => $monthlyFee,
            'total_amount' => $totalAmount,
            'method' => $paymentMethod,
            'payment_method_details' => $paymentMethodDetails,
            'payment_mode' => 'face_to_face',
            'status' => $status,
            'recorded_by' => $recordedBy,
        ],
        'payments:'.$targetUserId,
        'standard'
    );

    echo json_encode([
        'success' => true,
        'message' => $message,
        'monthsRecorded' => $recordedCount,
        'recordedMonths' => $recordedRanges,
        'monthsSkipped' => $skippedCount,
        'skippedMonths' => $skippedRanges,
        'totalAmount' => $totalAmount,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$monthCovered = trim($monthCovered);

// The database unique index is the final safeguard against concurrent duplicate submissions.
$check = $pdo->prepare('SELECT id, status FROM payments WHERE user_id = ? AND month_covered = ? LIMIT 1');
$check->execute([$targetUserId, $monthCovered]);
$existing = $check->fetch();
if ($existing) {
    $statusText = ($existing['status'] === 'pending')
        ? 'is already pending verification'
        : 'already has a payment record';
    http_response_code(409);
    echo json_encode(['success' => false, 'message' => "Payment for {$monthCovered} {$statusText}."]);
    exit;
}

$recordedBy = ($role === 'admin') ? $_SESSION['user_id'] : null;
$paymentCode = 'PAY-'.date('ymd').'-'.strtoupper(bin2hex(random_bytes(3)));

try {
    $storeReceipt();
} catch (RuntimeException $exception) {
    $removeReceipt();
    error_log('Payment receipt storage failed: '.$exception->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'The payment receipt could not be saved.']);
    exit;
}

$stmt = $pdo->prepare('INSERT INTO payments (payment_id_code, user_id, amount, payment_method, payment_method_details, payment_mode, reference_no, payment_date, month_covered, status, recorded_by, notes, receipt_path)
    VALUES (?, ?, ?, ?, ?, ?, ?, CURDATE(), ?, ?, ?, ?, ?)');
try {
    $stmt->execute([$paymentCode, $targetUserId, $amount, $paymentMethod, $paymentMethodDetails, $paymentMode, $referenceNo, $monthCovered, $status, $recordedBy, $notes, $receiptPath]);
} catch (PDOException $exception) {
    $removeReceipt();
    if ($exception->getCode() === '23000') {
        http_response_code(409);
        echo json_encode(['success' => false, 'message' => 'A payment record for this member and month already exists.']);
        exit;
    }

    throw $exception;
}
$newPaymentId = $pdo->lastInsertId();

// Structured Audit Snapshot
$methodDescription = $paymentMethod === 'other'
    ? 'in-office '.$paymentMethodDetails
    : 'confirmed in-person cash';
auditLog(
    'PAYMENT_RECORDED',
    'Admin recorded '.$methodDescription.' payment of ₱'.$amount.' for '.$monthCovered,
    $targetUserId,
    $_SESSION['username'] ?? 'system',
    null,
    [
        'payment_id' => $newPaymentId,
        'payment_code' => $paymentCode,
        'amount' => $amount,
        'method' => $paymentMethod,
        'payment_method_details' => $paymentMethodDetails,
        'month_covered' => $monthCovered,
        'reference_no' => $referenceNo,
        'status' => $status,
    ],
    "payments:{$newPaymentId}",
    'standard'
);

$msg = ($status === 'pending')
    ? 'Payment recorded as pending verification.'
    : 'Payment recorded successfully.';
echo json_encode([
    'success' => true,
    'message' => $msg,
    'payment_code' => $paymentCode,
]);
