<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Beneficiary;
use App\Models\Payment;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MemberController extends Controller
{
    public function index(Request $request)
    {
        if (session('role') !== 'admin') {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        require_once base_path('security.php');

        $members = User::where('role', '!=', 'admin')
            ->select('id', 'member_id', 'first_name', 'last_name', 'contact', 'membership_date', 'contestability_end', 'status', 'role')
            ->get();

        $members->each(function (User $member): void {
            $member->setAttribute('masked_contact', \maskPhone($member->contact));
            $member->makeHidden('contact');
        });

        return response()->json($members);
    }

    public function show(Request $request)
    {
        if (session('role') !== 'admin') {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $id = $request->query('id');
        $user = User::find($id);

        if ($user) {
            require_once base_path('security.php');
            $userData = $user->toArray();
            foreach (['contact', 'cellphone', 'date_of_birth', 'valid_id_no', 'plan_holder_contact', 'beneficiary_contact'] as $field) {
                $userData[$field] = \decryptField($userData[$field] ?? null);
            }
            $userData['masked_contact'] = \maskPhone($user->contact);
            $userData['masked_cellphone'] = \maskPhone($user->cellphone);
            $userData['masked_date_of_birth'] = \maskDob($user->date_of_birth);
            $userData['masked_valid_id_no'] = \maskId($user->valid_id_no);
            $userData['masked_plan_holder_contact'] = \maskPhone($user->plan_holder_contact);
            $userData['masked_beneficiary_contact'] = \maskPhone($user->beneficiary_contact);
            $userData['valid_id_image_url'] = $user->valid_id_image
                ? route('api.view_document', [
                    'file' => basename($user->valid_id_image),
                    'user_id' => $user->id,
                    'type' => 'id',
                ])
                : null;
            $userData['residence_image_url'] = $user->residence_image
                ? route('api.view_document', [
                    'file' => basename($user->residence_image),
                    'user_id' => $user->id,
                    'type' => 'residence',
                ])
                : null;
            unset($userData['valid_id_image'], $userData['residence_image']);
            $userData['beneficiaries'] = Beneficiary::where('user_id', $id)
                ->orderBy('beneficiary_order')
                ->get()
                ->map(function (Beneficiary $beneficiary): array {
                    $data = $beneficiary->toArray();
                    $data['cellphone'] = \decryptField($data['cellphone'] ?? null);
                    $data['date_of_birth'] = \decryptField($data['date_of_birth'] ?? null);
                    $data['masked_cellphone'] = \maskPhone($beneficiary->cellphone);
                    $data['masked_date_of_birth'] = \maskDob($beneficiary->date_of_birth);

                    return $data;
                })
                ->all();

            return response()->json($userData);
        } else {
            return response()->json(['error' => 'Member not found'], 404);
        }
    }

    public function viewDocument(Request $request): JsonResponse|BinaryFileResponse
    {
        $fileName = $request->query('file');
        $ownerUserId = $request->integer('user_id');
        $documentType = $request->query('type', 'id');
        $viewerUserId = (int) session('user_id');
        $viewerRole = session('role');

        if (
            ! is_string($fileName)
            || ! preg_match('/^[A-Za-z0-9._-]+$/', $fileName)
            || basename($fileName) !== $fileName
            || $ownerUserId < 1
            || ! in_array($documentType, ['id', 'residence', 'death_certificate', 'payment_receipt'], true)
        ) {
            return response()->json(['error' => 'Document not found.'], 404);
        }

        if (! $viewerUserId) {
            return response()->json(['error' => 'Authentication required.'], 401);
        }

        if ($viewerRole !== 'admin' && $viewerUserId !== $ownerUserId) {
            return response()->json(['error' => 'Access denied.'], 403);
        }

        if ($documentType === 'payment_receipt') {
            $payment = Payment::query()
                ->where('user_id', $ownerUserId)
                ->get(['receipt_path'])
                ->first(fn (Payment $payment): bool => basename((string) $payment->receipt_path) === $fileName);

            $storedPath = $payment?->receipt_path;
            $directory = 'receipts';
        } elseif ($documentType === 'death_certificate') {
            $serviceRequest = ServiceRequest::query()
                ->where('member_id', $ownerUserId)
                ->get(['member_id', 'death_certificate'])
                ->first(fn ($requestRecord): bool => basename((string) $requestRecord->death_certificate) === $fileName);

            $storedPath = $serviceRequest?->death_certificate;
            $directory = 'death_certificates';
        } else {
            $column = $documentType === 'residence' ? 'residence_image' : 'valid_id_image';
            $user = User::query()->select('id', $column)->find($ownerUserId);
            $storedPath = $user?->{$column};
            $directory = 'registration';
        }

        if (! $storedPath || basename($storedPath) !== $fileName) {
            return response()->json(['error' => 'Document not found.'], 404);
        }

        $candidateDirectories = [
            storage_path('app/private/'.$directory),
            public_path('uploads/'.$directory),
            base_path('uploads/'.$directory),
        ];
        $documentPath = null;

        foreach ($candidateDirectories as $candidateDirectory) {
            $realDirectory = realpath($candidateDirectory);
            $realCandidate = realpath($candidateDirectory.DIRECTORY_SEPARATOR.$fileName);

            if (
                $realDirectory
                && $realCandidate
                && is_file($realCandidate)
                && str_starts_with($realCandidate, $realDirectory.DIRECTORY_SEPARATOR)
            ) {
                $documentPath = $realCandidate;
                break;
            }
        }

        if (! $documentPath) {
            return response()->json(['error' => 'Document not found.'], 404);
        }

        $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->file($documentPath);

        if (! in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return response()->json(['error' => 'Unsupported document format.'], 415);
        }

        if ($viewerRole === 'admin') {
            AuditLog::logEvent(
                'citizen_document_view',
                "Administrator viewed a {$documentType} document for user {$ownerUserId}.",
                $ownerUserId,
                session('username')
            );
        }

        return response()->file($documentPath, [
            'Content-Type' => $mimeType,
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline; filename="'.$fileName.'"',
        ]);
    }

    public function current(Request $request)
    {
        $userId = session('user_id');
        if (! $userId) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $user = User::select('id', 'member_id', 'first_name', 'last_name', 'middle_name', 'nickname', 'sex', 'civil_status', 'contact', 'cellphone', 'date_of_birth', 'gmail', 'address', 'residence_purok', 'residence_barangay', 'residence_mun_city', 'residence_province', 'religion', 'occupation', 'valid_id_type', 'valid_id_no', 'profile_image', 'membership_date', 'contestability_end', 'insurance_avail_date', 'beneficiary', 'membership_type', 'entry_amount', 'status', 'username', 'role')
            ->where('id', $userId)
            ->first();

        if ($user) {
            require_once base_path('security.php');
            $userData = $user->toArray();
            foreach (['contact', 'cellphone', 'date_of_birth', 'valid_id_no'] as $field) {
                $userData[$field] = \decryptField($userData[$field] ?? null);
            }
            $contestabilityEndTimestamp = $user->contestability_end ? strtotime($user->contestability_end) : false;
            $membershipDateTimestamp = $user->membership_date ? strtotime($user->membership_date) : false;
            $userData['eligible'] = $user->status === 'active'
                && $contestabilityEndTimestamp !== false
                && $contestabilityEndTimestamp <= time();
            $userData['contestability_end_timestamp'] = $contestabilityEndTimestamp ?: null;
            $userData['membership_date_timestamp'] = $membershipDateTimestamp ?: null;
            $userData['beneficiaries'] = Beneficiary::where('user_id', $userId)
                ->orderBy('beneficiary_order')
                ->get()
                ->map(function (Beneficiary $beneficiary): array {
                    $data = $beneficiary->toArray();
                    $data['cellphone'] = \decryptField($data['cellphone'] ?? null);
                    $data['date_of_birth'] = \decryptField($data['date_of_birth'] ?? null);

                    return $data;
                })
                ->all();

            return response()->json($userData);
        } else {
            return response()->json(['error' => 'User not found'], 404);
        }
    }

    public function uploadProfileImage(Request $request): JsonResponse
    {
        $currentUserId = (int) session('user_id');
        $role = session('role');

        if ($currentUserId < 1 || ! in_array($role, ['admin', 'member'], true)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 401);
        }

        $data = $request->validate([
            'profile_image' => ['required_without:image', 'string', 'max:7000000'],
            'image' => ['required_without:profile_image', 'string', 'max:7000000'],
            'target_user_id' => ['sometimes', 'integer', 'min:1'],
        ]);
        $targetUserId = $role === 'admin'
            ? (int) ($data['target_user_id'] ?? $currentUserId)
            : $currentUserId;
        $imageDataUrl = $data['profile_image'] ?? $data['image'];

        if (! preg_match('/^data:image\/(jpeg|jpg|png|webp);base64,([A-Za-z0-9+\/=]+)$/i', $imageDataUrl, $matches)) {
            return response()->json(['success' => false, 'message' => 'Choose a valid JPG, PNG, or WebP image.'], 422);
        }

        $imageData = base64_decode($matches[2], true);
        if ($imageData === false || strlen($imageData) > 5 * 1024 * 1024) {
            return response()->json(['success' => false, 'message' => 'Image size must be 5 MB or smaller.'], 422);
        }

        require_once base_path('security.php');
        $inspection = \inspectImageBinary($imageData);
        if (! $inspection['valid']) {
            return response()->json(['success' => false, 'message' => 'Invalid image content.'], 422);
        }

        $uploadDirectory = public_path('uploads/profiles/');
        if (! is_dir($uploadDirectory) && ! mkdir($uploadDirectory, 0755, true) && ! is_dir($uploadDirectory)) {
            throw new \RuntimeException('Unable to create profile image storage.');
        }

        $filename = 'profile_'.$targetUserId.'_'.bin2hex(random_bytes(16)).'.'.$inspection['extension'];
        $imagePath = 'uploads/profiles/'.$filename;
        $targetPath = $uploadDirectory.$filename;

        if (file_put_contents($targetPath, $imageData, LOCK_EX) === false) {
            throw new \RuntimeException('Unable to save the uploaded profile image.');
        }

        $updated = User::where('id', $targetUserId)->update(['profile_image' => $imagePath]);
        if ($updated !== 1) {
            if (is_file($targetPath) && ! unlink($targetPath)) {
                error_log('Could not remove unreferenced profile image: '.$targetPath);
            }

            return response()->json(['success' => false, 'message' => 'User not found.'], 404);
        }

        AuditLog::logEvent('profile_update', 'Profile image updated for user ID: '.$targetUserId, $targetUserId);

        return response()->json([
            'success' => true,
            'message' => 'Profile picture updated successfully.',
            'path' => $imagePath,
            'profile_image' => $imagePath,
        ]);
    }

    public function updateStatus(Request $request)
    {
        if (session('role') !== 'admin') {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $data = $request->json()->all();
        $memberId = $data['memberId'] ?? '';
        $newStatus = $data['status'] ?? '';

        if (! in_array($newStatus, ['active', 'declined'], true)) {
            return response()->json(['success' => false, 'message' => 'Invalid decision'], 400);
        }

        $affected = User::where('id', $memberId)
            ->where('role', 'member')
            ->where('status', 'pending')
            ->update(['status' => $newStatus]);

        if ($affected === 1) {
            AuditLog::logEvent(
                $newStatus === 'active' ? 'member_accepted' : 'member_declined',
                'Admin '.$newStatus.' member ID '.$memberId,
                (int) $memberId,
                session('username'),
                ['status' => 'pending'],
                ['status' => $newStatus],
                'users:'.$memberId
            );

            return response()->json(['success' => true]);
        } else {
            return response()->json(['success' => false, 'message' => 'This registration was already decided.'], 409);
        }
    }

    public function destroy(Request $request)
    {
        if (session('role') !== 'admin') {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $data = $request->json()->all();
        $memberId = $data['memberId'] ?? '';

        User::where('id', $memberId)->delete();
        Beneficiary::where('user_id', $memberId)->delete();

        return response()->json(['success' => true]);
    }

    public function updateProfile(Request $request)
    {
        $currentUserId = session('user_id');
        $role = session('role');

        if (! $currentUserId) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 401);
        }

        $data = $request->validate([
            'memberId' => ['sometimes', 'integer', 'min:1'],
            'first_name' => ['sometimes', 'string', 'max:100'],
            'middle_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'last_name' => ['sometimes', 'string', 'max:100'],
            'nickname' => ['sometimes', 'nullable', 'string', 'max:100'],
            'sex' => ['sometimes', 'nullable', 'string', 'max:10'],
            'civil_status' => ['sometimes', 'nullable', 'string', 'max:20'],
            'contact' => ['sometimes', 'nullable', 'string', 'max:30'],
            'cellphone' => ['sometimes', 'nullable', 'regex:/^\d{11}$/'],
            'date_of_birth' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'gmail' => ['sometimes', 'nullable', 'email:rfc', 'max:200'],
            'address' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'residence_purok' => ['sometimes', 'nullable', 'string', 'max:200'],
            'residence_barangay' => ['sometimes', 'nullable', 'string', 'max:200'],
            'residence_mun_city' => ['sometimes', 'nullable', 'string', 'max:200'],
            'residence_province' => ['sometimes', 'nullable', 'string', 'max:200'],
            'religion' => ['sometimes', 'nullable', 'string', 'max:100'],
            'occupation' => ['sometimes', 'nullable', 'string', 'max:200'],
            'payor_name' => ['sometimes', 'nullable', 'string', 'max:200'],
            'collection_address' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'plan_holder_contact' => ['sometimes', 'nullable', 'string', 'max:30'],
            'beneficiary_contact' => ['sometimes', 'nullable', 'string', 'max:30'],
            'beneficiaries' => ['sometimes', 'array', 'max:5'],
            'beneficiaries.*' => ['array:first_name,middle_name,last_name,cellphone,date_of_birth,relation,civil_status'],
            'beneficiaries.*.first_name' => ['nullable', 'string', 'max:100'],
            'beneficiaries.*.middle_name' => ['nullable', 'string', 'max:100'],
            'beneficiaries.*.last_name' => ['nullable', 'string', 'max:100'],
            'beneficiaries.*.cellphone' => ['nullable', 'regex:/^\d{11}$/'],
            'beneficiaries.*.date_of_birth' => ['nullable', 'date_format:Y-m-d'],
            'beneficiaries.*.relation' => ['nullable', 'string', 'max:50'],
            'beneficiaries.*.civil_status' => ['nullable', 'string', 'max:20'],
        ]);
        foreach ($data['beneficiaries'] ?? [] as $beneficiary) {
            foreach (['cellphone', 'date_of_birth'] as $field) {
                if (is_string($beneficiary[$field] ?? null) && str_starts_with($beneficiary[$field], 'enc:')) {
                    return response()->json(['success' => false, 'message' => 'Encrypted values cannot be submitted.'], 422);
                }
            }
        }

        $targetUserId = ($role === 'admin' && ! empty($data['memberId'])) ? $data['memberId'] : $currentUserId;

        $user = User::find($targetUserId);
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'User not found'], 404);
        }

        $updateData = [];
        $allowedFields = [
            'first_name', 'last_name', 'middle_name', 'nickname', 'sex', 'civil_status',
            'contact', 'cellphone', 'date_of_birth', 'gmail', 'address', 'residence_purok',
            'residence_barangay', 'residence_mun_city', 'residence_province', 'religion',
            'occupation', 'payor_name', 'collection_address', 'plan_holder_contact', 'beneficiary_contact',
        ];

        foreach ($allowedFields as $field) {
            if (array_key_exists($field, $data)) {
                $updateData[$field] = $data[$field];
            }
        }

        require_once base_path('security.php');
        foreach (['contact', 'cellphone', 'date_of_birth', 'plan_holder_contact', 'beneficiary_contact'] as $field) {
            if (array_key_exists($field, $updateData)) {
                if (is_string($updateData[$field]) && str_starts_with($updateData[$field], 'enc:')) {
                    return response()->json(['success' => false, 'message' => 'Encrypted values cannot be submitted.'], 422);
                }

                $updateData[$field] = \encryptField($updateData[$field]);
            }
        }

        if (! empty($updateData)) {
            $user->update($updateData);
        }

        if (isset($data['beneficiaries']) && is_array($data['beneficiaries'])) {
            Beneficiary::where('user_id', $targetUserId)->delete();
            foreach ($data['beneficiaries'] as $i => $b) {
                if (! empty($b['first_name']) || ! empty($b['firstName'])) {
                    Beneficiary::create([
                        'user_id' => $targetUserId,
                        'first_name' => $b['first_name'] ?? $b['firstName'] ?? '',
                        'last_name' => $b['last_name'] ?? $b['lastName'] ?? '',
                        'middle_name' => $b['middle_name'] ?? $b['middleName'] ?? '',
                        'cellphone' => \encryptField($b['cellphone'] ?? ''),
                        'date_of_birth' => \encryptField($b['date_of_birth'] ?? $b['dateOfBirth'] ?? null),
                        'relation' => $b['relation'] ?? '',
                        'civil_status' => $b['civil_status'] ?? $b['civilStatus'] ?? '',
                        'beneficiary_order' => $i + 1,
                    ]);
                }
            }
        }

        AuditLog::logEvent('profile_updated', 'Profile updated for user ID '.$targetUserId, $targetUserId);

        return response()->json(['success' => true, 'message' => 'Information updated successfully!']);
    }
}
