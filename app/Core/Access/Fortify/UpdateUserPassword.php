<?php

namespace App\Core\Access\Fortify;

use App\Models\User;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Contracts\UpdatesUserPasswords;

final class UpdateUserPassword implements UpdatesUserPasswords
{
    /**
     * The temporary password was entered moments ago at sign in, so it is not requested again.
     *
     * @param  array<string, mixed>  $input
     */
    public function update(User $user, array $input): void
    {
        Validator::make($input, [
            'current_password' => $user->must_change_password ? ['nullable'] : ['required', 'string', 'current_password:web'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ])->after(function (ValidatorContract $validator) use ($user, $input): void {
            if (is_string($input['password'] ?? null) && Hash::check($input['password'], $user->password)) {
                $validator->errors()->add('password', 'Kata sandi baru harus berbeda dari kata sandi yang sekarang.');
            }
        })->validate();

        $user->forceFill(['password' => $input['password'], 'must_change_password' => false])->save();
        $user->recordAudit('password_changed');
    }
}
