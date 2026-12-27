<?php

use App\Models\AuditLog;
use App\Models\User;

beforeEach(function () {
    seedStore();
    $this->owner = actingAsOwner();
});

it('adds an employee who signs in with a mobile number and PIN', function () {
    $this->postJson('/api/v1/users', [
        'name' => 'Rey Mendoza', 'role' => 'employee', 'mobile' => '+63 917 800 1122', 'login_pin' => '471555',
        'emergency_contact_name' => 'Nena Mendoza', 'emergency_contact_mobile' => '0918 200 3344', 'notes' => 'Forklift licence',
    ])
        ->assertCreated()
        ->assertJsonPath('temporary_password', null)
        ->assertJsonPath('data.mobile', '09178001122')
        ->assertJsonPath('data.username', null)
        ->assertJsonPath('data.has_app_login', true)
        ->assertJsonPath('data.must_change_password', true)
        ->assertJsonPath('data.emergency_contact_name', 'Nena Mendoza')
        ->assertJsonPath('data.notes', 'Forklift licence');

    $this->postJson('/api/v1/login/pin', ['mobile' => '09178001122', 'pin' => '471555'])->assertOk();
});

it('puts an employee on record without an app login', function () {
    $this->postJson('/api/v1/users', ['name' => 'Rey Mendoza', 'role' => 'employee'])
        ->assertCreated()
        ->assertJsonPath('data.has_app_login', false);
});

it('checks the fields of an employee', function (array $payload, string $field) {
    makeEmployee(['mobile' => '09170000001']);

    $this->postJson('/api/v1/users', ['name' => 'Rey', 'role' => 'employee', 'mobile' => '09178001122', 'login_pin' => '471555', ...$payload])
        ->assertJsonValidationErrors([$field]);
})->with([
    'login without a mobile number' => [['mobile' => null], 'mobile'],
    'landline' => [['mobile' => '02 8123 4567'], 'mobile'],
    'number of someone else' => [['mobile' => '0917 000 0001'], 'mobile'],
    'four digits' => [['login_pin' => '4715'], 'login_pin'],
    'role as a list' => [['role' => ['employee']], 'role'],
]);

it('keeps emergency contact and notes for every role', function () {
    $clerk = makeClerk();

    $this->patchJson("/api/v1/users/{$clerk->id}", ['emergency_contact_name' => 'Tess', 'emergency_contact_mobile' => '0918', 'notes' => 'Weekends off'])
        ->assertOk()
        ->assertJsonPath('emergency_contact_name', 'Tess')
        ->assertJsonPath('notes', 'Weekends off');
});

it('gives a new PIN and takes the login away, without logging the PIN', function () {
    $employee = makeEmployee();
    $password = $employee->password;

    $this->patchJson("/api/v1/users/{$employee->id}", ['login_pin' => '471555'])->assertOk()->assertJsonPath('must_change_password', true);
    expect(Hash::check('471555', $employee->fresh()->login_pin))->toBeTrue()
        ->and($employee->fresh()->password)->not->toBe($password);

    $this->patchJson("/api/v1/users/{$employee->id}", ['login_pin' => null])->assertOk()->assertJsonPath('has_app_login', false);

    expect(AuditLog::query()->pluck('action')->all())->toBe(['user.login_pin_set', 'user.app_login_removed'])
        ->and(AuditLog::query()->get()->toJson())->not->toContain('471555');
});

it('leaves the PIN alone when other details change', function () {
    $employee = makeEmployee();

    $this->patchJson("/api/v1/users/{$employee->id}", ['name' => 'Rey M.'])->assertOk()->assertJsonPath('has_app_login', true)->assertJsonPath('must_change_password', false);
});

it('needs a mobile number as long as there is a login', function () {
    $employee = makeEmployee();

    $this->patchJson("/api/v1/users/{$employee->id}", ['mobile' => null])->assertJsonValidationErrors(['mobile']);
    $this->patchJson("/api/v1/users/{$employee->id}", ['mobile' => null, 'login_pin' => null])->assertOk();
});

it('refuses to move someone between a PIN role and a password role, or to give an employee a password', function () {
    $employee = makeEmployee();
    $clerk = makeClerk();

    $this->patchJson("/api/v1/users/{$employee->id}", ['role' => 'clerk'])->assertJsonValidationErrors(['role']);
    $this->patchJson("/api/v1/users/{$clerk->id}", ['role' => 'employee'])->assertJsonValidationErrors(['role']);
    $this->postJson("/api/v1/users/{$employee->id}/reset-password")->assertUnprocessable();

    expect(User::query()->whereKey($employee->id)->value('role'))->toBe('employee');
});

it('never lets a PIN role into the counter or the back office', function () {
    $this->patchJson('/api/v1/roles/employee', ['permissions' => ['use-time-clock', 'manage-users']])->assertUnprocessable();
    $this->patchJson('/api/v1/roles/employee', ['permissions' => ['use-time-clock'], 'name' => 'Crew'])->assertOk();
});

it('keeps employees out of everything but the time clock', function () {
    actingAsEmployee();

    foreach (['users', 'roles', 'products', 'sales', 'customers', 'dashboard', 'reports', 'purchase-orders', 'held-sales', 'stock/movements', 'time-records', 'exports'] as $path) {
        $this->getJson("/api/v1/{$path}")->assertForbidden();
    }

    $this->postJson('/api/v1/authorizations', ['pin' => '1234', 'action' => 'void', 'reason' => 'x'])->assertForbidden();
});
