<?php

namespace App\Core\Access\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps an employee on the change password page until the temporary password is replaced.
 */
class EnsurePasswordIsChanged
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->must_change_password && ! $request->routeIs('password.change', 'user-password.update', 'logout')) {
            return to_route('password.change');
        }

        return $next($request);
    }
}
