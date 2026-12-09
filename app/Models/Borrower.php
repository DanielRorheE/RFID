<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Borrower extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'name',
        'email',
        'department',
        'tag_uid',
        'phone',
        'type',
        'is_banned',
    ];

    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class);
    }

    public function activeLoans(): HasMany
    {
        return $this->loans()->where('status', 'active');
    }

    public function displayId(): int
    {
        return max(0, (int) $this->getKey() - 1);
    }

    protected function casts(): array
    {
        return [
            'is_banned' => 'boolean',
        ];
    }
}
