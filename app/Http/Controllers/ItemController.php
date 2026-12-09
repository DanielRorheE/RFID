<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\Borrower;
use App\Services\RfidService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ItemController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->input('search', ''));
        $status = (string) $request->input('status', '');

        $items = Item::query()
            ->when($search !== '', fn ($q) => $q->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('uid', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%");
            }))
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('items.index', compact('items', 'search', 'status'));
    }

    public function create(Request $request): View
    {
        $uid = RfidService::normalizeUid((string) $request->query('uid', ''));

        return view('items.form', ['item' => new Item(['uid' => $uid])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['uid' => $this->normalizeOptionalUid($request->input('uid'))]);
        $request->merge(['quantity' => $request->input('quantity', 1)]);
        $data = $this->validateItem($request);
        $uid = $data['uid'] ?? null;
        if ($uid && Borrower::where('tag_uid', $uid)->exists()) {
            return back()->withErrors(['uid' => 'This UID is already assigned to a borrower.'])->withInput();
        }
        $data['code'] = $data['code'] ?: $this->nextCode('ITM-');

        Item::create($data);

        return redirect()->route('items.index')->with('success', 'Item created successfully.');
    }

    public function show(Item $item): RedirectResponse
    {
        return redirect()->route('items.edit', $item);
    }

    public function edit(Item $item): View
    {
        return view('items.form', compact('item'));
    }

    public function update(Request $request, Item $item): RedirectResponse
    {
        $request->merge(['uid' => $this->normalizeOptionalUid($request->input('uid'))]);
        $request->merge(['quantity' => $request->input('quantity', $item->quantity)]);
        $data = $this->validateItem($request, $item);
        $uid = $data['uid'] ?? null;
        if ($uid && Borrower::where('tag_uid', $uid)->exists()) {
            return back()->withErrors(['uid' => 'This UID is already assigned to a borrower.'])->withInput();
        }
        $activeLoans = $item->loans()->where('status', 'active')->count();
        if ($data['quantity'] < $activeLoans + (int) $item->damaged_quantity) {
            return back()->withErrors(['quantity' => 'Stock quantity cannot be less than the number of active loans plus damaged units.'])->withInput();
        }
        $quantityChanged = (int) $item->quantity !== (int) $data['quantity'];
        $item->update($data);
        if ($quantityChanged) {
            $item->syncStatusFromLoans();
        }

        return redirect()->route('items.index')->with('success', 'Item updated successfully.');
    }

    public function destroy(Item $item): RedirectResponse
    {
        if ($item->activeLoan()) {
            return back()->with('error', 'This item is currently borrowed and cannot be deleted.');
        }

        $item->delete();

        return redirect()->route('items.index')->with('success', 'Item deleted.');
    }

    private function validateItem(Request $request, ?Item $item = null): array
    {
        return $request->validate([
            'code' => ['nullable', 'string', 'max:50', 'unique:items,code'.($item ? ','.$item->id : '')],
            'uid' => ['nullable', 'string', 'max:50', 'unique:items,uid'.($item ? ','.$item->id : '')],
            'name' => ['required', 'string', 'max:150'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'category' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:1000'],
            'location' => ['nullable', 'string', 'max:120'],
            'condition' => ['required', 'in:excellent,good,fair,poor'],
            'status' => ['required', 'in:available,borrowed,maintenance,lost'],
            'acquired_at' => ['nullable', 'date'],
        ]);
    }

    private function nextCode(string $prefix): string
    {
        $last = Item::where('code', 'like', $prefix.'%')->orderByDesc('code')->value('code');
        $number = $last ? (int) substr($last, strlen($prefix)) + 1 : 1;

        return $prefix.str_pad((string) $number, 4, '0', STR_PAD_LEFT);
    }

    private function normalizeOptionalUid(mixed $uid): mixed
    {
        if (! is_string($uid)) {
            return $uid;
        }

        $normalized = RfidService::normalizeUid((string) $uid);

        return $normalized !== '' ? $normalized : null;
    }
}
