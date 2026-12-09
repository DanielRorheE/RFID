<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Item extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'uid',
        'name',
        'quantity',
        'damaged_quantity',
        'category',
        'description',
        'location',
        'condition',
        'status',
        'acquired_at',
    ];

    protected function casts(): array
    {
        return [
            'acquired_at' => 'date',
            'quantity' => 'integer',
            'damaged_quantity' => 'integer',
        ];
    }

    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class);
    }

    public function activeLoan(): ?Loan
    {
        return $this->loans()->where('status', 'active')->latest('borrowed_at')->first();
    }

    public function availableQuantity(): int
    {
        if ($this->status !== 'available') {
            return 0;
        }

        return max(
            0,
            (int) $this->quantity
                - (int) $this->damaged_quantity
                - $this->loans()->where('status', 'active')->count(),
        );
    }

    public function isAvailable(): bool
    {
        return $this->availableQuantity() > 0;
    }

    public function syncStatusFromLoans(): void
    {
        if (! in_array($this->status, ['available', 'borrowed'], true)) {
            return;
        }

        $usableQuantity = max(0, (int) $this->quantity - (int) $this->damaged_quantity);
        $activeLoans = $this->loans()->where('status', 'active')->count();
        $this->update([
            'status' => $usableQuantity === 0
                ? 'maintenance'
                : ($activeLoans >= $usableQuantity ? 'borrowed' : 'available'),
        ]);
    }

    public function scopeAvailable($query)
    {
        return $query->where('status', 'available');
    }
}
