<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Spatie\Activitylog\Models\Activity;

class AdminActivityLogController extends Controller
{
    /**
     * Display the administrator-only platform-wide activity log.
     */
    public function index(Request $request)
    {
        $query = Activity::with('causer')->latest('created_at')->latest('id');

        if ($request->filled('user_id')) {
            $query->where('causer_id', (int) $request->input('user_id'))
                  ->where('causer_type', User::class);
        }

        if ($request->filled('role')) {
            $role = $request->input('role');
            $query->where('properties->causer_role', $role);
        }

        if ($request->filled('event')) {
            $query->where('event', $request->input('event'));
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->input('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->input('date_to'));
        }

        $activities = $query->paginate(20)->withQueryString();

        $users = User::orderBy('name')->get(['id', 'name', 'role']);
        $availableEvents = Activity::whereNotNull('event')
            ->distinct()
            ->orderBy('event')
            ->pluck('event');

        $roles = [
            'consumer' => 'Consumer',
            'food_provider' => 'Food Provider',
            'ngo' => 'NGO',
            'admin' => 'Administrator',
        ];

        return view('admin.activity_logs', compact('activities', 'users', 'availableEvents', 'roles'));
    }
}
