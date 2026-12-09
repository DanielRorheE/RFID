<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Services\RfidService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeviceController extends Controller
{
    public function __construct(private readonly RfidService $rfid)
    {
    }

    public function state(Request $request): JsonResponse
    {
        /** @var Device $device */
        $device = $request->attributes->get('device');
        $device = $this->rfid->expireKioskState($device);
        $borrower = $device->currentBorrower;
        $scanState = $this->rfid->scanState($device);

        return response()->json([
            'ok' => true,
            'device' => $device->code,
            'mode' => $device->mode,
            'scan_state' => $scanState,
            'active' => $device->is_active,
            'borrower' => $borrower ? [
                'id' => $borrower->id,
                'code' => $borrower->code,
                'name' => $borrower->name,
            ] : null,
            'display' => [
                'title' => $scanState === 'RETURN_CONFIRMATION_PENDING'
                    ? 'CONFIRM RETURN'
                    : ($device->mode === 'borrow' ? 'BORROW MODE' : 'RETURN MODE'),
                'message' => match ($scanState) {
                    'RETURN_CONFIRMATION_PENDING' => 'Scan the same item again',
                    'AWAITING_ITEM_SCAN' => 'Tap item for '.$borrower?->name,
                    default => $device->mode === 'borrow' ? 'Scan your card' : 'Scan item tag',
                },
            ],
            'server_time' => now()->toIso8601String(),
        ]);
    }

    public function setMode(Request $request): JsonResponse
    {
        $data = $request->validate([
            'mode' => ['required', 'in:borrow,return'],
        ]);

        /** @var Device $device */
        $device = $request->attributes->get('device');
        $device->forceFill([
            'mode' => $data['mode'],
            'current_borrower_id' => $data['mode'] === 'return' ? null : $device->current_borrower_id,
        ])->save();

        return response()->json([
            'ok' => true,
            'mode' => $device->mode,
            'display' => [
                'title' => $device->mode === 'borrow' ? 'BORROW MODE' : 'RETURN MODE',
                'message' => $device->mode === 'borrow' ? 'Scan your card' : 'Scan item tag',
            ],
        ]);
    }

    /**
     * Called by the firmware after the 10-second borrower tap timeout.
     */
    public function clearSession(Request $request): JsonResponse
    {
        /** @var Device $device */
        $device = $request->attributes->get('device');
        $device->forceFill(['current_borrower_id' => null])->save();

        return response()->json([
            'ok' => true,
            'borrower' => null,
        ]);
    }

    public function heartbeat(Request $request): JsonResponse
    {
        $data = $request->validate([
            'firmware' => ['nullable', 'string', 'max:40'],
            'rssi' => ['nullable', 'integer'],
        ]);

        /** @var Device $device */
        $device = $request->attributes->get('device');
        $device->forceFill(['last_seen_at' => now()])->save();

        return response()->json([
            'ok' => true,
            'ack' => now()->timestamp,
            'firmware' => $data['firmware'] ?? 'unknown',
        ]);
    }
}
