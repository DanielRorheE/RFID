<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\RfidService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ScanController extends Controller
{
    public function __construct(private readonly RfidService $rfid)
    {
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'uid' => ['required', 'string', 'max:50'],
        ]);

        $device = $request->attributes->get('device');

        return response()->json($this->rfid->handleScan($device, $data['uid']));
    }

    public function test(Request $request): JsonResponse
    {
        $device = $request->attributes->get('device');

        return response()->json([
            'ok' => true,
            'message' => 'Device authenticated',
            'device' => $device?->code,
            'mode' => $device?->mode,
        ]);
    }
}
