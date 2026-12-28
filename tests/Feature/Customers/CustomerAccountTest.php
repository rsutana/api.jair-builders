<?php

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Sale;

beforeEach(function () {
    seedStore();
    $this->owner = actingAsOwner();
    $this->green = Customer::factory()->withCredit(50000, 30)->create(['name' => 'Greenfield Contractors']);
    $this->old = Sale::factory()->for($this->green)->create(['number' => 'INV-2026-00341', 'payment_method' => 'account', 'total' => 6500, 'balance_due' => 6500, 'due_date' => today()->subDays(3), 'created_at' => now()->subDays(33)]);
    $this->mid = Sale::factory()->for($this->green)->create(['number' => 'INV-2026-00362', 'payment_method' => 'account', 'total' => 5000, 'balance_due' => 5000, 'due_date' => today()->addDays(13)]);
    $this->new = Sale::factory()->for($this->green)->create(['number' => 'INV-2026-00380', 'payment_method' => 'account', 'total' => 22624, 'balance_due' => 22624, 'due_date' => today()->addDays(30)]);
});

it('shows the account with invoices, days late and activity', function () {
    $this->getJson("/api/v1/customers/{$this->green->id}")
        ->assertOk()
        ->assertJsonPath('balance', 34124)
        ->assertJsonPath('overdue', 6500)
        ->assertJsonPath('available_credit', 15876)
        ->assertJsonPath('status', 'overdue')
        ->assertJsonPath('invoices.0.number', 'INV-2026-00341')
        ->assertJsonPath('invoices.0.days_late', 3)
        ->assertJsonPath('invoices.0.at', $this->old->created_at->toIso8601String())
        ->assertJsonCount(3, 'activity');
});

it('lists recent sales and payments, newest first, with their number and how they were paid', function () {
    $this->travel(1)->hours();
    Sale::factory()->for($this->green)->create(['number' => 'INV-2026-00390', 'payment_method' => 'cash', 'total' => 336, 'status' => 'voided']);
    $this->travel(1)->hours();
    $this->postJson("/api/v1/customers/{$this->green->id}/payments", ['amount' => 8000, 'method' => 'check', 'reference' => 'BDO 0012'])->assertCreated();

    $this->getJson("/api/v1/customers/{$this->green->id}")
        ->assertOk()
        ->assertJsonPath('activity.0.number', 'PAY-MAIN-'.now()->year.'-00001')
        ->assertJsonPath('activity.0.label', 'Payment · Check BDO 0012')
        ->assertJsonPath('activity.0.amount', -8000)
        ->assertJsonPath('activity.0.is_voided', false)
        ->assertJsonPath('activity.1.number', 'INV-2026-00390')
        ->assertJsonPath('activity.1.label', 'Cash')
        ->assertJsonPath('activity.1.is_voided', true)
        ->assertJsonPath('activity.2.label', 'Charged to account');
});

it('keeps the latest 30 sales and payments', function () {
    $walkIn = Customer::factory()->create();
    foreach (range(1, 32) as $day) {
        Sale::factory()->for($walkIn)->create(['number' => 'INV-DAY-'.$day, 'created_at' => now()->subDays(40 - $day)]);
    }

    $this->getJson("/api/v1/customers/{$walkIn->id}")
        ->assertOk()
        ->assertJsonCount(30, 'activity')
        ->assertJsonPath('activity.0.number', 'INV-DAY-32')
        ->assertJsonPath('activity.29.number', 'INV-DAY-3');
});

it('previews and posts a payment applied oldest invoice first', function () {
    $this->postJson("/api/v1/customers/{$this->green->id}/payments", ['amount' => 8000, 'preview' => true])
        ->assertOk()
        ->assertJsonPath('allocations.0.applied', 6500)
        ->assertJsonPath('allocations.1.applied', 1500)
        ->assertJsonPath('allocations.1.remaining', 3500)
        ->assertJsonPath('allocations.2.applied', 0);

    $this->postJson("/api/v1/customers/{$this->green->id}/payments", ['amount' => 8000, 'method' => 'check', 'reference' => 'BDO 0012'])
        ->assertCreated()
        ->assertJsonPath('number', 'PAY-MAIN-'.now()->year.'-00001')
        ->assertJsonPath('customer.balance', 26124)
        ->assertJsonPath('customer.overdue', 0)
        ->assertJsonCount(2, 'data.allocations');

    expect((float) $this->old->fresh()->balance_due)->toBe(0.0)
        ->and((float) $this->mid->fresh()->balance_due)->toBe(3500.0);
});

it('refuses a payment above the balance or without a method', function () {
    $this->postJson("/api/v1/customers/{$this->green->id}/payments", ['amount' => 40000, 'method' => 'cash'])->assertUnprocessable();
    $this->postJson("/api/v1/customers/{$this->green->id}/payments", ['amount' => 100])->assertJsonValidationErrors(['method']);
});

it('changes the credit limit and terms with an audit entry', function () {
    $this->patchJson("/api/v1/customers/{$this->green->id}/credit", ['credit_limit' => 30000, 'terms_days' => 15])
        ->assertOk()
        ->assertJsonPath('credit_limit', 30000)
        ->assertJsonPath('terms_label', 'Net 15')
        ->assertJsonPath('available_credit', 0);

    $audit = AuditLog::query()->sole();
    expect($audit->action)->toBe('customer.credit')
        ->and($audit->old_values)->toBe(['credit_limit' => 50000, 'terms_days' => 30]);
});

it('turns a customer to cash only when the limit goes to zero', function () {
    $this->patchJson("/api/v1/customers/{$this->green->id}/credit", ['credit_limit' => 0])
        ->assertOk()
        ->assertJsonPath('terms_label', 'Cash only')
        ->assertJsonPath('has_credit', false);
});

it('never gives the walk-in customer credit and keeps it read-only', function () {
    $walkIn = Customer::walkIn();

    $this->patchJson("/api/v1/customers/{$walkIn->id}/credit", ['credit_limit' => 1000, 'terms_days' => 30])->assertUnprocessable();
    $this->patchJson("/api/v1/customers/{$walkIn->id}", ['name' => 'x'])->assertUnprocessable();
});

it('summarises receivables on the list', function () {
    $this->getJson('/api/v1/customers')
        ->assertJsonPath('meta.totals.owed', 34124)
        ->assertJsonPath('meta.totals.overdue', 6500)
        ->assertJsonPath('meta.totals.accounts_with_balance', 1);
});

it('keeps account screens owner-only', function () {
    actingAsClerk();

    $this->getJson("/api/v1/customers/{$this->green->id}")->assertForbidden();
    $this->patchJson("/api/v1/customers/{$this->green->id}/credit", ['credit_limit' => 1])->assertForbidden();
    $this->postJson("/api/v1/customers/{$this->green->id}/payments", ['amount' => 1, 'method' => 'cash'])->assertForbidden();
    $this->getJson('/api/v1/customers')->assertJsonPath('meta.totals', null);
});
