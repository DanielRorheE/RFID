<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Device extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'name',
        'token_hash',
        'mode',
        'current_borrower_id',
        'pending_item_id',
        'pending_item_at',
        'last_scan_uid',
        'last_scan_at',
        'pending_return_loan_id',
        'last_seen_at',
        'ip_address',
        'is_active',
    ];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'pending_item_at' => 'datetime',
            'last_scan_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function currentBorrower(): BelongsTo
    {
        return $this->belongsTo(Borrower::class, 'current_borrower_id');
    }

    public function pendingItem(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'pending_item_id');
    }

    public function pendingReturnLoan(): BelongsTo
    {
        return $this->belongsTo(Loan::class, 'pending_return_loan_id');
    }

    public function scans(): HasMany
    {
        return $this->hasMany(ScanEvent::class);
    }

    public function isOnline(): bool
    {
        return $this->last_seen_at && $this->last_seen_at->gt(now()->subSeconds(90));
    }
}
