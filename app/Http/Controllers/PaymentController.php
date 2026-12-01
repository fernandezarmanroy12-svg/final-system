<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PaymentController extends Controller
{
    public function index(Request $request)
    {
        $userId = session('user_id');
        $role = session('role');

        if (! $userId) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        if ($role === 'admin') {
            $filterUserId = $request->query('user_id');
            $query = DB::table('payments as p')
                ->join('users as u', 'p.user_id', '=', 'u.id')
                ->select('p.*', 'u.first_name', 'u.last_name', 'u.member_id')
                ->orderBy('p.payment_date', 'DESC');

            if ($filterUserId) {
                $query->where('p.user_id', $filterUserId);
            }

            return response()->json($query->get()->map(
                fn (object $payment): object => $this->withReceiptUrl($payment)
            ));
        } else {
            $payments = Payment::where('user_id', $userId)
                ->orderBy('payment_date', 'DESC')
                ->get()
                ->map(fn (Payment $payment): Payment => $this->withReceiptUrl($payment));

            return response()->json($payments);
        }
    }

    private function withReceiptUrl(object $payment): object
    {
        if (! empty($payment->receipt_path)) {
            $payment->receipt_path = route('api.view_document', [
                'file' => basename($payment->receipt_path),
                'user_id' => $payment->user_id,
                'type' => 'payment_receipt',
            ]);
        }

        return $payment;
    }

    public function analytics(Request $request)
    {
        if (session('role') !== 'admin') {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $feeSetting = Setting::where('setting_key', 'monthly_fee')->first();
        $monthlyFee = $feeSetting ? floatval($feeSetting->setting_value) : 375.00;

        $totalPaymentsCount = Payment::count();
        $paidCount = Payment::whereIn('status', ['paid', 'verified'])->count();
        $pendingCount = Payment::whereIn('status', ['pending', 'processing'])->count();
        $failedCancelledCount = Payment::whereIn('status', ['failed', 'cancelled', 'refunded', 'rejected'])->count();

        $totalAmountCollected = (float) Payment::whereIn('status', ['paid', 'verified'])->sum('amount');
        $pendingAmount = (float) Payment::whereIn('status', ['pending', 'processing'])->sum('amount');

        // Calculate expected revenue & overdue count across active members
        $activeMembers = User::where('role', 'member')->get();
        $expectedRevenue = 0;
        $overdueCount = 0;
        $outstandingBalance = 0;

        $currentMonth = date('Y-m');

        foreach ($activeMembers as $m) {
            $startDate = $m->insurance_avail_date ?: $m->membership_date;
            $start = new \DateTime($startDate ?: date('Y-m-d'));
            $start->modify('first day of this month');
            $now = new \DateTime;
            $now->modify('first day of this month');

            $end = clone $now;
            if ($start > $end) {
                $end = clone $start;
            }

            $userMonthsCount = 0;
            $iter = clone $start;
            while ($iter <= $end) {
                $userMonthsCount++;
                $iter->modify('+1 month');
            }

            $memberExpected = ($userMonthsCount * $monthlyFee) + floatval($m->entry_amount ?? 0);
            $memberPaid = (float) Payment::where('user_id', $m->id)->whereIn('status', ['paid', 'verified'])->sum('amount');
            $memberBalance = max(0, $memberExpected - $memberPaid);

            $expectedRevenue += $memberExpected;
            $outstandingBalance += $memberBalance;

            if ($memberBalance > 0) {
                $overdueCount++;
            }
        }

        return response()->json([
            'totalPayments' => $totalPaymentsCount,
            'paidCount' => $paidCount,
            'pendingCount' => $pendingCount,
            'overdueCount' => $overdueCount,
            'failedCancelledCount' => $failedCancelledCount,
            'totalAmountCollected' => $totalAmountCollected,
            'pendingAmount' => $pendingAmount,
            'expectedRevenue' => $expectedRevenue,
            'outstandingBalance' => $outstandingBalance,
        ]);
    }

    public function paymentSettings(Request $request)
    {
        if (session('role') !== 'admin') {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $feeSetting = Setting::where('setting_key', 'monthly_fee')->first();
        $monthlyFee = $feeSetting ? $feeSetting->setting_value : 375;

        if (
            ! is_numeric($monthlyFee)
            || round((float) $monthlyFee, 2) <= 0
            || (float) $monthlyFee > 99999999.99
        ) {
            return response()->json(['error' => 'The configured monthly fee is invalid.'], 500);
        }

        return response()->json(['monthly_fee' => round((float) $monthlyFee, 2)]);
    }

    public function monitoring(Request $request)
    {
        if (session('role') !== 'admin') {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $search = trim($request->query('search', ''));
        $statusFilter = $request->query('status', 'all');
        $methodFilter = $request->query('method', 'all');
        $fromDate = $request->query('from_date');
        $toDate = $request->query('to_date');

        $feeSetting = Setting::where('setting_key', 'monthly_fee')->first();
        $monthlyFee = $feeSetting ? floatval($feeSetting->setting_value) : 375.00;

        $query = User::where('role', 'member');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('first_name', 'LIKE', "%{$search}%")
                    ->orWhere('last_name', 'LIKE', "%{$search}%")
                    ->orWhere('member_id', 'LIKE', "%{$search}%")
                    ->orWhere('username', 'LIKE', "%{$search}%");
            });
        }

        $users = $query->get();
        $monitoringList = [];

        foreach ($users as $user) {
            $startDate = $user->insurance_avail_date ?: $user->membership_date;
            $start = new \DateTime($startDate ?: date('Y-m-d'));
            $start->modify('first day of this month');
            $now = new \DateTime;
            $now->modify('first day of this month');

            $end = clone $now;
            if ($start > $end) {
                $end = clone $start;
            }

            $userMonthsCount = 0;
            $iter = clone $start;
            while ($iter <= $end) {
                $userMonthsCount++;
                $iter->modify('+1 month');
            }

            $totalDue = ($userMonthsCount * $monthlyFee) + floatval($user->entry_amount ?? 0);
            $totalPaid = (float) Payment::where('user_id', $user->id)->whereIn('status', ['paid', 'verified'])->sum('amount');
            $balance = max(0, $totalDue - $totalPaid);

            $lastPayment = Payment::where('user_id', $user->id)->orderBy('payment_date', 'DESC')->first();

            // Calculate Status
            if ($balance <= 0) {
                $calculatedStatus = 'Paid';
            } elseif ($totalPaid > 0) {
                $calculatedStatus = 'Partial';
            } elseif ($lastPayment && in_array($lastPayment->status, ['pending', 'processing'])) {
                $calculatedStatus = ucfirst($lastPayment->status);
            } else {
                $calculatedStatus = 'Overdue';
            }

            if ($statusFilter !== 'all' && strtolower($calculatedStatus) !== strtolower($statusFilter)) {
                continue;
            }

            if ($methodFilter !== 'all' && $lastPayment && strtolower($lastPayment->payment_method) !== strtolower($methodFilter)) {
                continue;
            }

            if ($fromDate && $lastPayment && $lastPayment->payment_date < $fromDate) {
                continue;
            }

            if ($toDate && $lastPayment && $lastPayment->payment_date > $toDate) {
                continue;
            }

            $nextDueDate = date('Y-m-05', strtotime('+1 month'));

            $monitoringList[] = [
                'user_id' => $user->id,
                'member_id' => $user->member_id ?: 'MEM-'.str_pad($user->id, 5, '0', STR_PAD_LEFT),
                'name' => $user->first_name.' '.$user->last_name,
                'plan_service' => 'Monthly Plan (₱'.number_format($monthlyFee, 2).'/mo)',
                'payment_id' => $lastPayment ? ($lastPayment->payment_id_code ?: 'PAY-'.str_pad($lastPayment->id, 3, '0', STR_PAD_LEFT)) : 'N/A',
                'total_due' => $totalDue,
                'paid' => $totalPaid,
                'balance' => $balance,
                'due_date' => $lastPayment && $lastPayment->due_date ? $lastPayment->due_date : $nextDueDate,
                'payment_date' => $lastPayment ? $lastPayment->payment_date : '—',
                'method' => $lastPayment ? strtoupper($lastPayment->payment_method) : '—',
                'method_details' => $lastPayment ? $lastPayment->payment_method_details : null,
                'status' => $calculatedStatus,
                'last_payment' => $lastPayment,
            ];
        }

        return response()->json($monitoringList);
    }

    public function userProfile(Request $request)
    {
        if (session('role') !== 'admin') {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $userId = $request->query('user_id');
        $user = User::find($userId);

        if (! $user) {
            return response()->json(['error' => 'User not found'], 404);
        }

        $feeSetting = Setting::where('setting_key', 'monthly_fee')->first();
        $monthlyFee = $feeSetting ? floatval($feeSetting->setting_value) : 375.00;

        $startDate = $user->insurance_avail_date ?: $user->membership_date;
        $start = new \DateTime($startDate ?: date('Y-m-d'));
        $start->modify('first day of this month');
        $now = new \DateTime;
        $now->modify('first day of this month');

        $end = clone $now;
        if ($start > $end) {
            $end = clone $start;
        }

        $userMonthsCount = 0;
        $iter = clone $start;
        while ($iter <= $end) {
            $userMonthsCount++;
            $iter->modify('+1 month');
        }

        $accountBalance = ($userMonthsCount * $monthlyFee) + floatval($user->entry_amount ?? 0);
        $totalPaid = (float) Payment::where('user_id', $userId)->whereIn('status', ['paid', 'verified'])->sum('amount');
        $outstanding = max(0, $accountBalance - $totalPaid);

        $paymentsHistory = Payment::where('user_id', $userId)
            ->orderBy('payment_date', 'DESC')
            ->get()
            ->map(fn (Payment $payment): Payment => $this->withReceiptUrl($payment));
        require_once base_path('security.php');

        $auditLogs = AuditLog::where('user_id', $userId)
            ->where('event_type', 'LIKE', '%payment%')
            ->orderBy('created_at', 'DESC')
            ->get();

        return response()->json([
            'user' => [
                'id' => $user->id,
                'member_id' => $user->member_id,
                'name' => $user->first_name.' '.$user->last_name,
                'gmail' => $user->gmail,
                'contact' => \decryptField($user->contact ?: $user->cellphone),
                'status' => $user->status,
                'membership_date' => $user->membership_date,
            ],
            'account_balance' => $accountBalance,
            'total_paid' => $totalPaid,
            'outstanding' => $outstanding,
            'payments_history' => $paymentsHistory,
            'audit_logs' => $auditLogs,
        ]);
    }

    public function record(Request $request)
    {
        $userId = session('user_id');
        $role = session('role');

        if (! $userId) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        if (! in_array($role, ['admin', 'member'], true)) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        if ($role === 'member') {
            return response()->json([
                'success' => false,
                'message' => 'Online GCash and bank payments are paused until a payment provider can verify transactions directly. Please pay in person; authorized staff can record confirmed cash payments.',
            ], 503);
        }

        if ($request->hasFile('receipt')) {
            $data = $request->all();
        } else {
            $data = $request->json()->all() ?: $request->all();
        }

        $amountInput = $data['amount'] ?? 375.00;
        $paymentMethodInput = $data['paymentMethod'] ?? $data['payment_method'] ?? 'cash';
        $paymentMethodDetailsInput = $data['paymentMethodDetails'] ?? $data['payment_method_details'] ?? '';
        $paymentModeInput = $data['paymentMode'] ?? $data['payment_mode'] ?? 'face_to_face';
        $monthCovered = $data['monthCovered'] ?? $data['month_covered'] ?? date('Y-m');
        $monthFrom = $data['monthFrom'] ?? $data['month_from'] ?? null;
        $monthTo = $data['monthTo'] ?? $data['month_to'] ?? null;
        $isMonthRange = array_key_exists('monthFrom', $data)
            || array_key_exists('month_from', $data)
            || array_key_exists('monthTo', $data)
            || array_key_exists('month_to', $data);
        $dueDate = $data['dueDate'] ?? $data['due_date'] ?? date('Y-m-05');
        $referenceInput = $data['referenceNo'] ?? $data['reference_no'] ?? '';
        $notes = $data['notes'] ?? '';
        $targetUserId = $data['userId'] ?? $data['user_id'] ?? $userId;
        $customStatus = $data['status'] ?? null;
        $parsedDueDate = is_string($dueDate)
            ? \DateTime::createFromFormat('!Y-m-d', $dueDate)
            : false;

        if (
            ! is_numeric($amountInput)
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
            || ! $parsedDueDate
            || $parsedDueDate->format('Y-m-d') !== $dueDate
            || ! is_string($referenceInput)
            || ! is_string($notes)
            || strlen($referenceInput) > 100
            || strlen($notes) > 500
            || ($role === 'admin' && $customStatus !== null && ! in_array($customStatus, ['paid', 'pending'], true))
        ) {
            return response()->json(['success' => false, 'message' => 'Invalid payment details.'], 422);
        }

        $amount = (float) $amountInput;
        $paymentMethod = strtolower($paymentMethodInput);
        $paymentMode = strtolower($paymentModeInput);
        $paymentMethodDetails = $paymentMethod === 'other' ? trim($paymentMethodDetailsInput) : null;
        $referenceNo = strtoupper(trim($referenceInput));
        $referenceNo = $referenceNo === '' ? null : $referenceNo;

        if (
            ! in_array($paymentMethod, ['cash', 'other'], true)
            || $paymentMode !== 'face_to_face'
            || ($paymentMethod === 'other' && $paymentMethodDetails === '')
        ) {
            return response()->json([
                'success' => false,
                'message' => $paymentMethod === 'other' && $paymentMethodDetails === ''
                    ? 'A description is required for an other in-office payment method.'
                    : 'Only confirmed in-person cash or described in-office payments can be recorded until online payment verification is integrated.',
            ], 422);
        }

        if (! filter_var($targetUserId, FILTER_VALIDATE_INT) || ! User::where('id', $targetUserId)->where('role', 'member')->exists()) {
            return response()->json(['success' => false, 'message' => 'A valid member is required for this payment.'], 422);
        }

        if ($isMonthRange) {
            $feeSetting = Setting::where('setting_key', 'monthly_fee')->first();
            $monthlyFee = $feeSetting ? $feeSetting->setting_value : 375;

            if (
                ! is_numeric($monthlyFee)
                || round((float) $monthlyFee, 2) <= 0
                || (float) $monthlyFee > 99999999.99
            ) {
                return response()->json(['success' => false, 'message' => 'The configured monthly fee is invalid.'], 500);
            }

            return $this->recordMonthRange(
                $request,
                (int) $targetUserId,
                $monthFrom,
                $monthTo,
                round((float) $monthlyFee, 2),
                $paymentMethod,
                $paymentMethodDetails,
                $customStatus ?: 'paid',
                $notes,
                (int) $userId
            );
        }

        $referenceNo = null;

        $existingPayment = Payment::where('user_id', $targetUserId)
            ->where('month_covered', $monthCovered)
            ->first();

        if ($existingPayment) {
            $message = $existingPayment->status === 'pending'
                ? 'A payment for '.$monthCovered.' is already pending verification.'
                : 'A payment record for '.$monthCovered.' already exists. Contact the office if it was rejected or recorded incorrectly.';

            return response()->json(['success' => false, 'message' => $message], 409);
        }

        $receiptPath = $this->storePaymentReceipt($request);

        $nextNum = Payment::max('id') + 1;
        $paymentIdCode = 'PAY-'.str_pad($nextNum, 3, '0', STR_PAD_LEFT);

        $recordedBy = ($role === 'admin') ? $userId : null;
        $status = $customStatus ?: (($role === 'admin') ? 'paid' : 'pending');

        try {
            $payment = Payment::create([
                'payment_id_code' => $paymentIdCode,
                'user_id' => $targetUserId,
                'amount' => $amount,
                'payment_method' => $paymentMethod,
                'payment_method_details' => $paymentMethodDetails,
                'payment_mode' => $paymentMode,
                'payment_date' => date('Y-m-d'),
                'due_date' => $dueDate,
                'month_covered' => $monthCovered,
                'reference_no' => $referenceNo,
                'receipt_path' => $receiptPath,
                'status' => $status,
                'recorded_by' => $recordedBy,
                'notes' => $notes,
            ]);
        } catch (QueryException $exception) {
            $this->removePaymentReceipt($receiptPath);

            if (Payment::where('user_id', $targetUserId)->where('month_covered', $monthCovered)->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'A payment record for '.$monthCovered.' already exists.',
                ], 409);
            }

            throw $exception;
        }

        $targetUser = User::find($targetUserId);
        $username = session('username') ?? 'Admin';
        AuditLog::logEvent(
            'payment_created',
            'Payment '.$paymentIdCode.' (₱'.number_format($amount, 2).') recorded for member ID '.($targetUser ? $targetUser->member_id : $targetUserId),
            $targetUserId,
            $username,
            null,
            [
                'payment_id' => $payment->id,
                'amount' => $payment->amount,
                'payment_method' => $payment->payment_method,
                'payment_method_details' => $payment->payment_method_details,
                'payment_mode' => $payment->payment_mode,
                'month_covered' => $payment->month_covered,
                'status' => $payment->status,
            ],
            'payments:'.$payment->id
        );

        $msg = ($status === 'pending')
            ? 'Cash payment recorded as pending verification.'
            : 'Payment recorded successfully ('.$paymentIdCode.').';

        return response()->json(['success' => true, 'message' => $msg, 'payment' => $payment]);
    }

    private function recordMonthRange(
        Request $request,
        int $targetUserId,
        string $monthFrom,
        string $monthTo,
        float $monthlyFee,
        string $paymentMethod,
        ?string $paymentMethodDetails,
        string $status,
        string $notes,
        int $recordedBy
    ) {
        $receiptPath = $this->storePaymentReceipt($request);
        $keepReceipt = false;

        try {
            $result = DB::transaction(function () use (
                $targetUserId,
                $monthFrom,
                $monthTo,
                $monthlyFee,
                $paymentMethod,
                $paymentMethodDetails,
                $status,
                $notes,
                $recordedBy,
                $receiptPath
            ): array {
                User::query()->whereKey($targetUserId)->lockForUpdate()->firstOrFail();

                $existingMonths = Payment::query()
                    ->where('user_id', $targetUserId)
                    ->whereBetween('month_covered', [$monthFrom, $monthTo])
                    ->lockForUpdate()
                    ->pluck('month_covered')
                    ->all();
                $existingMonthLookup = array_fill_keys($existingMonths, true);
                $totalMonths = $this->countMonthsBetween($monthFrom, $monthTo);
                $newMonthCount = $totalMonths - count($existingMonths);

                if ($newMonthCount === 0) {
                    $skippedRanges = [];
                    foreach ($this->monthsBetween($monthFrom, $monthTo) as $month) {
                        $this->appendMonthRange($skippedRanges, $month);
                    }

                    return [
                        'recorded_count' => 0,
                        'recorded_ranges' => [],
                        'skipped_count' => $totalMonths,
                        'skipped_ranges' => $skippedRanges,
                    ];
                }

                $nextPaymentNumber = (int) Payment::max('id') + 1;
                $batchToken = $newMonthCount > 1 ? strtoupper(bin2hex(random_bytes(4))) : null;
                $paymentNumber = 0;
                $recordedCount = 0;
                $skippedCount = 0;
                $recordedRanges = [];
                $skippedRanges = [];
                $rows = [];

                foreach ($this->monthsBetween($monthFrom, $monthTo) as $month) {
                    if (isset($existingMonthLookup[$month])) {
                        $skippedCount++;
                        $this->appendMonthRange($skippedRanges, $month);

                        continue;
                    }

                    $paymentNumber++;
                    $recordedCount++;
                    $this->appendMonthRange($recordedRanges, $month);
                    $paymentIdCode = $batchToken === null
                        ? 'PAY-'.str_pad((string) $nextPaymentNumber, 3, '0', STR_PAD_LEFT)
                        : 'PAY-BATCH-'.$batchToken.'-'.str_pad((string) $paymentNumber, 5, '0', STR_PAD_LEFT);
                    $rows[] = [
                        'payment_id_code' => $paymentIdCode,
                        'user_id' => $targetUserId,
                        'amount' => $monthlyFee,
                        'payment_method' => $paymentMethod,
                        'payment_method_details' => $paymentMethodDetails,
                        'payment_mode' => 'face_to_face',
                        'payment_date' => date('Y-m-d'),
                        'due_date' => $month.'-05',
                        'month_covered' => $month,
                        'reference_no' => null,
                        'receipt_path' => $receiptPath,
                        'status' => $status,
                        'recorded_by' => $recordedBy,
                        'notes' => $notes,
                    ];

                    if (count($rows) === 100) {
                        DB::table('payments')->insert($rows);
                        $rows = [];
                    }
                }

                if ($rows !== []) {
                    DB::table('payments')->insert($rows);
                }

                return [
                    'recorded_count' => $recordedCount,
                    'recorded_ranges' => $recordedRanges,
                    'skipped_count' => $skippedCount,
                    'skipped_ranges' => $skippedRanges,
                ];
            });
            $keepReceipt = $result['recorded_count'] > 0;
        } catch (QueryException $exception) {
            $message = $exception->getMessage();
            if (
                str_contains($message, 'payments_user_id_month_covered_unique')
                || str_contains($message, 'payments.user_id, payments.month_covered')
            ) {
                return response()->json([
                    'success' => false,
                    'message' => 'A payment was recorded for one of the selected months while this request was processing. Review the member payment history and try again.',
                ], 409);
            }

            throw $exception;
        } finally {
            if (! $keepReceipt) {
                $this->removePaymentReceipt($receiptPath);
            }
        }

        if ($result['recorded_count'] === 0) {
            return response()->json([
                'success' => false,
                'message' => 'Every selected month already has a payment record. No new payment was recorded.',
                'skippedMonths' => $result['skipped_ranges'],
            ], 409);
        }

        $totalAmount = ((int) round($monthlyFee * 100) * $result['recorded_count']) / 100;
        $recordedMonthDescription = $this->formatMonthRanges($result['recorded_ranges']);
        $skippedMonthDescription = $this->formatMonthRanges($result['skipped_ranges']);
        $message = 'Recorded '.$result['recorded_count'].' month(s) for ₱'.number_format($totalAmount, 2).' ('.$recordedMonthDescription.').';

        if ($result['skipped_count'] > 0) {
            $message .= ' Skipped existing months: '.$skippedMonthDescription.'.';
        }

        $targetUser = User::find($targetUserId);
        AuditLog::logEvent(
            'payment_created',
            'Recorded '.$result['recorded_count'].' monthly payment(s) for member ID '.($targetUser ? $targetUser->member_id : $targetUserId).': '.$recordedMonthDescription,
            $targetUserId,
            session('username') ?? 'Admin',
            null,
            [
                'months_recorded' => $result['recorded_ranges'],
                'months_skipped' => $result['skipped_ranges'],
                'amount_per_month' => $monthlyFee,
                'total_amount' => $totalAmount,
                'payment_method' => $paymentMethod,
                'payment_method_details' => $paymentMethodDetails,
                'payment_mode' => 'face_to_face',
                'status' => $status,
                'recorded_by' => $recordedBy,
            ],
            'payments:'.$targetUserId
        );

        return response()->json([
            'success' => true,
            'message' => $message,
            'monthsRecorded' => $result['recorded_count'],
            'recordedMonths' => $result['recorded_ranges'],
            'monthsSkipped' => $result['skipped_count'],
            'skippedMonths' => $result['skipped_ranges'],
            'totalAmount' => $totalAmount,
        ]);
    }

    private function storePaymentReceipt(Request $request): ?string
    {
        if (! $request->hasFile('receipt')) {
            return null;
        }

        $request->validate([
            'receipt' => ['image', 'mimes:jpeg,png,webp', 'max:5120'],
        ]);

        $file = $request->file('receipt');
        $uploadDir = storage_path('app/private/receipts/');
        if (! is_dir($uploadDir) && ! mkdir($uploadDir, 0700, true) && ! is_dir($uploadDir)) {
            throw new \RuntimeException('Unable to create private receipt storage.');
        }

        $filename = 'receipt_'.bin2hex(random_bytes(16)).'.'.$file->extension();
        $file->move($uploadDir, $filename);

        return 'private/receipts/'.$filename;
    }

    private function removePaymentReceipt(?string $receiptPath): void
    {
        if ($receiptPath === null) {
            return;
        }

        $receiptFile = storage_path('app/'.$receiptPath);
        if (is_file($receiptFile) && ! unlink($receiptFile)) {
            error_log('Could not remove unreferenced payment receipt: '.$receiptFile);
        }
    }

    private function monthsBetween(string $monthFrom, string $monthTo): \Generator
    {
        [$startYear, $startMonth] = array_map('intval', explode('-', $monthFrom));
        [$endYear, $endMonth] = array_map('intval', explode('-', $monthTo));
        $startIndex = ($startYear * 12) + $startMonth - 1;
        $endIndex = ($endYear * 12) + $endMonth - 1;

        for ($monthIndex = $startIndex; $monthIndex <= $endIndex; $monthIndex++) {
            $year = intdiv($monthIndex, 12);
            $month = ($monthIndex % 12) + 1;

            yield sprintf('%04d-%02d', $year, $month);
        }
    }

    private function countMonthsBetween(string $monthFrom, string $monthTo): int
    {
        [$startYear, $startMonth] = array_map('intval', explode('-', $monthFrom));
        [$endYear, $endMonth] = array_map('intval', explode('-', $monthTo));

        return (($endYear * 12) + $endMonth) - (($startYear * 12) + $startMonth) + 1;
    }

    /**
     * @param  array<int, array{from: string, through: string, count: int}>  $ranges
     */
    private function appendMonthRange(array &$ranges, string $month): void
    {
        $lastRangeIndex = array_key_last($ranges);

        if (
            $lastRangeIndex !== null
            && $this->nextMonth($ranges[$lastRangeIndex]['through']) === $month
        ) {
            $ranges[$lastRangeIndex]['through'] = $month;
            $ranges[$lastRangeIndex]['count']++;

            return;
        }

        $ranges[] = ['from' => $month, 'through' => $month, 'count' => 1];
    }

    private function nextMonth(string $month): string
    {
        [$year, $monthNumber] = array_map('intval', explode('-', $month));
        $monthIndex = ($year * 12) + $monthNumber;

        return sprintf('%04d-%02d', intdiv($monthIndex, 12), ($monthIndex % 12) + 1);
    }

    /**
     * @param  array<int, array{from: string, through: string, count: int}>  $ranges
     */
    private function formatMonthRanges(array $ranges): string
    {
        return implode(', ', array_map(
            fn (array $range): string => $range['from'] === $range['through']
                ? $range['from']
                : $range['from'].' through '.$range['through'],
            $ranges
        ));
    }

    public function verify(Request $request)
    {
        $role = session('role');
        if ($role !== 'admin') {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $data = $request->validate([
            'paymentId' => ['required_without:payment_id', 'integer', 'min:1'],
            'payment_id' => ['required_without:paymentId', 'integer', 'min:1'],
            'action' => ['sometimes', 'in:verify,paid,reject'],
            'status' => ['sometimes', 'in:paid,pending'],
        ]);
        $paymentId = $data['paymentId'] ?? $data['payment_id'];
        $action = $data['action'] ?? 'verify';
        $newStatus = $data['status'] ?? null;

        $payment = Payment::find($paymentId);
        if (! $payment) {
            return response()->json(['success' => false, 'message' => 'Payment record not found.'], 404);
        }

        if ($payment->payment_method === 'gcash') {
            return response()->json([
                'success' => false,
                'message' => 'This GCash payment cannot be verified in the system until a provider confirms the transaction directly.',
            ], 409);
        }

        $oldStatus = $payment->status;

        if ($newStatus !== null) {
            if (
                ($newStatus === 'paid' && $oldStatus !== 'pending')
                || ($newStatus === 'pending' && ! in_array($oldStatus, ['pending', 'rejected'], true))
            ) {
                return response()->json([
                    'success' => false,
                    'message' => 'Only pending payments can be confirmed; only rejected payments can be reopened.',
                ], 409);
            }

            $payment->status = strtolower($newStatus);
            $payment->save();
            $msg = 'Payment status updated to '.ucfirst($payment->status).'.';
        } elseif (in_array($action, ['verify', 'paid'], true)) {
            if ($oldStatus !== 'pending') {
                return response()->json(['success' => false, 'message' => 'Only pending payments can be confirmed.'], 409);
            }

            $payment->status = 'paid';
            $payment->save();
            $msg = 'Payment verified and marked as paid.';
        } else {
            if ($oldStatus !== 'pending') {
                return response()->json([
                    'success' => false,
                    'message' => 'Only pending payments can be rejected.',
                ], 409);
            }

            $payment->status = 'rejected';
            $payment->save();
            $msg = 'Payment rejected. The record was retained for audit history.';
        }

        $username = session('username') ?? 'Admin';
        AuditLog::logEvent(
            'payment_updated',
            'Payment #'.$payment->id.' updated from '.$oldStatus.' to '.$payment->status.' by admin',
            (int) $payment->user_id,
            $username,
            ['status' => $oldStatus],
            ['status' => $payment->status],
            'payments:'.$payment->id
        );

        return response()->json(['success' => true, 'message' => $msg]);
    }

    public function sendReminder(Request $request)
    {
        if (session('role') !== 'admin') {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $data = $request->json()->all();
        $userId = $data['userId'] ?? $data['user_id'] ?? 0;

        $user = User::find($userId);
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'User not found.'], 404);
        }

        $username = session('username') ?? 'Admin';
        AuditLog::logEvent('payment_reminder_sent', 'Payment reminder sent to member '.$user->member_id.' ('.$user->first_name.' '.$user->last_name.')', $user->id, $username);

        return response()->json([
            'success' => true,
            'message' => 'Payment reminder notification successfully dispatched to '.$user->first_name.' '.$user->last_name.'!',
        ]);
    }

    public function export(Request $request)
    {
        if (session('role') !== 'admin') {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $payments = DB::table('payments as p')
            ->join('users as u', 'p.user_id', '=', 'u.id')
            ->select('p.payment_id_code', 'u.member_id', 'u.first_name', 'u.last_name', 'p.amount', 'p.month_covered', 'p.payment_date', 'p.due_date', 'p.payment_method', 'p.payment_method_details', 'p.status', 'p.reference_no', 'p.notes')
            ->orderBy('p.payment_date', 'DESC')
            ->get();

        $escapeCsv = static fn (mixed $value): string => '"'.str_replace('"', '""', (string) ($value ?? '')).'"';
        $csvData = implode(',', array_map($escapeCsv, [
            'Payment ID',
            'Member ID',
            'User Name',
            'Amount',
            'Month Covered',
            'Payment Date',
            'Due Date',
            'Method',
            'Status',
            'Reference No',
            'Notes',
        ]))."\n";
        foreach ($payments as $p) {
            $method = strtoupper($p->payment_method);
            if ($p->payment_method === 'other' && $p->payment_method_details) {
                $method .= ' — '.$p->payment_method_details;
            }

            $csvData .= implode(',', array_map($escapeCsv, [
                $p->payment_id_code,
                $p->member_id,
                $p->first_name.' '.$p->last_name,
                $p->amount,
                $p->month_covered,
                $p->payment_date,
                $p->due_date,
                $method,
                $p->status,
                $p->reference_no,
                $p->notes,
            ]))."\n";
        }

        return response($csvData, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="payment_collection_report_'.date('Y-m-d').'.csv"',
        ]);
    }

    public function status(Request $request)
    {
        $userId = session('user_id');
        $role = session('role');

        if (! $userId) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $targetUserId = $request->query('user_id', $userId);
        if ($role !== 'admin') {
            $targetUserId = $userId;
        }

        $user = User::select('membership_date', 'insurance_avail_date', 'status', 'entry_amount')
            ->where('id', $targetUserId)
            ->first();

        if (! $user) {
            return response()->json(['error' => 'User not found'], 404);
        }

        $startDate = $user->insurance_avail_date ?: $user->membership_date;
        $currentMonth = date('Y-m');

        $start = new \DateTime($startDate ?: date('Y-m-d'));
        $start->modify('first day of this month');
        $now = new \DateTime;
        $now->modify('first day of this month');

        $end = clone $now;
        if ($start > $end) {
            $end = clone $start;
        }

        $maxMonth = Payment::where('user_id', $targetUserId)->max('month_covered');
        if ($maxMonth) {
            $maxPaymentMonth = new \DateTime($maxMonth.'-01');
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

        $paidPayments = Payment::where('user_id', $targetUserId)
            ->whereIn('status', ['paid', 'verified'])
            ->get();
        $paidMonths = [];
        foreach ($paidPayments as $p) {
            $paidMonths[$p->month_covered] = $p->status;
        }

        $pendingMonths = Payment::where('user_id', $targetUserId)
            ->where('status', 'pending')
            ->pluck('month_covered')
            ->toArray();

        $unpaidMonths = [];
        foreach ($allMonths as $m) {
            if (! isset($paidMonths[$m]) && ! in_array($m, $pendingMonths)) {
                $unpaidMonths[] = $m;
            }
        }

        $isCurrentMonthPaid = isset($paidMonths[$currentMonth]) || in_array($currentMonth, $pendingMonths);
        $totalPaid = count($paidMonths);
        $totalDue = count($allMonths);
        $totalUnpaid = count($unpaidMonths);

        $feeSetting = Setting::where('setting_key', 'monthly_fee')->first();
        $monthlyFee = $feeSetting ? floatval($feeSetting->setting_value) : 375.00;

        return response()->json([
            'currentMonthPaid' => $isCurrentMonthPaid,
            'currentMonth' => $currentMonth,
            'totalPaid' => $totalPaid,
            'totalDue' => $totalDue,
            'totalUnpaid' => $totalUnpaid,
            'unpaidMonths' => $unpaidMonths,
            'pendingMonths' => $pendingMonths,
            'monthlyFee' => $monthlyFee,
            'startDate' => $startDate,
            'entryAmount' => floatval($user->entry_amount ?? 0),
        ]);
    }

    public function getMemberTracking(Request $request)
    {
        $userId = session('user_id');
        if (! $userId) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $user = User::find($userId);
        if (! $user) {
            return response()->json(['error' => 'User not found'], 404);
        }

        $feeSetting = Setting::where('setting_key', 'monthly_fee')->first();
        $monthlyFee = $feeSetting ? floatval($feeSetting->setting_value) : 375.00;

        $startDate = $user->insurance_avail_date ?: $user->membership_date;
        $start = new \DateTime($startDate ?: date('Y-m-d'));
        $start->modify('first day of this month');
        $now = new \DateTime;
        $now->modify('first day of this month');

        $end = clone $now;
        if ($start > $end) {
            $end = clone $start;
        }

        $userMonthsCount = 0;
        $iter = clone $start;
        while ($iter <= $end) {
            $userMonthsCount++;
            $iter->modify('+1 month');
        }

        $totalExpected = ($userMonthsCount * $monthlyFee) + floatval($user->entry_amount ?? 0);
        $totalPaid = (float) Payment::where('user_id', $userId)->whereIn('status', ['paid', 'verified', 'completed'])->sum('amount');
        $outstandingBalance = max(0, $totalExpected - $totalPaid);

        $lastPayment = Payment::where('user_id', $userId)->orderBy('payment_date', 'DESC')->first();
        $nextDueDate = date('Y-m-05', strtotime('+1 month'));

        $paymentStatus = 'Paid';
        if ($outstandingBalance > 0) {
            $paymentStatus = $outstandingBalance > $monthlyFee ? 'Overdue' : 'Pending';
        }

        $paymentsHistory = Payment::where('user_id', $userId)
            ->orderBy('payment_date', 'DESC')
            ->get()
            ->map(function ($p) use ($user) {
                return [
                    'transaction_id' => $p->payment_id_code ?: 'PAY-'.date('Y', strtotime($p->payment_date ?: 'now')).'-'.str_pad($p->id, 5, '0', STR_PAD_LEFT),
                    'member_id' => $user->member_id ?: 'MEM-'.str_pad($user->id, 5, '0', STR_PAD_LEFT),
                    'amount' => (float) $p->amount,
                    'payment_date' => $p->payment_date,
                    'payment_method' => ucfirst($p->payment_method).(
                        $p->payment_method === 'other' && $p->payment_method_details
                            ? ' — '.$p->payment_method_details
                            : ''
                    ),
                    'reference_no' => $p->reference_no ?: 'REF-'.$p->id,
                    'payment_type' => $p->payment_type ?: 'Monthly Membership',
                    'status' => ucfirst($p->status === 'verified' ? 'Completed' : $p->status),
                    'recorded_by' => $p->recorded_by ?: 'Admin',
                    'remarks' => $p->notes ?: ($p->month_covered ? 'Month of '.$p->month_covered : 'Membership Payment'),
                ];
            });

        $accountNumber = $user->account_number ?: 'ACC-'.str_pad($user->id, 6, '0', STR_PAD_LEFT);

        return response()->json([
            'profile' => [
                'member_id' => $user->member_id ?: 'MEM-'.str_pad($user->id, 5, '0', STR_PAD_LEFT),
                'name' => $user->first_name.' '.$user->last_name,
                'account_number' => $accountNumber,
                'membership_type' => ucfirst($user->membership_type ?: 'Regular'),
                'membership_start' => $user->membership_date ?: date('Y-m-d'),
                'membership_end' => $user->contestability_end ?: date('Y-m-d', strtotime('+1 year')),
                'payment_frequency' => $user->payment_frequency ?: 'Monthly',
                'current_balance' => $outstandingBalance,
                'total_amount_paid' => $totalPaid,
                'outstanding_balance' => $outstandingBalance,
                'next_payment_due_date' => $lastPayment && $lastPayment->due_date ? $lastPayment->due_date : $nextDueDate,
                'payment_status' => $paymentStatus,
            ],
            'history' => $paymentsHistory,
        ]);
    }
}
