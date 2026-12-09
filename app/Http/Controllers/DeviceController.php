<?php

namespace App\Http\Controllers;

use App\Models\Device;
use App\Services\RfidService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DeviceController extends Controller
{
    public function __construct(private readonly RfidService $rfid)
    {
    }

    public function index(): View
    {
        $devices = Device::with(['currentBorrower', 'scans' => fn ($q) => $q->latest('created_at')->limit(10)])
            ->get();

        return view('devices.index', compact('devices'));
    }

    public function setMode(Request $request, Device $device): RedirectResponse
    {
        $data = $request->validate([
            'mode' => ['required', 'in:borrow,return'],
        ]);

        $device->forceFill([
            'mode' => $data['mode'],
            'current_borrower_id' => $data['mode'] === 'return' ? null : $device->current_borrower_id,
        ])->save();

        return back()->with('success', 'Kiosk switched to '.ucfirst($data['mode']).' mode. The ESP32 will pick it up on its next poll.');
    }

    public function clearSession(Device $device): RedirectResponse
    {
        $device->forceFill(['current_borrower_id' => null])->save();

        return back()->with('success', 'Active borrower session cleared.');
    }

    public function toggle(Device $device): RedirectResponse
    {
        $device->forceFill(['is_active' => ! $device->is_active])->save();

        return back()->with('success', $device->is_active ? 'Kiosk enabled.' : 'Kiosk disabled. API access is blocked.');
    }

    /**
     * Reports whether the background USB bridge is connected to a reader.
     * The bridge writes storage/app/private/rfid-bridge.json.
     */
    public function bridgeStatus(): JsonResponse
    {
        $path = storage_path('app/private/rfid-bridge.json');
        $bridge = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        $fresh = is_array($bridge)
            && isset($bridge['updated_unix'])
            && (int) $bridge['updated_unix'] >= time() - 45;

        return response()->json([
            'ok' => true,
            'fresh' => $fresh,
            'bridge' => is_array($bridge) ? $bridge : null,
        ]);
    }

    public function browserHeartbeat(Device $device): JsonResponse
    {
        if (! $device->is_active) {
            return response()->json([
                'ok' => false,
                'message' => 'This reader is disabled.',
            ], 409);
        }

        $device->forceFill(['last_seen_at' => now()])->save();

        return response()->json(['ok' => true]);
    }

    /**
     * Operator tool: inject a tag UID as if the MFRC522 had read it.
     */
    public function simulate(Request $request, Device $device): JsonResponse
    {
        $data = $request->validate([
            'uid' => ['required', 'string', 'max:50'],
        ]);

        return response()->json($this->rfid->handleScan($device, $data['uid']));
    }
}
