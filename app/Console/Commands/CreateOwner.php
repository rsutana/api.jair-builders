<?php

namespace App\Console\Commands;

use App\Models\Lookups\Role;
use App\Models\Store;
use App\Models\User;
use App\Rules\NotEasyToGuess;
use App\Services\AuditService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

#[Signature('users:create-owner')]
#[Description('Create the first Owner of a new installation. Asks for everything, so no password ends up in the shell history.')]
class CreateOwner extends Command
{
    public function handle(AuditService $audit): int
    {
        if (User::query()->where('role', Role::OWNER)->where('is_active', true)->exists()) {
            $this->error('There is an Owner already. Add more people in Users & settings.');

            return self::FAILURE;
        }

        $data = [
            'name' => $this->ask('Full name'),
            'username' => Str::lower((string) $this->ask('Username')),
            'email' => Str::lower((string) $this->ask('Email, for "Forgot password?"')),
            'password' => $this->secret('Password'),
            'password_confirmation' => $this->secret('Password again'),
            'pin' => $this->secret('4-digit PIN to approve overrides'),
        ];
        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:120'],
            'username' => ['required', 'string', 'max:40', 'alpha_dash', 'unique:users,username'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()->min(8)],
            'pin' => ['required', 'digits:4', new NotEasyToGuess],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        DB::transaction(function () use ($validator, $audit): void {
            $owner = User::query()->create([...$validator->validated(), 'role' => Role::OWNER, 'is_active' => true, 'must_change_password' => false]);
            $owner->stores()->sync(Store::query()->pluck('id'));
            $audit->record(null, 'user.created', $owner, [], ['username' => $owner->username, 'role' => $owner->role]);
        });
        $this->info('Owner created. Sign in on the website.');

        return self::SUCCESS;
    }
}
