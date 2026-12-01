<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class AuditLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        if ($request->session()->get('role') !== 'admin') {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $logs = AuditLog::select('id', 'actor_username', 'event_type', 'description', 'ip_address', 'created_at')
            ->orderBy('created_at', 'DESC')
            ->limit(500)
            ->get();

        return response()->json($logs);
    }

    public function deletionHistory(Request $request): JsonResponse
    {
        if ($request->session()->get('role') !== 'admin') {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $records = DB::table('audit_log_deletion_records')
            ->select(
                'audit_log_id',
                'deleted_by_username',
                'reason',
                'target_event_type',
                'target_actor_username',
                'target_created_at',
                'ip_address',
                'deleted_at'
            )
            ->orderByDesc('deleted_at')
            ->limit(500)
            ->get();

        return response()->json($records);
    }

    public function destroy(Request $request): JsonResponse
    {
        if ($request->session()->get('role') !== 'admin') {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $validated = $request->validate([
            'auditLogId' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:1000'],
        ], [
            'reason.required' => 'A reason is required.',
        ]);

        $actorUserId = filter_var($request->session()->get('user_id'), FILTER_VALIDATE_INT);
        $actorUsername = $request->session()->get('username');
        $reason = trim($validated['reason']);

        if ($actorUserId === false || $actorUserId < 1 || ! is_string($actorUsername) || trim($actorUsername) === '') {
            return response()->json(['error' => 'The authenticated administrator identity is unavailable.'], 403);
        }

        if ($reason === '') {
            return response()->json([
                'message' => 'A reason is required.',
                'errors' => ['reason' => ['A reason is required.']],
            ], 422);
        }

        $deleted = DB::transaction(function () use ($validated, $actorUserId, $actorUsername, $reason, $request): bool {
            $auditLog = DB::table('audit_logs')
                ->where('id', $validated['auditLogId'])
                ->lockForUpdate()
                ->first();

            if ($auditLog === null) {
                return false;
            }

            DB::table('audit_log_deletion_records')->insert([
                'audit_log_id' => $auditLog->id,
                'deleted_by_user_id' => $actorUserId,
                'deleted_by_username' => $actorUsername,
                'reason' => $reason,
                'target_event_type' => $auditLog->event_type,
                'target_actor_username' => $auditLog->actor_username,
                'target_created_at' => $auditLog->created_at,
                'ip_address' => $request->ip(),
                'user_agent' => substr($request->userAgent() ?? '', 0, 500),
                'deleted_at' => now(),
            ]);

            $deletedCount = DB::table('audit_logs')
                ->where('id', $auditLog->id)
                ->delete();

            if ($deletedCount !== 1) {
                throw new RuntimeException('The audit log entry could not be deleted.');
            }

            return true;
        });

        if (! $deleted) {
            return response()->json(['error' => 'Audit log entry not found.'], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Audit log deleted. A permanent deletion record was retained.',
        ]);
    }
}
