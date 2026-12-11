<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_finance_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('payment_source', ['cash', 'bank'])->default('cash');
            $table->string('category')->default('operasional');
            $table->decimal('amount', 14, 2)->default(0);
            $table->text('description')->nullable();
            $table->timestamp('recorded_at')->useCurrent();
            $table->timestamps();

            $table->index(['payment_source', 'recorded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_finance_expenses');
    }
};
