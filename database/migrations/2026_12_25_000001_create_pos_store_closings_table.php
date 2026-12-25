<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_store_closings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->date('closing_date');
            $table->integer('total_transactions')->default(0);
            $table->decimal('total_sales', 14, 2)->default(0);
            $table->decimal('cash_sales', 14, 2)->default(0);
            $table->decimal('non_cash_sales', 14, 2)->default(0);
            $table->decimal('qris_sales', 14, 2)->default(0);
            $table->decimal('debit_sales', 14, 2)->default(0);
            $table->decimal('bank_transfer_sales', 14, 2)->default(0);
            $table->decimal('cash_out_drawer', 14, 2)->default(0);
            $table->decimal('bank_expense', 14, 2)->default(0);
            $table->decimal('expected_cash', 14, 2)->default(0);
            $table->decimal('actual_cash', 14, 2)->default(0);
            $table->decimal('cash_variance', 14, 2)->default(0);
            $table->decimal('actual_non_cash', 14, 2)->default(0);
            $table->decimal('non_cash_variance', 14, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamp('closed_at')->useCurrent();
            $table->timestamps();

            $table->index(['closing_date', 'closed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_store_closings');
    }
};
