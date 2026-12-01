<?php
require_once '../config.php';
if (!isLoggedIn()) { http_response_code(401); echo json_encode(['error' => 'Unauthorized']); exit; }

$userId = $_GET['user_id'] ?? $_SESSION['user_id'];

// Only admin can check other users
if ($_SESSION['role'] !== 'admin') {
    $userId = $_SESSION['user_id'];
}

// Get user's membership/insurance start date
$stmt = $pdo->prepare("SELECT membership_date, insurance_avail_date, status, entry_amount FROM users WHERE id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    echo json_encode(['error' => 'User not found']);
    exit;
}

$startDate = $user['insurance_avail_date'] ?: $user['membership_date'];
$currentMonth = date('Y-m');

// Calculate all months from start to now or latest payment
$start = new DateTime($startDate);
$start->modify('first day of this month');
$now = new DateTime();
$now->modify('first day of this month');

$end = clone $now;
if ($start > $end) {
    $end = clone $start;
}

// Check if they have future payments
$stmtMax = $pdo->prepare("SELECT MAX(month_covered) as max_month FROM payments WHERE user_id = ?");
$stmtMax->execute([$userId]);
$maxRow = $stmtMax->fetch();
if ($maxRow && $maxRow['max_month']) {
    $maxPaymentMonth = new DateTime($maxRow['max_month'] . '-01');
    if ($maxPaymentMonth > $end) {
        $end = clone $maxPaymentMonth;
    }
}

$allMonths = [];
$iter = clone $start;
while ($iter <= $end) {
    $allMonths[] = $iter->format('Y-m');
    $iter->modify('+1 month');
}

// Get all paid months
$stmt = $pdo->prepare("SELECT month_covered, status FROM payments WHERE user_id = ? AND status IN ('paid', 'verified')");
$stmt->execute([$userId]);
$paidMonths = [];
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $paidMonths[$row['month_covered']] = $row['status'];
}

// Get pending months
$stmt2 = $pdo->prepare("SELECT month_covered FROM payments WHERE user_id = ? AND status = 'pending'");
$stmt2->execute([$userId]);
$pendingMonths = [];
while ($row = $stmt2->fetch(PDO::FETCH_ASSOC)) {
    $pendingMonths[] = $row['month_covered'];
}

// Find unpaid months
$unpaidMonths = [];
foreach ($allMonths as $m) {
    if (!isset($paidMonths[$m]) && !in_array($m, $pendingMonths)) {
        $unpaidMonths[] = $m;
    }
}

$isCurrentMonthPaid = isset($paidMonths[$currentMonth]) || in_array($currentMonth, $pendingMonths);
$totalPaid = count($paidMonths);
$totalDue = count($allMonths);
$totalUnpaid = count($unpaidMonths);

// Get monthly fee from settings
$feeStmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'monthly_fee'");
$feeStmt->execute();
$feeRow = $feeStmt->fetch(PDO::FETCH_ASSOC);
$monthlyFee = $feeRow ? floatval($feeRow['setting_value']) : 375.00;

echo json_encode([
    'currentMonthPaid' => $isCurrentMonthPaid,
    'currentMonth' => $currentMonth,
    'totalPaid' => $totalPaid,
    'totalDue' => $totalDue,
    'totalUnpaid' => $totalUnpaid,
    'unpaidMonths' => $unpaidMonths,
    'pendingMonths' => $pendingMonths,
    'monthlyFee' => $monthlyFee,
    'startDate' => $startDate,
    'entryAmount' => floatval($user['entry_amount'] ?? 0)
]);
?>
