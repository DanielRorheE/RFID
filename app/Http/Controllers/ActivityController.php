<?php

namespace App\Http\Controllers;

use App\Models\ScanEvent;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ActivityController extends Controller
{
    public function index(Request $request): View
    {
        $result = (string) $request->input('result', '');

        $events = ScanEvent::with('device')
            ->when($result === 'success', fn ($q) => $q->where('success', true))
            ->when($result === 'rejected', fn ($q) => $q->where('success', false))
            ->latest('created_at')
            ->paginate(20)
            ->withQueryString();

        return view('activity.index', compact('events', 'result'));
    }
}
