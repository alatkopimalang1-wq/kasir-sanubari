<?php

use App\Models\Order;
use App\Models\PosFinanceExpense;
use App\Models\PosStoreClosing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function makeClosingOrder(array $overrides = []): Order
{
    return Order::create(array_merge([
        'order_number' => 'POS-'.uniqid(),
        'customer_name' => 'Pelanggan POS',
        'customer_phone' => '081234567890',
        'customer_address' => 'Toko Fisik / POS Kasir',
        'subtotal' => 50000,
        'total_amount' => 50000,
        'payment_method' => 'cash',
        'payment_status' => 'paid',
        'status' => 'completed',
        'payment_details' => ['source' => 'pos'],
    ], $overrides));
}

test('store closing endpoint calculates daily sales, payment breakdown, expenses, and expected cash', function () {
    $user = User::factory()->kasir()->create();
    $this->actingAs($user);

    $today = now()->format('Y-m-d');

    // 1 cash order: 70.000
    makeClosingOrder(['payment_method' => 'cash', 'total_amount' => 70000, 'subtotal' => 70000]);

    // 2 QRIS orders: 500.000 + 178.000 = 678.000
    makeClosingOrder(['payment_method' => 'qris', 'total_amount' => 500000, 'subtotal' => 500000]);
    makeClosingOrder(['payment_method' => 'qris', 'total_amount' => 178000, 'subtotal' => 178000]);

    // 1 bank expense: 20.000, 1 cash expense: 10.000
    PosFinanceExpense::create([
        'user_id' => $user->id,
        'payment_source' => 'cash',
        'category' => 'operasional',
        'amount' => 10000,
        'description' => 'Beli es batu',
        'recorded_at' => now(),
    ]);
    PosFinanceExpense::create([
        'user_id' => $user->id,
        'payment_source' => 'bank',
        'category' => 'operasional',
        'amount' => 20000,
        'description' => 'Biaya admin',
        'recorded_at' => now(),
    ]);

    $res = $this->getJson("/pos/store-closing?date={$today}");
    $res->assertOk()->assertJsonPath('success', true);

    $s = $res->json('summary');
    expect((int) $s['total_transactions'])->toBe(3);
    expect((float) $s['total_sales'])->toBe(748000.0);
    expect((float) $s['cash_sales'])->toBe(70000.0);
    expect((float) $s['qris_sales'])->toBe(678000.0);
    expect((float) $s['non_cash_sales'])->toBe(678000.0);
    expect((float) $s['cash_out_drawer'])->toBe(10000.0);
    expect((float) $s['bank_expense'])->toBe(20000.0);
    expect((float) $s['total_kas_keluar'])->toBe(30000.0);
    expect((float) $s['expected_cash'])->toBe(60000.0);
});

test('cashier can save and delete store closing recap with variance calculation', function () {
    $user = User::factory()->owner()->create();
    $this->actingAs($user);

    $today = now()->format('Y-m-d');

    makeClosingOrder(['payment_method' => 'cash', 'total_amount' => 100000, 'subtotal' => 100000]);
    makeClosingOrder(['payment_method' => 'debit', 'total_amount' => 250000, 'subtotal' => 250000]);

    $postRes = $this->postJson('/pos/store-closing', [
        'date' => $today,
        'actual_cash' => 105000,
        'actual_non_cash' => 250000,
        'notes' => 'Shift malam selesai, ada kelebihan Rp 5.000',
    ]);

    $postRes->assertOk()->assertJsonPath('success', true);
    $closing = $postRes->json('closing');

    expect((float) $closing['expected_cash'])->toBe(100000.0);
    expect((float) $closing['actual_cash'])->toBe(105000.0);
    expect((float) $closing['cash_variance'])->toBe(5000.0);
    expect((float) $closing['non_cash_variance'])->toBe(0.0);

    $delRes = $this->deleteJson("/pos/store-closing/{$closing['id']}");
    $delRes->assertOk()->assertJsonPath('success', true);
    expect(PosStoreClosing::find($closing['id']))->toBeNull();
});
