<?php

use App\Jobs\ExportStoreData;
use App\Models\AuditLog;
use App\Models\DataExport;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    seedStore();
    $this->owner = actingAsOwner(['name' => 'Ana Reyes']);
});

it('creates a user with a one-time temporary password that must be changed', function () {
    $response = $this->postJson('/api/v1/users', ['name' => 'Rico Dela Cruz', 'username' => 'Rico', 'role' => 'clerk'])
        ->assertCreated()
        ->assertJsonPath('data.username', 'rico')
        ->assertJsonPath('data.must_change_password', true);

    $user = User::query()->where('username', 'rico')->sole();
    expect(Hash::check($response->json('temporary_password'), $user->password))->toBeTrue();
});

it('requires a PIN for a new owner', function () {
    $this->postJson('/api/v1/users', ['name' => 'Second Owner', 'username' => 'owner2', 'role' => 'owner'])->assertJsonValidationErrors(['pin']);
});

it('keeps at least one active owner and refuses to deactivate yourself', function () {
    $this->patchJson("/api/v1/users/{$this->owner->id}", ['is_active' => false])->assertUnprocessable();
    $this->patchJson("/api/v1/users/{$this->owner->id}", ['role' => 'clerk'])->assertUnprocessable();

    $second = makeOwner();
    $this->patchJson("/api/v1/users/{$second->id}", ['is_active' => false])->assertOk()->assertJsonPath('is_active', false);
});

it('deactivates and reactivates a clerk, resets passwords and sets owner PINs', function () {
    $clerk = makeClerk();

    $this->patchJson("/api/v1/users/{$clerk->id}", ['is_active' => false])->assertOk();
    $this->patchJson("/api/v1/users/{$clerk->id}", ['is_active' => true])->assertOk()->assertJsonPath('is_active', true);

    $temp = $this->postJson("/api/v1/users/{$clerk->id}/reset-password")->assertOk()->json('temporary_password');
    expect(Hash::check($temp, $clerk->fresh()->password))->toBeTrue()->and($clerk->fresh()->must_change_password)->toBeTrue();

    $this->putJson("/api/v1/users/{$clerk->id}/pin", ['pin' => '8352'])->assertUnprocessable();
    $this->putJson("/api/v1/users/{$this->owner->id}/pin", ['pin' => '8352'])->assertNoContent();
    expect(Hash::check('8352', $this->owner->fresh()->pin))->toBeTrue();
});

it('saves settings with an audit entry of what changed', function () {
    $this->patchJson('/api/v1/settings', ['clerk_discount_limit' => 3, 'business_name' => 'Jair Builders, OPC'])
        ->assertOk()
        ->assertJsonPath('data.clerk_discount_limit', 3)
        ->assertJsonPath('number', fn (string $n) => str_starts_with($n, 'AUD-'));

    $log = AuditLog::query()->where('action', 'settings.updated')->sole();
    expect($log->new_values)->toBe(['clerk_discount_limit' => 3]);
    $this->getJson('/api/v1/store')->assertJsonPath('clerk_discount_limit', 3);
});

it('shows the next document numbers', function () {
    $this->getJson('/api/v1/settings/numbering')->assertOk()->assertJsonPath('0.next', 'INV-MAIN-'.now()->year.'-00001');
});

it('queues a data export and builds a zip without secrets', function () {
    Queue::fake();
    $this->postJson('/api/v1/exports')->assertStatus(202);
    Queue::assertPushed(ExportStoreData::class);

    Storage::fake('local');
    $export = DataExport::query()->sole();
    (new ExportStoreData($export))->handle();

    $export->refresh();
    expect($export->status)->toBe('done');
    $zip = new ZipArchive;
    $zip->open(Storage::disk('local')->path($export->path));
    $users = (string) $zip->getFromName('users.csv');
    $header = str_getcsv(strtok($users, "\n"), escape: '\\');
    expect($header)->not->toContain('password')->not->toContain('pin')->not->toContain('login_pin')->not->toContain('remember_token')
        ->and($users)->toContain('Ana Reyes');
    $zip->close();

    $this->get("/api/v1/exports/{$export->id}/download")->assertOk();
});

it('is owner-only', function () {
    actingAsClerk();

    $this->getJson('/api/v1/users')->assertForbidden();
    $this->getJson('/api/v1/users/'.auth()->id())->assertForbidden();
    $this->patchJson('/api/v1/settings', ['vat_rate' => 0])->assertForbidden();
    $this->postJson('/api/v1/exports')->assertForbidden();
});
