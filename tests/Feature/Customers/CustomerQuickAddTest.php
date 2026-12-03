<?php

use App\Models\Customer;
use App\Models\Sale;

beforeEach(function () {
    seedStore();
});

it('lets a clerk find customers by name or phone and see only what they may charge', function () {
    actingAsClerk();
    $green = Customer::factory()->withCredit(50000)->create(['name' => 'Greenfield Contractors', 'phone' => '0917 555 0142']);
    Sale::factory()->for($green)->create(['total' => 11500, 'balance_due' => 11500, 'payment_method' => 'account', 'due_date' => today()->addDays(5)]);

    $this->getJson('/api/v1/customers?search=09175550142')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.available_credit', 38500)
        ->assertJsonPath('data.0.status', 'good_standing')
        ->assertJsonMissingPath('data.0.balance')
        ->assertJsonMissingPath('data.0.credit_limit');
});

it('shows balances and counts to the owner and puts walk-in first', function () {
    actingAsOwner();
    $dmc = Customer::factory()->withCredit(20000, 15)->create(['name' => 'D. M. Cruz']);
    Sale::factory()->for($dmc)->create(['total' => 19200, 'balance_due' => 19200, 'payment_method' => 'account', 'due_date' => today()->subDays(6)]);

    $this->getJson('/api/v1/customers')
        ->assertJsonPath('data.0.is_system', true)
        ->assertJsonPath('data.1.balance', 19200)
        ->assertJsonPath('data.1.overdue', 19200)
        ->assertJsonPath('data.1.status', 'on_hold')
        ->assertJsonPath('meta.counts.overdue', 1);
});

it('quick-adds a customer without credit, whatever the clerk sends', function () {
    actingAsClerk();

    $this->postJson('/api/v1/customers', ['name' => 'Ramon Cruz', 'type' => 'individual', 'phone' => '0917 000 1111', 'credit_limit' => 99999])
        ->assertCreated()
        ->assertJsonPath('has_credit', false);

    $this->postJson('/api/v1/customers', ['type' => 'system'])->assertJsonValidationErrors(['name', 'type']);
});
