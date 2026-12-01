<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use App\Models\User;

class DashboardController extends Controller
{
    public function stats(Request $request)
    {
        $userId = session('user_id');
        if (!$userId) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $total = User::where('role', 'member')->count();
        $active = User::where('role', 'member')->where('status', 'active')->count();
        $pending = User::where('role', 'member')->where('status', 'pending')->count();
        $eligible = User::where('role', 'member')
            ->where('status', 'active')
            ->where('contestability_end', '<=', date('Y-m-d'))
            ->count();

        return response()->json([
            'total' => $total,
            'active' => $active,
            'pending' => $pending,
            'eligible' => $eligible
        ]);
    }

    public function eligibilityCheck(Request $request)
    {
        $userId = session('user_id');
        $role = session('role');

        if (!$userId || $role !== 'member') {
            return response()->json(['eligible' => false, 'endDate' => null, 'error' => 'Unauthorized'], 403);
        }

        $user = User::select('contestability_end', 'status')->where('id', $userId)->first();
        if (!$user) {
            return response()->json(['eligible' => false, 'endDate' => null, 'error' => 'User not found']);
        }

        $contestabilityEndTimestamp = $user->contestability_end
            ? Carbon::parse($user->contestability_end)->timestamp
            : null;
        $eligible = $user->status === 'active'
            && $contestabilityEndTimestamp !== null
            && $contestabilityEndTimestamp <= now()->timestamp;

        return response()->json([
            'eligible' => $eligible,
            'endDate' => $user->contestability_end,
            'contestability_end_timestamp' => $contestabilityEndTimestamp,
            'status' => $user->status
        ]);
    }
}
