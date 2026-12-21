<?php

use App\Models\Order;
use App\Models\PosCashFlow;
use App\Models\PosCashTransfer;
use App\Models\PosFinanceExpense;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function makePosOrder(array $overrides = []): Order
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

test('pos finance report calculates all-time cash and bank balances accurately', function () {
    $user = User::factory()->owner()->create();
    $this->actingAs($user);

    // Cash sales: 100.000
    makePosOrder(['payment_method' => 'cash', 'total_amount' => 100000, 'subtotal' => 100000]);

    // Non-cash sales: QRIS 50.000 + Transfer 75.000 + Debit 25.000 = 150.000
    makePosOrder(['payment_method' => 'qris', 'total_amount' => 50000, 'subtotal' => 50000]);
    makePosOrder(['payment_method' => 'bank_transfer', 'total_amount' => 75000, 'subtotal' => 75000]);
    makePosOrder(['payment_method' => 'debit', 'total_amount' => 25000, 'subtotal' => 25000]);

    // Ignored: Web order & refunded POS order
    makePosOrder([
        'order_number' => 'SNB-WEB-999',
        'payment_method' => 'qris',
        'total_amount' => 999000,
        'payment_details' => ['source' => 'web'],
    ]);
    makePosOrder([
        'payment_method' => 'cash',
        'payment_status' => 'refunded',
        'status' => 'refunded',
        'total_amount' => 888000,
    ]);

    // Cash flows: +30.000 modal awal, -20.000 operasional
    PosCashFlow::create([
        'user_id' => $user->id,
        'type' => 'in',
        'category' => 'modal_awal',
        'amount' => 30000,
        'description' => 'Modal awal laci',
        'recorded_at' => now(),
    ]);
    PosCashFlow::create([
        'user_id' => $user->id,
        'type' => 'out',
        'category' => 'operasional',
        'amount' => 20000,
        'description' => 'Beli es batu',
        'recorded_at' => now(),
    ]);

    $response = $this->getJson('/pos/finance-report?period=all');

    $response->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('period', 'all');

    $summary = $response->json('summary');
    expect((float) $summary['cash_sales'])->toBe(100000.0);
    expect((float) $summary['cash_in'])->toBe(30000.0);
    expect((float) $summary['cash_out'])->toBe(20000.0);
    expect((float) $summary['saldo_tunai'])->toBe(110000.0);
    expect((float) $summary['qris_sales'])->toBe(50000.0);
    expect((float) $summary['transfer_sales'])->toBe(75000.0);
    expect((float) $summary['debit_sales'])->toBe(25000.0);
    expect((float) $summary['saldo_rekening'])->toBe(150000.0);
    expect((float) $summary['total_saldo'])->toBe(260000.0);
});

test('pos finance report supports this_month and custom_month period filtering', function () {
    $user = User::factory()->admin()->create();
    $this->actingAs($user);

    // Order in current month
    $currentOrder = makePosOrder([
        'payment_method' => 'qris',
        'total_amount' => 60000,
        'subtotal' => 60000,
    ]);
    $currentOrder->created_at = now();
    $currentOrder->save();

    // Order in 2025-05
    $oldOrder = makePosOrder([
        'payment_method' => 'cash',
        'total_amount' => 45000,
        'subtotal' => 45000,
    ]);
    $oldOrder->created_at = now()->setDate(2025, 5, 15);
    $oldOrder->save();

    $thisMonthRes = $this->getJson('/pos/finance-report?period=this_month');
    $thisMonthRes->assertOk();
    expect((float) $thisMonthRes->json('summary.saldo_rekening'))->toBe(60000.0);
    expect((float) $thisMonthRes->json('summary.saldo_tunai'))->toBe(0.0);

    $customMonthRes = $this->getJson('/pos/finance-report?period=custom_month&month=2025-05');
    $customMonthRes->assertOk();
    expect((float) $customMonthRes->json('summary.saldo_tunai'))->toBe(45000.0);
    expect((float) $customMonthRes->json('summary.saldo_rekening'))->toBe(0.0);
});

