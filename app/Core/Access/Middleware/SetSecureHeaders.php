<?php

namespace App\Core\Access\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tells the browser that no other site may frame a page, and that it must not keep pages of employees.
 * Files set stricter rules of their own, so what is already there stays.
 */
class SetSecureHeaders
{
    private const array HEADERS = [
        'Content-Security-Policy' => "frame-ancestors 'self'; base-uri 'self'",
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'same-origin',
    ];

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        foreach (self::HEADERS as $name => $value) {
            $response->headers->set($name, $response->headers->get($name) ?? $value);
        }

        if ($request->user() !== null) {
            $response->headers->addCacheControlDirective('no-store');
        }

        return $response;
    }
}
