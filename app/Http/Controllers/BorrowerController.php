<?php

namespace App\Http\Controllers;

use App\Models\Borrower;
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

    public function create(): View
    {
        return view('borrowers.form', ['borrower' => new Borrower()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateBorrower($request);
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
        $borrower->update($this->validateBorrower($request, $borrower));

        return redirect()->route('borrowers.index')->with('success', 'Borrower updated successfully.');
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
}
