<?php

use App\Models\Lookups\Role;
use App\Models\User;

beforeEach(function () {
    seedStore();
    $this->branch = makeStore();
    $this->owner = makeOwner();
    $this->manager = makeManager(mainStore());
    $this->actingAs($this->manager);
});

it('keeps a manager away from the Owner’s account', function (string $method, string $path, array $body) {
    $before = $this->owner->fresh()->getAttributes();

    $this->json($method, "/api/v1/users/{$this->owner->id}{$path}", $body)->assertForbidden();

    expect($this->owner->fresh()->getAttributes())->toBe($before);
})->with([
    'reset the password' => ['POST', '/reset-password', []],
    'set the PIN' => ['PUT', '/pin', ['pin' => '7391']],
    'take over the email' => ['PATCH', '', ['email' => 'manager@evil.test']],
    'demote' => ['PATCH', '', ['role' => 'clerk']],
    'deactivate' => ['PATCH', '', ['is_active' => false]],
]);

it('does not let a manager become or make an Owner', function () {
    $this->patchJson("/api/v1/users/{$this->manager->id}", ['role' => 'owner'])->assertForbidden();
    $this->postJson('/api/v1/users', ['name' => 'Bea', 'username' => 'bea', 'role' => 'owner', 'pin' => '7391', 'store_ids' => []])->assertForbidden();

    expect($this->manager->fresh()->role)->toBe('manager')->and(User::query()->where('username', 'bea')->exists())->toBeFalse();
});

it('does not let a manager give a role more than they have', function () {
    $this->postJson('/api/v1/roles', ['name' => 'Boss', 'permissions' => ['use-pos', 'view-all-stores']])->assertForbidden();
    $this->patchJson('/api/v1/roles/manager', ['permissions' => ['manage-users', 'view-all-stores']])->assertForbidden();
    $this->patchJson('/api/v1/roles/clerk', ['permissions' => ['use-pos', 'view-all-stores']])->assertForbidden();

    expect(Role::query()->whereKey('boss')->exists())->toBeFalse();
});

it('does not let a manager turn a stronger role back on', function () {
    $auditor = Role::query()->create(['code' => 'auditor', 'name' => 'Auditor', 'is_active' => false]);
    $auditor->permissions()->sync(['view-all-stores']);

    $this->patchJson('/api/v1/roles/auditor', ['is_active' => true])->assertForbidden();
    $this->deleteJson('/api/v1/roles/auditor')->assertForbidden();
});

it('lets a manager only give or take away their own stores', function () {
    $both = User::factory()->inStores(mainStore(), $this->branch)->create();

    $this->postJson('/api/v1/users', ['name' => 'Bea', 'username' => 'bea', 'role' => 'clerk', 'store_ids' => [$this->branch->id]])->assertForbidden();
    $this->patchJson("/api/v1/users/{$both->id}", ['store_ids' => [mainStore()->id]])->assertForbidden();
    $this->patchJson("/api/v1/users/{$both->id}", ['store_ids' => [$this->branch->id]])->assertOk();
});

it('still lets a manager run their clerks and employees', function () {
    $clerk = makeClerk();

    $this->postJson('/api/v1/users', ['name' => 'Bea', 'username' => 'bea', 'role' => 'clerk', 'store_ids' => [mainStore()->id]])->assertCreated();
    $this->postJson('/api/v1/users', ['name' => 'Rey', 'mobile' => '09178001122', 'login_pin' => '739152', 'role' => 'employee', 'store_ids' => [mainStore()->id]])->assertCreated();
    $this->postJson("/api/v1/users/{$clerk->id}/reset-password")->assertOk();
    $this->patchJson('/api/v1/roles/clerk', ['permissions' => ['use-pos', 'view-own-sales']])->assertOk();
});
