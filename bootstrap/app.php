<?php

use App\Http\Middleware\ResolveActiveWorkspace;
use Illuminate\Foundation\Application;
use Modules\ProjectManagment\Http\Middleware\EnsureProjectRole;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->group('workspace', [
            'auth:api',
            'verified',
            ResolveActiveWorkspace::class,
        ]);
        $middleware->alias([
            'project.role' => EnsureProjectRole::class,
        ]);
        $middleware->prependToPriorityList(SubstituteBindings::class, ResolveActiveWorkspace::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );
    })->create();
