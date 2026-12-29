<?php

namespace App\Core\Access\Fortify;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Password;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;

/**
 * Gives an unknown address the same answer as a known one, so that visitors cannot test who has an account.
 */
final class PasswordLinkRequestedResponse implements FailedPasswordResetLinkRequestResponse
{
    public function toResponse($request): RedirectResponse
    {
        return back()->with('status', __(Password::RESET_LINK_SENT));
    }
}
