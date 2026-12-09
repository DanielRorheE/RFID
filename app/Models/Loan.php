<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Loan extends Model
{
    use HasFactory;

    protected $fillable = [
        'item_id',
        'borrower_id',
        'borrowed_at',
        'due_at',
        'returned_at',
        'returned_damaged',
        'damage_notes',
        'return_requested_at',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'borrowed_at' => 'datetime',
            'due_at' => 'datetime',
            'returned_at' => 'datetime',
            'returned_damaged' => 'boolean',
            'return_requested_at' => 'datetime',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function borrower(): BelongsTo
    {
        return $this->belongsTo(Borrower::class);
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function scopeOverdue($query)
    {
        return $query->where('status', 'active')->where('due_at', '<', now());
    }

    public function isOverdue(): bool
    {
        return $this->status === 'active' && $this->due_at->isPast();
    }

    public function markReturned(): void
    {
        $this->update([
            'status' => 'returned',
            'returned_at' => now(),
            'return_requested_at' => null,
        ]);

        $this->item?->syncStatusFromLoans();
    }

    /**
     * First scan of a borrowed item: ask for a second scan to confirm return.
     */
    public function requestReturn(): void
    {
        $this->update(['return_requested_at' => now()]);
    }

    /**
     * Second scan of the same item: confirm the return.
     */
    public function confirmReturn(): void
    {
        $this->markReturned();
    }

    public function isReturnPending(?int $seconds = null): bool
    {
        $seconds ??= (int) config('rfid.return_confirm_seconds', 12);

        return $this->status === 'active'
            && $this->return_requested_at !== null
            && $this->return_requested_at->gt(now()->subSeconds($seconds));
    }
}
