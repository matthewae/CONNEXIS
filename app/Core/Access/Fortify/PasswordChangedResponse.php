<?php

namespace App\Core\Access\Fortify;

use Illuminate\Http\RedirectResponse;
use Laravel\Fortify\Contracts\PasswordUpdateResponse;

final class PasswordChangedResponse implements PasswordUpdateResponse
{
    public function toResponse($request): RedirectResponse
    {
        $wasForced = $request->boolean('first_sign_in');

        return ($wasForced ? to_route('home') : back())->with('toast', 'Kata sandi sudah diganti.');
    }
}
