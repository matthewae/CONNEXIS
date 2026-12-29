<?php

use App\Core\Access\Middleware\EnsureAccountIsActive;
use App\Core\Access\Middleware\EnsurePasswordIsChanged;
use App\Core\Access\Middleware\SetSecureHeaders;
use App\Core\ModuleRegistry\Middleware\EnsureModuleIsActive;
use App\Core\ModuleRegistry\Middleware\EnsureModuleIsEnabled;
use App\Core\Projects\Middleware\EnsureProjectIsVisible;
use App\Core\Support\BusinessRuleViolation;
use App\Core\Support\Middleware\ReplaceBrokenCharacters;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->authenticateSessions();

        $middleware->append(ReplaceBrokenCharacters::class);

        $middleware->web(append: [
            SetSecureHeaders::class,
            EnsureAccountIsActive::class,
            EnsurePasswordIsChanged::class,
        ]);

        $middleware->alias([
            'project' => EnsureProjectIsVisible::class,
            'module' => EnsureModuleIsActive::class,
            'company-module' => EnsureModuleIsEnabled::class,
        ]);

        $middleware->redirectUsersTo('/');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontReport(BusinessRuleViolation::class);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
