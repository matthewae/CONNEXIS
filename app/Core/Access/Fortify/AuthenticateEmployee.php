<?php

namespace App\Core\Access\Fortify;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Timebox;
use Illuminate\Validation\ValidationException;

final class AuthenticateEmployee
{
    /** Long enough to hide whether an email address is registered. */
    private const MINIMUM_MICROSECONDS = 400_000;

    public function __construct(private readonly Timebox $timebox) {}

    /**
     * Find the employee for this sign in. A deactivated account is named only after the right password.
     */
    public function __invoke(Request $request): ?User
    {
        return $this->timebox->call(function (Timebox $timebox) use ($request): ?User {
            $user = User::query()->firstWhere('email', $request->string('email')->trim()->lower()->value());

            if ($user === null || ! Hash::check($request->string('password')->value(), $user->password)) {
                return null;
            }

            $timebox->returnEarly();

            if (! $user->is_active) {
                throw ValidationException::withMessages(['email' => __('auth.inactive')]);
            }

            return $user;
        }, self::MINIMUM_MICROSECONDS);
    }
}
