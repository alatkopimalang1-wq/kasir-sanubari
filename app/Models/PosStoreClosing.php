<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PosStoreClosing extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'closing_date',
        'total_transactions',
        'total_sales',
        'cash_sales',
        'non_cash_sales',
        'qris_sales',
        'debit_sales',
        'bank_transfer_sales',
        'cash_out_drawer',
        'bank_expense',
        'expected_cash',
        'actual_cash',
        'cash_variance',
        'actual_non_cash',
        'non_cash_variance',
        'notes',
        'closed_at',
    ];

    protected $casts = [
        'closing_date' => 'date',
        'total_transactions' => 'integer',
        'total_sales' => 'decimal:2',
        'cash_sales' => 'decimal:2',
        'non_cash_sales' => 'decimal:2',
        'qris_sales' => 'decimal:2',
        'debit_sales' => 'decimal:2',
        'bank_transfer_sales' => 'decimal:2',
        'cash_out_drawer' => 'decimal:2',
        'bank_expense' => 'decimal:2',
        'expected_cash' => 'decimal:2',
        'actual_cash' => 'decimal:2',
        'cash_variance' => 'decimal:2',
        'actual_non_cash' => 'decimal:2',
        'non_cash_variance' => 'decimal:2',
        'closed_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
