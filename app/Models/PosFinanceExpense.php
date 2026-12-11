<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PosFinanceExpense extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'payment_source',
        'category',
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

    public function getPaymentSourceLabelAttribute(): string
    {
        return $this->payment_source === 'bank' ? 'Rekening' : 'Tunai';
    }

    public function getCategoryLabelAttribute(): string
    {
        return match ($this->category) {
            'operasional' => 'Operasional Toko',
            'bahan_baku' => 'Bahan Baku & Stok',
            'gaji' => 'Gaji & Upah Staf',
            'sewa_utilitas' => 'Sewa, Listrik, Air & Internet',
            'peralatan' => 'Peralatan & Perawatan',
            'lainnya' => 'Pengeluaran Lainnya',
            default => ucfirst(str_replace('_', ' ', (string) $this->category)),
        };
    }
}
