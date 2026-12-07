<?php

namespace App\Http\Controllers;

use App\Models\FcmToken;
use App\Services\FcmPushService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FcmTokenController extends Controller
{
    /**
     * Register or refresh an FCM browser push token for the authenticated user.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'token' => 'required|string|max:512',
            'previous_token' => 'nullable|string|max:512',
            'device_label' => 'nullable|string|max:255',
        ]);

        $user = auth()->user();
        $newToken = trim($validated['token']);
        $previousToken = isset($validated['previous_token']) ? trim((string) $validated['previous_token']) : '';

        DB::transaction(function () use ($user, $newToken, $previousToken, $validated, $request) {
            if ($previousToken !== '' && $previousToken !== $newToken) {
                FcmToken::where('user_id', $user->id)
                    ->where('token', $previousToken)
                    ->delete();
            }

            FcmToken::updateOrCreate(
                ['token' => $newToken],
                [
                    'user_id' => $user->id,
                    'device_label' => $validated['device_label'] ?? substr((string) $request->userAgent(), 0, 255),
                    'last_used_at' => now(),
                ]
            );
        });

        return response()->json([
            'message' => 'Push notification device token saved.',
            'active_devices_count' => $user->fcmTokens()->count(),
            'registered_token_hash' => hash('sha256', $newToken),
        ]);
    }

    /**
     * Unregister a specific FCM device token owned by the authenticated user.
     * Leaves tokens belonging to the user's other browsers/devices intact.
     */
    public function destroy(Request $request)
    {
        $validated = $request->validate([
            'token' => 'required|string|max:512',
        ]);

        $user = auth()->user();

        $deleted = FcmToken::where('user_id', $user->id)
            ->where('token', $validated['token'])
            ->delete();

        return response()->json([
            'message' => $deleted ? 'Device push token removed.' : 'No matching device token found for user.',
            'removed' => $deleted > 0,
            'active_devices_count' => $user->fcmTokens()->count(),
        ]);
    }

    /**
     * Return ONLY public Firebase Web App config values for browser SDK / service worker setup.
     */
    public function publicConfig()
    {
        $serverDiag = FcmPushService::serverCredentialDiagnostics();
        $serverConfigured = $serverDiag['valid'] && $serverDiag['project_id_matches_web'];
        $serverStatusReason = !$serverDiag['valid']
            ? $serverDiag['reason']
            : ($serverDiag['project_id_matches_web'] ? 'ok' : 'project_mismatch');

        return response()->json([
            'configured' => FcmPushService::isWebConfigured(),
            'config' => FcmPushService::isWebConfigured() ? FcmPushService::publicWebConfig() : null,
            'server_configured' => $serverConfigured,
            'server_status_reason' => $serverStatusReason,
            'active_devices_count' => auth()->check() ? auth()->user()->fcmTokens()->count() : 0,
            'registered_token_hashes' => FcmPushService::registeredTokenHashesForUser(auth()->user()),
        ]);
    }
}
