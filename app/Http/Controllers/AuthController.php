<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Beneficiary;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'username' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'max:4096'],
        ]);
        $username = trim($credentials['username']);
        $normalizedUsername = mb_strtolower($username);
        $ipAddress = $request->ip() ?? 'unknown';

        $attempt = DB::table('login_attempts')
            ->where('ip_address', $ipAddress)
            ->where('username', $normalizedUsername)
            ->first();

        if ($attempt?->locked_until && Carbon::parse($attempt->locked_until)->isFuture()) {
            return response()->json([
                'success' => false,
                'message' => 'Too many failed login attempts. Please try again in 15 minutes.',
            ], 429);
        }

        $user = User::where('username', $username)->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            $failedAttempts = $this->recordFailedLoginAttempt($ipAddress, $normalizedUsername);
            AuditLog::logEvent('login_failed', 'Failed login attempt for username: '.substr($normalizedUsername, 0, 100));

            return response()->json([
                'success' => false,
                'message' => $failedAttempts >= 5
                    ? 'Too many failed login attempts. Please try again in 15 minutes.'
                    : 'Invalid credentials',
            ], $failedAttempts >= 5 ? 429 : 401);
        }

        DB::table('login_attempts')
            ->where('ip_address', $ipAddress)
            ->where('username', $normalizedUsername)
            ->delete();

        if ($user->status === 'pending') {
            return response()->json(['success' => false, 'message' => 'Your registration is waiting for admin verification.'], 403);
        }

        if ($user->status !== 'active') {
            return response()->json(['success' => false, 'message' => 'Your account is not active.'], 403);
        }

        $request->session()->regenerate();

        if ($user->role === 'admin') {
            require_once base_path('security.php');

            $request->session()->put([
                'pending_2fa_user_id' => $user->id,
                'pending_2fa_username' => $user->username,
                'pending_2fa_role' => 'admin',
                'pending_2fa_member_id' => $user->member_id,
                'pending_2fa_version' => (int) $user->session_version,
            ]);

            if (empty($user->totp_secret)) {
                $secret = \generateTotpSecret();
                $request->session()->put('temp_totp_secret', $secret);

                return response()->json([
                    'success' => true,
                    'requires_2fa_setup' => true,
                    'totp_secret' => $secret,
                    'totp_uri' => \generateTotpUri($user->username, $secret),
                    'csrf_token' => csrf_token(),
                    'message' => 'Set up an authenticator app to finish signing in.',
                ]);
            }

            return response()->json([
                'success' => true,
                'requires_2fa' => true,
                'csrf_token' => csrf_token(),
                'message' => 'Enter the 6-digit code from your authenticator app.',
            ]);
        }

        $request->session()->put([
            'user_id' => $user->id,
            'role' => $user->role,
            'username' => $user->username,
            'member_id' => $user->member_id,
            'session_version' => (int) $user->session_version,
            'last_activity' => now()->timestamp,
        ]);

        AuditLog::logEvent('login', 'Successful login', $user->id, $user->username);

        return response()->json([
            'success' => true,
            'role' => $user->role,
            'member_id' => $user->member_id,
            'csrf_token' => csrf_token(),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json([
            'success' => true,
            'csrf_token' => csrf_token(),
        ]);
    }

    public function sendRegistrationOtp(Request $request): JsonResponse
    {
        $data = $request->json()->all();
        $gmail = strtolower(trim($data['gmail'] ?? ''));

        if (! preg_match('/^[a-z0-9._%+-]+@gmail\.com$/', $gmail)) {
            return response()->json(['success' => false, 'message' => 'Enter a valid Gmail address.'], 400);
        }

        $quotaMessage = $this->reserveOtpQuota($gmail, $request->ip() ?? 'unknown');

        if ($quotaMessage !== null) {
            return response()->json(['success' => false, 'message' => $quotaMessage], 429);
        }

        $now = time();
        $code = (string) random_int(100000, 999999);
        $subject = 'MemorialLife Registration Verification Code';
        $message = "Your MemorialLife verification code is: $code\n\nThis code expires in 10 minutes.";

        try {
            Mail::raw($message, function ($mail) use ($gmail, $subject) {
                $mail->to($gmail)->subject($subject);
            });
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Unable to send a verification code right now. Please try again later.',
            ], 503);
        }

        session(['registration_otp' => ['email' => $gmail, 'code' => $code, 'expires' => $now + 600, 'sent_at' => $now]]);

        return response()->json([
            'success' => true,
            'message' => "OTP sent to $gmail!",
        ]);
    }

    public function verifyAdminTwoFactor(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'regex:/^\d{6}$/'],
        ]);
        $userId = $request->session()->get('pending_2fa_user_id');

        if (! $userId) {
            return response()->json([
                'success' => false,
                'message' => 'No pending administrator sign-in was found. Please sign in again.',
            ], 401);
        }

        $user = User::query()
            ->where('id', $userId)
            ->where('role', 'admin')
            ->where('status', 'active')
            ->first();

        if (! $user || (int) $user->session_version !== (int) $request->session()->get('pending_2fa_version')) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return response()->json([
                'success' => false,
                'message' => 'Administrator access changed. Please sign in again.',
            ], 401);
        }

        $rateLimitKey = 'admin-two-factor:'.$user->id;

        if (RateLimiter::tooManyAttempts($rateLimitKey, 5)) {
            return response()->json([
                'success' => false,
                'message' => 'Too many verification attempts. Please sign in again later.',
            ], 429);
        }

        require_once base_path('security.php');

        $isInitialSetup = empty($user->totp_secret);
        $secret = $isInitialSetup
            ? $request->session()->get('temp_totp_secret')
            : $user->totp_secret;

        if (! $secret || ! \verifyTotpCode($secret, $validated['code'], 1)) {
            RateLimiter::hit($rateLimitKey, 900);
            AuditLog::logEvent('admin_2fa_failed', 'Administrator two-factor verification failed', $user->id, $user->username);

            return response()->json([
                'success' => false,
                'message' => 'Invalid or expired authenticator code.',
            ], 401);
        }

        if ($isInitialSetup) {
            $user->totp_secret = $secret;
            $user->save();
            AuditLog::logEvent('admin_2fa_enrolled', 'Administrator enabled authenticator verification', $user->id, $user->username);
        }

        RateLimiter::clear($rateLimitKey);
        $request->session()->regenerate();
        $request->session()->forget([
            'pending_2fa_user_id',
            'pending_2fa_username',
            'pending_2fa_role',
            'pending_2fa_member_id',
            'pending_2fa_version',
            'temp_totp_secret',
        ]);
        $request->session()->put([
            'user_id' => $user->id,
            'role' => 'admin',
            'username' => $user->username,
            'member_id' => $user->member_id,
            'session_version' => (int) $user->session_version,
            'last_activity' => now()->timestamp,
        ]);

        AuditLog::logEvent('admin_2fa_success', 'Administrator completed two-factor sign-in', $user->id, $user->username);

        return response()->json([
            'success' => true,
            'role' => 'admin',
            'member_id' => $user->member_id,
            'csrf_token' => csrf_token(),
            'message' => 'Authentication successful.',
        ]);
    }

    public function register(Request $request)
    {
        $data = $request->json()->all();
        foreach (['contact', 'cellphone', 'dateOfBirth', 'validIdNo', 'planHolderContact', 'beneficiaryContact', 'gmail', 'otp'] as $field) {
            if (
                isset($data[$field])
                && (! is_string($data[$field]) || str_starts_with($data[$field], 'enc:'))
            ) {
                return response()->json(['success' => false, 'message' => 'Invalid registration details.'], 422);
            }
        }

        $beneficiaryInput = $data['beneficiaries'] ?? [];
        if (! is_array($beneficiaryInput) || count($beneficiaryInput) > 5) {
            return response()->json(['success' => false, 'message' => 'Invalid beneficiary details.'], 422);
        }
        foreach ($beneficiaryInput as $beneficiary) {
            if (! is_array($beneficiary)) {
                return response()->json(['success' => false, 'message' => 'Invalid beneficiary details.'], 422);
            }
            foreach (['cellphone', 'dateOfBirth'] as $field) {
                if (
                    isset($beneficiary[$field])
                    && (! is_string($beneficiary[$field]) || str_starts_with($beneficiary[$field], 'enc:'))
                ) {
                    return response()->json(['success' => false, 'message' => 'Invalid beneficiary details.'], 422);
                }
            }
        }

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

        if (! $termsAccepted) {
            return response()->json(['success' => false, 'message' => 'You must agree to the Terms and Conditions.']);
        }

        if (! preg_match('/^[A-Z0-9._%+-]+@gmail\.com$/i', $gmail)) {
            return response()->json(['success' => false, 'message' => 'A valid Gmail address is required.']);
        }

        if (strlen($password) < 16 || ! preg_match('/[A-Z]/', $password) || ! preg_match('/[a-z]/', $password) || ! preg_match('/[0-9]/', $password) || ! preg_match('/[^A-Za-z0-9]/', $password)) {
            return response()->json(['success' => false, 'message' => 'Password must be at least 16 characters and include uppercase, lowercase, number, and symbol.']);
        }

        $regOtp = session('registration_otp');
        if (empty($regOtp) || $regOtp['email'] !== strtolower($gmail) || $regOtp['expires'] < time() || ! hash_equals($regOtp['code'], $otp)) {
            return response()->json(['success' => false, 'message' => 'Invalid or expired Gmail OTP.']);
        }
        session()->forget('registration_otp');

        if (empty($validIdType) || empty($validIdNo) || empty($validIdImage) || empty($residenceImage)) {
            return response()->json(['success' => false, 'message' => 'ID type, ID number, ID image, and residence image are required.']);
        }

        if (! preg_match('/^\d{11}$/', $cellphone)) {
            return response()->json(['success' => false, 'message' => 'Cellphone number must be exactly 11 digits.']);
        }

        if (empty($dateOfBirth)) {
            return response()->json(['success' => false, 'message' => 'Date of birth is required.']);
        }

        if (empty($insuranceAvailDate)) {
            $insuranceAvailDate = date('Y-m-d');
        }

        $validBeneficiaries = [];
        foreach ($beneficiaries as $b) {
            if (! empty($b['firstName']) && ! empty($b['lastName']) && ! empty($b['dateOfBirth'])) {
                $bDob = new \DateTime($b['dateOfBirth']);
                $today = new \DateTime;
                $age = $today->diff($bDob)->y;
                if ($age < 18) {
                    return response()->json(['success' => false, 'message' => 'Beneficiary "'.$b['firstName'].' '.$b['lastName'].'" must be at least 18 years old.']);
                }
                $validBeneficiaries[] = $b;
            }
        }

        if (count($validBeneficiaries) < 1) {
            return response()->json(['success' => false, 'message' => 'At least 1 beneficiary (18 years or above) is required.']);
        }

        if (count($validBeneficiaries) > 5) {
            return response()->json(['success' => false, 'message' => 'Maximum of 5 beneficiaries allowed.']);
        }

        if (User::where('username', $username)->exists()) {
            return response()->json(['success' => false, 'message' => 'Username already taken.']);
        }

        $membershipDate = $insuranceAvailDate;
        $contestabilityEnd = date('Y-m-d', strtotime($insuranceAvailDate.' +1 year'));
        $hashedPassword = Hash::make($password);
        require_once base_path('security.php');

        $maxId = User::where('member_id', 'LIKE', 'M-%')
            ->selectRaw('MAX(CAST(SUBSTRING(member_id, 3) AS UNSIGNED)) as max_id')
            ->value('max_id');
        $nextId = ($maxId ? (int) $maxId : 0) + 1;
        $memberId = 'M-'.str_pad($nextId, 2, '0', STR_PAD_LEFT);

        $beneficiarySummary = implode(', ', array_map(function ($b) {
            return $b['firstName'].' '.($b['middleName'] ?? '').' '.$b['lastName'];
        }, $validBeneficiaries));

        try {
            DB::beginTransaction();

            $validIdImagePath = $this->saveRegistrationImage($validIdImage, 'valid_id');
            $residenceImagePath = $this->saveRegistrationImage($residenceImage, 'residence');

            $user = User::create([
                'member_id' => $memberId,
                'first_name' => $firstName,
                'last_name' => $lastName,
                'middle_name' => $middleName,
                'nickname' => $nickname,
                'sex' => $sex,
                'civil_status' => $civilStatus,
                'contact' => \encryptField($cellphone),
                'cellphone' => \encryptField($cellphone),
                'date_of_birth' => \encryptField($dateOfBirth),
                'gmail' => $gmail,
                'address' => $address,
                'residence_purok' => $residencePurok,
                'residence_barangay' => $residenceBarangay,
                'residence_mun_city' => $residenceMunCity,
                'residence_province' => $residenceProvince,
                'birth_place_purok' => $birthPlacePurok,
                'birth_place_barangay' => $birthPlaceBarangay,
                'birth_place_mun_city' => $birthPlaceMunCity,
                'birth_place_province' => $birthPlaceProvince,
                'payor_name' => $payorName,
                'religion' => $religion,
                'collection_address' => $collectionAddress,
                'occupation' => $occupation,
                'valid_id_type' => $validIdType,
                'valid_id_no' => \encryptField($validIdNo),
                'valid_id_image' => $validIdImagePath,
                'residence_image' => $residenceImagePath,
                'plan_holder_contact' => \encryptField($planHolderContact),
                'beneficiary_contact' => \encryptField($beneficiaryContact),
                'membership_date' => $membershipDate,
                'contestability_end' => $contestabilityEnd,
                'insurance_avail_date' => $insuranceAvailDate,
                'beneficiary' => $beneficiarySummary,
                'membership_type' => 'regular',
                'entry_amount' => $entryAmount,
                'status' => 'pending',
                'username' => $username,
                'password' => $hashedPassword,
                'role' => 'member',
            ]);

            foreach ($validBeneficiaries as $i => $b) {
                Beneficiary::create([
                    'user_id' => $user->id,
                    'first_name' => $b['firstName'] ?? '',
                    'last_name' => $b['lastName'] ?? '',
                    'middle_name' => $b['middleName'] ?? '',
                    'cellphone' => \encryptField($b['cellphone'] ?? ''),
                    'date_of_birth' => \encryptField($b['dateOfBirth'] ?? null),
                    'relation' => $b['relation'] ?? '',
                    'civil_status' => $b['civilStatus'] ?? '',
                    'beneficiary_order' => $i + 1,
                ]);
            }

            if ($entryAmount > 0) {
                $entryMonth = date('Y-m', strtotime($insuranceAvailDate));
                Payment::create([
                    'user_id' => $user->id,
                    'amount' => $entryAmount,
                    'payment_method' => 'cash',
                    'payment_mode' => 'face_to_face',
                    'payment_date' => date('Y-m-d'),
                    'month_covered' => $entryMonth,
                    'status' => 'paid',
                    'notes' => 'Entry amount upon registration',
                ]);
            }

            DB::commit();
            AuditLog::logEvent('registration_submitted', 'New registration submitted for admin review', $user->id, $username);

            return response()->json(['success' => true, 'message' => 'Registration successful! Wait for admin approval.']);
        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Registration failed. Please try again later.',
            ], 500);
        }
    }

    private function recordFailedLoginAttempt(string $ipAddress, string $username): int
    {
        return DB::transaction(function () use ($ipAddress, $username): int {
            $now = now();

            DB::table('login_attempts')->insertOrIgnore([
                'ip_address' => $ipAddress,
                'username' => $username,
                'failed_attempts' => 0,
                'last_attempt_at' => $now->toDateTimeString(),
                'locked_until' => null,
            ]);

            $attempt = DB::table('login_attempts')
                ->where('ip_address', $ipAddress)
                ->where('username', $username)
                ->lockForUpdate()
                ->first();

            $isRecent = Carbon::parse($attempt->last_attempt_at)->greaterThanOrEqualTo($now->copy()->subMinutes(15));
            $failedAttempts = $isRecent ? (int) $attempt->failed_attempts + 1 : 1;
            $lockedUntil = $failedAttempts >= 5 ? $now->copy()->addMinutes(15) : null;

            DB::table('login_attempts')
                ->where('ip_address', $ipAddress)
                ->where('username', $username)
                ->update([
                    'failed_attempts' => $failedAttempts,
                    'last_attempt_at' => $now->toDateTimeString(),
                    'locked_until' => $lockedUntil?->toDateTimeString(),
                ]);

            return $failedAttempts;
        });
    }

    private function reserveOtpQuota(string $email, string $ipAddress): ?string
    {
        return DB::transaction(function () use ($email, $ipAddress): ?string {
            $today = today()->toDateString();
            $now = now();
            $targets = array_unique([strtolower(trim($email)), $ipAddress]);

            foreach ($targets as $target) {
                DB::table('otp_rate_limits')->insertOrIgnore([
                    'identifier' => $target,
                    'action_type' => 'registration',
                    'request_date' => $today,
                    'daily_count' => 0,
                    'last_requested_at' => $now->copy()->subMinute()->toDateTimeString(),
                ]);

                $limit = DB::table('otp_rate_limits')
                    ->where('identifier', $target)
                    ->where('action_type', 'registration')
                    ->where('request_date', $today)
                    ->lockForUpdate()
                    ->first();

                if ((int) $limit->daily_count >= 3) {
                    return 'Daily verification-code limit reached. Try again tomorrow.';
                }

                if (Carbon::parse($limit->last_requested_at)->greaterThan($now->copy()->subSeconds(60))) {
                    return 'Please wait 60 seconds before requesting another verification code.';
                }
            }

            foreach ($targets as $target) {
                DB::table('otp_rate_limits')
                    ->where('identifier', $target)
                    ->where('action_type', 'registration')
                    ->where('request_date', $today)
                    ->update([
                        'daily_count' => DB::raw('daily_count + 1'),
                        'last_requested_at' => $now->toDateTimeString(),
                    ]);
            }

            return null;
        });
    }

    private function saveRegistrationImage(string $dataUrl, string $prefix): string
    {
        if (! preg_match('/^data:image\/(jpeg|png|webp);base64,([A-Za-z0-9+\/=]+)$/', $dataUrl, $matches)) {
            throw new \RuntimeException('Only JPG, PNG, or WebP images are allowed.');
        }
        $imageData = base64_decode($matches[2], true);
        if ($imageData === false || strlen($imageData) > 5 * 1024 * 1024) {
            throw new \RuntimeException('Each uploaded image must be 5 MB or smaller.');
        }

        require_once base_path('security.php');
        $inspection = \inspectImageBinary($imageData);
        $declaredMime = $matches[1] === 'jpg' ? 'image/jpeg' : 'image/'.$matches[1];

        if (! $inspection['valid'] || $inspection['mime'] !== $declaredMime) {
            throw new \RuntimeException('The uploaded image content is invalid.');
        }

        $extension = $inspection['extension'];
        $uploadDir = storage_path('app/private/registration/');
        if (! is_dir($uploadDir) && ! mkdir($uploadDir, 0755, true)) {
            throw new \RuntimeException('Unable to create the upload directory.');
        }
        $filename = $prefix.'_'.bin2hex(random_bytes(12)).'.'.$extension;
        if (file_put_contents($uploadDir.$filename, $imageData) === false) {
            throw new \RuntimeException('Unable to save the uploaded image.');
        }

        return 'private/registration/'.$filename;
    }
}
