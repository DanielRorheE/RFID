<?php

namespace App\Http\Controllers;

use App\Models\Device;
use App\Services\RfidService;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(private readonly RfidService $rfid)
    {
    }

    public function index(): View
    {
        $stats = $this->rfid->stats();
        $activity = $this->rfid->activity(8);
        $devices = Device::with('currentBorrower')->get();

        return view('dashboard', compact('stats', 'activity', 'devices'));
    }

    public function live(): JsonResponse
    {
        return response()->json([
            'stats' => $this->rfid->stats(),
            'activity' => $this->rfid->activity(8)->map(fn (array $row): array => [
                'id' => $row['id'],
                'title' => $row['title'],
                'subtitle' => $row['subtitle'],
                'time' => $row['time']?->diffForHumans(),
                'tone' => $row['tone'],
            ]),
        ]);
    }
}
