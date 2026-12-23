<?php

namespace App\Core\Access\Console;

use App\Core\Access\DefaultRole;
use App\Core\Access\Models\Role;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

#[Signature('connexis:create-admin')]
#[Description('Buat akun Super Administrator')]
class CreateAdministratorCommand extends Command
{
    public function handle(): int
    {
        $input = [
            'name' => $this->ask('Nama lengkap'),
            'email' => mb_strtolower(trim((string) $this->ask('Email'))),
            'password' => $this->secret('Kata sandi'),
        ];

        $validator = Validator::make($input, [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')],
            'password' => ['required', 'string', Password::defaults()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->components->error($message);
            }

            return self::FAILURE;
        }

        DB::transaction(function () use ($input): void {
            User::query()->create($input)->assignRole(Role::fromDefault(DefaultRole::SuperAdministrator));
        });

        $this->components->info("Akun {$input['email']} siap dipakai.");

        return self::SUCCESS;
    }
}
