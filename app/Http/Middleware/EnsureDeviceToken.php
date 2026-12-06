<?php

namespace App\Http\Middleware;

use App\Models\Device;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureDeviceToken
{
    /**
     * Authenticate an ESP32 kiosk using the X-Device-Token header.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->header('X-Device-Token', $request->input('token', ''));
        $hash = hash('sha256', (string) $token);

        $device = Device::where('token_hash', $hash)
            ->where('is_active', true)
            ->first();

        if (! $device) {
            $disabled = Device::where('token_hash', $hash)->where('is_active', false)->exists();

            return response()->json([
                'ok' => false,
                'tone' => 'error',
                'title' => $disabled ? 'Kiosk disabled' : 'Unauthorized',
                'message' => $disabled
                    ? 'This kiosk is disabled in the dashboard. Ask an administrator to enable it.'
                    : 'Invalid device token.',
                'reason' => $disabled ? 'inactive' : 'invalid_token',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $device->forceFill([
            'last_seen_at' => now(),
            'ip_address' => $request->ip(),
        ])->save();

        $request->attributes->set('device', $device);

        return $next($request);
    }
}