test('cash transfer between bank and cash adjusts balances accurately and can be deleted', function () {
    $user = User::factory()->kasir()->create();
    $this->actingAs($user);

    makePosOrder(['payment_method' => 'cash', 'total_amount' => 200000, 'subtotal' => 200000]);
    makePosOrder(['payment_method' => 'qris', 'total_amount' => 300000, 'subtotal' => 300000]);

    // 1. Transfer Rekening -> Tunai Rp 100.000
    $res1 = $this->postJson('/pos/cash-transfers', [
        'direction' => 'bank_to_cash',
        'amount' => 100000,
        'description' => 'Tarik tunai ATM',
        'date' => now()->format('Y-m-d'),
    ]);
    $res1->assertOk()->assertJsonPath('success', true);
    $transferId1 = $res1->json('transfer.id');

    $report1 = $this->getJson('/pos/finance-report?period=all')->json('summary');
    expect((float) $report1['saldo_tunai'])->toBe(300000.0);
    expect((float) $report1['saldo_rekening'])->toBe(200000.0);
    expect((float) $report1['total_saldo'])->toBe(500000.0);

    // 2. Transfer Tunai -> Rekening Rp 50.000
    $res2 = $this->postJson('/pos/cash-transfers', [
        'direction' => 'cash_to_bank',
        'amount' => 50000,
        'description' => 'Setor tunai ke BCA',
        'date' => now()->format('Y-m-d'),
    ]);
    $res2->assertOk()->assertJsonPath('success', true);

    $report2 = $this->getJson('/pos/finance-report?period=all')->json('summary');
    expect((float) $report2['saldo_tunai'])->toBe(250000.0);
    expect((float) $report2['saldo_rekening'])->toBe(250000.0);
    expect((float) $report2['total_saldo'])->toBe(500000.0);

    // 3. Delete first transfer
    $delRes = $this->deleteJson("/pos/cash-transfers/{$transferId1}");
    $delRes->assertOk()->assertJsonPath('success', true);
    expect(PosCashTransfer::find($transferId1))->toBeNull();

    $report3 = $this->getJson('/pos/finance-report?period=all')->json('summary');
    expect((float) $report3['saldo_tunai'])->toBe(150000.0);
    expect((float) $report3['saldo_rekening'])->toBe(350000.0);
    expect((float) $report3['total_saldo'])->toBe(500000.0);
});

test('finance expenses deduct from all-time cash or bank balance without affecting daily cash drawer', function () {
    $user = User::factory()->owner()->create();
    $this->actingAs($user);

    makePosOrder(['payment_method' => 'cash', 'total_amount' => 400000, 'subtotal' => 400000]);
    makePosOrder(['payment_method' => 'qris', 'total_amount' => 600000, 'subtotal' => 600000]);

    // 1. Expense paid by Tunai (cash): Rp 150.000
    $expCashRes = $this->postJson('/pos/finance-expenses', [
        'payment_source' => 'cash',
        'category' => 'bahan_baku',
        'amount' => 150000,
        'description' => 'Beli green bean tunai',
        'date' => now()->format('Y-m-d'),
    ]);
    $expCashRes->assertOk()->assertJsonPath('success', true);
    $expCashId = $expCashRes->json('expense.id');

    // 2. Expense paid by Rekening (bank): Rp 250.000
    $expBankRes = $this->postJson('/pos/finance-expenses', [
        'payment_source' => 'bank',
        'category' => 'sewa_utilitas',
        'amount' => 250000,
        'description' => 'Bayar listrik via rekening',
        'date' => now()->format('Y-m-d'),
    ]);
    $expBankRes->assertOk()->assertJsonPath('success', true);

    // Check finance report balances
    $report = $this->getJson('/pos/finance-report?period=all')->json('summary');
    expect((float) $report['finance_expense_cash'])->toBe(150000.0);
    expect((float) $report['finance_expense_bank'])->toBe(250000.0);
    expect((float) $report['finance_expense_total'])->toBe(400000.0);
    expect((float) $report['saldo_tunai'])->toBe(250000.0);
    expect((float) $report['saldo_rekening'])->toBe(350000.0);
    expect((float) $report['total_saldo'])->toBe(600000.0);

    // Verify daily cash drawer (/pos/cash-flows) is NOT affected
    $dailyDrawer = $this->getJson('/pos/cash-flows?period=daily')->json('summary');
    expect((float) $dailyDrawer['total_out'])->toBe(0.0);
    expect((float) $dailyDrawer['net_cash'])->toBe(400000.0);

    // 3. Delete cash expense and verify balance reverts
    $delRes = $this->deleteJson("/pos/finance-expenses/{$expCashId}");
    $delRes->assertOk()->assertJsonPath('success', true);
    expect(PosFinanceExpense::find($expCashId))->toBeNull();

    $reportAfterDelete = $this->getJson('/pos/finance-report?period=all')->json('summary');
    expect((float) $reportAfterDelete['saldo_tunai'])->toBe(400000.0);
    expect((float) $reportAfterDelete['saldo_rekening'])->toBe(350000.0);
});

test('finance expenses are included in profit and loss report expenses and net profit calculation', function () {
    $owner = User::factory()->owner()->create();
    $this->actingAs($owner);

    makePosOrder(['payment_method' => 'cash', 'total_amount' => 500000, 'subtotal' => 500000]);

    PosFinanceExpense::create([
        'user_id' => $owner->id,
        'payment_source' => 'cash',
        'category' => 'bahan_baku',
        'amount' => 100000,
        'description' => 'Beli susu UHT',
        'recorded_at' => now(),
    ]);

    PosFinanceExpense::create([
        'user_id' => $owner->id,
        'payment_source' => 'bank',
        'category' => 'sewa_utilitas',
        'amount' => 150000,
        'description' => 'Bayar internet',
        'recorded_at' => now(),
    ]);

    $res = $this->getJson('/pos/profit-loss?period=this_month');
    $res->assertOk()->assertJsonPath('success', true);

    $pl = $res->json('profit_loss');
    expect((float) $pl['summary']['total_expenses'])->toBe(250000.0);
    expect((float) $pl['summary']['net_profit'])->toBe(250000.0);
    expect(count($pl['expenses']))->toBe(2);
});
