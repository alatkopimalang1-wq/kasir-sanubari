<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_cash_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('direction', ['bank_to_cash', 'cash_to_bank']);
            $table->decimal('amount', 14, 2)->default(0);
            $table->text('description')->nullable();
            $table->timestamp('recorded_at')->useCurrent();
            $table->timestamps();

            $table->index(['direction', 'recorded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_cash_transfers');
    }
};
