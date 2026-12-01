<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveUserSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $session = $request->session();
        $userId = $session->get('user_id');

        if (! $userId) {
            if ($session->has('role') || $session->has('session_version')) {
                $session->invalidate();
                $session->regenerateToken();

                return response()->json([
                    'success' => false,
                    'session_invalidated' => true,
                    'message' => 'Your session is invalid. Please sign in again.',
                ], 401);
            }

            return $next($request);
        }

        $user = User::query()
            ->select('id', 'role', 'status', 'session_version')
            ->find($userId);

        $sessionVersion = $session->get('session_version');
        $lastActivity = $session->get('last_activity');
        $role = $session->get('role');
        $timeoutSeconds = $role === 'admin' ? 900 : 1800;
        $now = now()->timestamp;

        if (
            ! $user
            || $user->status !== 'active'
            || $user->role !== $role
            || $sessionVersion === null
            || (int) $user->session_version !== (int) $sessionVersion
            || ! is_numeric($lastActivity)
            || ($now - (int) $lastActivity) > $timeoutSeconds
        ) {
            $session->invalidate();
            $session->regenerateToken();

            return response()->json([
                'success' => false,
                'session_expired' => true,
                'session_invalidated' => true,
                'message' => 'Your session has expired. Please sign in again.',
            ], 401);
        }

        $session->put('last_activity', $now);

        return $next($request);
    }
}
