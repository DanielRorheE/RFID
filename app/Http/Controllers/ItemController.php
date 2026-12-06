<?php

namespace App\Http\Controllers;

use App\Models\Item;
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

    public function create(): View
    {
        return view('items.form', ['item' => new Item()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateItem($request);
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
        $item->update($this->validateItem($request, $item));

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
}
