<?php

namespace App\Providers;

use App\Core\Access\Fortify\AuthenticateEmployee;
use App\Core\Access\Fortify\PasswordChangedResponse;
use App\Core\Access\Fortify\PasswordLinkRequestedResponse;
use App\Core\Access\Fortify\ResetUserPassword;
use App\Core\Access\Fortify\UpdateUserPassword;
use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\PasswordUpdateResponse;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(FailedPasswordResetLinkRequestResponse::class, PasswordLinkRequestedResponse::class);
        $this->app->bind(PasswordUpdateResponse::class, PasswordChangedResponse::class);
    }

    public function boot(): void
    {
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::authenticateUsing(fn (Request $request): ?User => $this->app->make(AuthenticateEmployee::class)($request));

        $this->limitSignInAttempts();

        Event::listen(function (Login $event): void {
            if ($event->user instanceof User) {
                $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
            }
        });
    }

    /**
     * Limit attempts for one account, and for one address so that many accounts cannot be tried in turn.
     */
    private function limitSignInAttempts(): void
    {
        RateLimiter::for('login', function (Request $request): array {
            $tooMany = fn (Request $request, array $headers): never => throw ValidationException::withMessages([
                'email' => __('auth.throttle', ['seconds' => $headers['Retry-After'] ?? 60]),
            ]);

            return [
                Limit::perMinute(5)->by($request->string('email')->trim()->lower().'|'.$request->ip())->response($tooMany),
                Limit::perMinute(40)->by('address|'.$request->ip())->response($tooMany),
            ];
        });
    }
}
