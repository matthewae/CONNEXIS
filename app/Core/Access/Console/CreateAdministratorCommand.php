<?php

namespace App\Core\Access\Console;

use App\Core\Access\DefaultRole;
use App\Core\Access\Models\Role;
use App\Core\Access\TemporaryPassword;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

#[Signature('connexis:create-admin
    {--nama= : Nama lengkap}
    {--email= : Alamat email}')]
#[Description('Buat akun Super Administrator')]
class CreateAdministratorCommand extends Command
{
    public function handle(): int
    {
        // Cron cannot answer questions, and it is the only command line on the smallest hosting packages.
        $isUnattended = $this->option('nama') !== null && $this->option('email') !== null;
        $input = [
            'name' => $this->option('nama') ?? $this->ask('Nama lengkap'),
            'email' => mb_strtolower(trim((string) ($this->option('email') ?? $this->ask('Email')))),
            'password' => $isUnattended ? TemporaryPassword::generate() : $this->secret('Kata sandi'),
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

        DB::transaction(function () use ($input, $isUnattended): void {
            $user = new User($input);
            $user->forceFill(['must_change_password' => $isUnattended])->save();
            $user->assignRole(Role::fromDefault(DefaultRole::SuperAdministrator));
        });

        $this->components->info("Akun {$input['email']} siap dipakai.");

        if ($isUnattended) {
            $this->components->warn("Kata sandi sementara: {$input['password']}. Wajib diganti saat pertama masuk.");
        }

        return self::SUCCESS;
    }
}
