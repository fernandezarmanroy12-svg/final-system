<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ServiceRequestController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        if (session('role') !== 'admin') {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $requests = ServiceRequest::orderBy('request_date', 'DESC')
            ->get()
            ->map(fn (ServiceRequest $serviceRequest): ServiceRequest => $this->withDocumentUrl($serviceRequest));

        return response()->json($requests);
    }

    public function memberRequests(Request $request): JsonResponse
    {
        $userId = session('user_id');
        if (! $userId) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $requests = ServiceRequest::where('member_id', $userId)
            ->orderBy('request_date', 'DESC')
            ->orderBy('submitted_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->get();

        $latestRequest = $requests->first();
        if ($latestRequest) {
            $responseWaitUntil = $this->responseWaitUntil($latestRequest);
            $waitingForResponse = $latestRequest->status === 'pending' && now()->lt($responseWaitUntil);
            $latestRequest->setAttribute('waiting_for_response', $waitingForResponse);
            $latestRequest->setAttribute(
                'response_wait_until',
                $waitingForResponse ? $responseWaitUntil->toIso8601String() : null
            );
            $latestRequest->setAttribute('can_submit_new_request', ! $waitingForResponse);
        }

        return response()->json(
            $requests->map(fn (ServiceRequest $serviceRequest): ServiceRequest => $this->withDocumentUrl($serviceRequest))
        );
    }

    public function store(Request $request): JsonResponse
    {
        $userId = session('user_id');
        $role = session('role');

        if (! $userId || $role !== 'member') {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        return DB::transaction(function () use ($request, $userId): JsonResponse {
            $user = User::whereKey($userId)->lockForUpdate()->first();

            if (! $user || $user->status !== 'active') {
                return response()->json(['success' => false, 'message' => 'Your account must be active to request services.']);
            }

            $latestRequest = ServiceRequest::where('member_id', $userId)
                ->orderBy('request_date', 'DESC')
                ->orderBy('submitted_at', 'DESC')
                ->orderBy('id', 'DESC')
                ->first();

            if ($latestRequest && $latestRequest->status === 'pending') {
                $responseWaitUntil = $this->responseWaitUntil($latestRequest);
                if (now()->lt($responseWaitUntil)) {
                    return response()->json([
                        'success' => false,
                        'waiting_for_response' => true,
                        'response_wait_until' => $responseWaitUntil->toIso8601String(),
                        'message' => 'Your service request is waiting for a response. If no response is received within 24 hours, you can submit another request.',
                    ], 409);
                }
            }

            $data = $request->validate([
                'deathCertificate' => ['required', 'string'],
            ]);

            $contestabilityEndTimestamp = $user->contestability_end
                ? strtotime($user->contestability_end)
                : false;

            if ($contestabilityEndTimestamp === false) {
                return response()->json([
                    'success' => false,
                    'message' => 'Your contestability end date is missing. Please contact the office before requesting services.',
                ], 409);
            }

            if ($contestabilityEndTimestamp > time()) {
                $daysLeft = ceil(($contestabilityEndTimestamp - time()) / 86400);

                return response()->json([
                    'success' => false,
                    'message' => 'You must complete the 1-year contestability period before requesting services. '.$daysLeft.' days remaining.',
                ], 409);
            }

            try {
                $deathCertPath = $this->saveImage($data['deathCertificate'], 'death_cert');
            } catch (\RuntimeException $exception) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid death certificate image: '.$exception->getMessage(),
                ], 422);
            }

            $submittedAt = now();
            ServiceRequest::create([
                'request_id' => 'SR-'.time(),
                'member_id' => $userId,
                'member_name' => $user->username,
                'service_type' => 'Complete Memorial Package',
                'death_certificate' => $deathCertPath,
                'request_date' => $submittedAt->toDateString(),
                'submitted_at' => $submittedAt,
                'status' => 'pending',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Request submitted. Please wait for a response; if there is no response within 24 hours, you may submit another request.',
            ]);
        });
    }

    private function withDocumentUrl(ServiceRequest $serviceRequest): ServiceRequest
    {
        if (! empty($serviceRequest->death_certificate)) {
            $serviceRequest->setAttribute('death_certificate_url', route('api.view_document', [
                'file' => basename($serviceRequest->death_certificate),
                'user_id' => $serviceRequest->member_id,
                'type' => 'death_certificate',
            ]));
            $serviceRequest->makeHidden('death_certificate');
        }

        return $serviceRequest;
    }

    private function responseWaitUntil(ServiceRequest $serviceRequest): Carbon
    {
        $submittedAt = $serviceRequest->submitted_at
            ? Carbon::parse($serviceRequest->submitted_at)
            : Carbon::parse($serviceRequest->request_date ?? now()->toDateString());

        return $submittedAt->addDay();
    }

    private function saveImage(string $dataUrl, string $prefix): string
    {
        if (! preg_match('/^data:image\/(jpeg|png|webp);base64,([A-Za-z0-9+\/=]+)$/', $dataUrl, $matches)) {
            throw new \RuntimeException('Only JPG, PNG, or WebP images are allowed.');
        }
        $imageData = base64_decode($matches[2], true);
        if ($imageData === false || strlen($imageData) > 5 * 1024 * 1024) {
            throw new \RuntimeException('Image size must be 5 MB or smaller.');
        }
        require_once base_path('security.php');
        $inspection = \inspectImageBinary($imageData);
        $declaredMime = $matches[1] === 'jpg' ? 'image/jpeg' : 'image/'.$matches[1];

        if (! $inspection['valid'] || $inspection['mime'] !== $declaredMime) {
            throw new \RuntimeException('The uploaded image content is invalid.');
        }

        $extension = $inspection['extension'];
        $uploadDir = storage_path('app/private/death_certificates/');
        if (! is_dir($uploadDir) && ! mkdir($uploadDir, 0755, true)) {
            throw new \RuntimeException('Unable to create the upload directory.');
        }
        $filename = $prefix.'_'.bin2hex(random_bytes(12)).'.'.$extension;
        if (file_put_contents($uploadDir.$filename, $imageData) === false) {
            throw new \RuntimeException('Unable to save the uploaded image.');
        }

        return 'private/death_certificates/'.$filename;
    }

    public function update(Request $request)
    {
        if (session('role') !== 'admin') {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $data = $request->validate([
            'requestId' => ['required', 'string', 'max:50'],
            'status' => ['required', 'in:pending,approved,completed,declined'],
        ]);
        $serviceRequest = ServiceRequest::where('request_id', $data['requestId'])->first();

        if (! $serviceRequest) {
            return response()->json(['success' => false, 'message' => 'Service request not found.'], 404);
        }

        $oldStatus = $serviceRequest->status;
        $serviceRequest->update(['status' => $data['status']]);

        AuditLog::logEvent(
            'service_request_status_updated',
            'Admin updated service request '.$serviceRequest->request_id.' from '.$oldStatus.' to '.$data['status'],
            (int) $serviceRequest->member_id,
            session('username'),
            ['status' => $oldStatus],
            ['status' => $data['status']],
            'service_requests:'.$serviceRequest->request_id
        );

        return response()->json(['success' => true, 'message' => 'Service request status updated.']);
    }
}
