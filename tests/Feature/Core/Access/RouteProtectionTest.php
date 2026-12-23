<?php

namespace Tests\Feature\Core\Access;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Tests\TestCase;

class RouteProtectionTest extends TestCase
{
    /**
     * Pages a visitor may open before signing in, plus framework endpoints that hold no company data.
     */
    private const PUBLIC_ROUTES = [
        'login', 'login.store',
        'password.request', 'password.email', 'password.reset', 'password.update',
    ];

    public function test_every_route_except_sign_in_requires_an_account(): void
    {
        $open = collect(Router::getRoutes()->getRoutes())
            ->reject(fn (Route $route): bool => in_array($route->getName(), self::PUBLIC_ROUTES, true))
            ->reject(fn (Route $route): bool => $route->uri() === 'up' || str_contains($route->uri(), 'livewire'))
            ->reject(fn (Route $route): bool => collect($route->gatherMiddleware())->contains(
                fn (mixed $middleware): bool => is_string($middleware) && preg_match('/^auth(:|$)/', $middleware) === 1,
            ))
            ->map(fn (Route $route): string => implode('|', $route->methods()).' '.$route->uri())
            ->values()
            ->all();

        $this->assertSame([], $open);
    }

    public function test_a_guest_opening_the_home_page_is_sent_to_the_login_page(): void
    {
        $this->get('/')->assertRedirect('/masuk');
    }

    public function test_there_is_no_self_registration(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register')->assertNotFound();
    }
}
