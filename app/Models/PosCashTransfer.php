<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PosCashTransfer extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'direction',
        'amount',
        'description',
        'recorded_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'recorded_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getDirectionLabelAttribute(): string
    {
        return $this->direction === 'bank_to_cash'
            ? 'Rekening → Tunai'
            : 'Tunai → Rekening';
    }
}
