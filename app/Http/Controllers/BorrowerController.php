<?php

namespace App\Http\Controllers;

use App\Models\Borrower;
use App\Models\Item;
use App\Services\RfidService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BorrowerController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->input('search', ''));

        $borrowers = Borrower::query()
            ->when($search !== '', fn ($q) => $q->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('tag_uid', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            }))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('borrowers.index', compact('borrowers', 'search'));
    }

    public function create(Request $request): View
    {
        $uid = RfidService::normalizeUid((string) $request->query('tag_uid', ''));

        return view('borrowers.form', ['borrower' => new Borrower(['tag_uid' => $uid])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['tag_uid' => $this->normalizeOptionalUid($request->input('tag_uid'))]);
        $data = $this->validateBorrower($request);
        $tagUid = $data['tag_uid'] ?? null;
        if ($tagUid && Item::where('uid', $tagUid)->exists()) {
            return back()->withErrors(['tag_uid' => 'This UID is already assigned to an item.'])->withInput();
        }
        $data['code'] = $data['code'] ?: $this->nextCode();

        Borrower::create($data);

        return redirect()->route('borrowers.index')->with('success', 'Borrower registered successfully.');
    }

    public function show(Borrower $borrower): RedirectResponse
    {
        return redirect()->route('borrowers.edit', $borrower);
    }

    public function edit(Borrower $borrower): View
    {
        return view('borrowers.form', compact('borrower'));
    }

    public function update(Request $request, Borrower $borrower): RedirectResponse
    {
        $request->merge(['tag_uid' => $this->normalizeOptionalUid($request->input('tag_uid'))]);
        $data = $this->validateBorrower($request, $borrower);
        $tagUid = $data['tag_uid'] ?? null;
        if ($tagUid && Item::where('uid', $tagUid)->exists()) {
            return back()->withErrors(['tag_uid' => 'This UID is already assigned to an item.'])->withInput();
        }
        $borrower->update($data);

        return redirect()->route('borrowers.index')->with('success', 'Borrower updated successfully.');
    }

    public function setBanStatus(Request $request, Borrower $borrower): RedirectResponse
    {
        $data = $request->validate([
            'is_banned' => ['required', 'boolean'],
        ]);

        $borrower->update(['is_banned' => (bool) $data['is_banned']]);

        return back()->with(
            'success',
            $borrower->is_banned
                ? 'Borrower banned from new checkouts. Existing items can still be returned.'
                : 'Borrower unbanned and able to check out items again.',
        );
    }

    public function destroy(Borrower $borrower): RedirectResponse
    {
        if ($borrower->activeLoans()->exists()) {
            return back()->with('error', 'This borrower has active loans and cannot be deleted.');
        }

        $borrower->delete();

        return redirect()->route('borrowers.index')->with('success', 'Borrower removed.');
    }

    private function validateBorrower(Request $request, ?Borrower $borrower = null): array
    {
        return $request->validate([
            'code' => ['nullable', 'string', 'max:50', 'unique:borrowers,code'.($borrower ? ','.$borrower->id : '')],
            'name' => ['required', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:150', 'unique:borrowers,email'.($borrower ? ','.$borrower->id : '')],
            'department' => ['nullable', 'string', 'max:120'],
            'tag_uid' => ['nullable', 'string', 'max:50', 'unique:borrowers,tag_uid'.($borrower ? ','.$borrower->id : '')],
            'phone' => ['nullable', 'string', 'max:40'],
            'type' => ['required', 'in:student,staff,guest'],
        ]);
    }

    private function nextCode(): string
    {
        $last = Borrower::where('code', 'like', 'BRW-%')->orderByDesc('code')->value('code');
        $number = $last ? (int) substr($last, 4) + 1 : 1;

        return 'BRW-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT);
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
