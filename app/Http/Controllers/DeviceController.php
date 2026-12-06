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
