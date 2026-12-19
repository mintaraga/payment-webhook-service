<?php

use Illuminate\Foundation\Application;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(api: __DIR__.'/../routes/api.php', health: '/up')
    ->withMiddleware(function (Illuminate\Foundation\Configuration\Middleware $middleware): void {})
    ->withExceptions(function (Illuminate\Foundation\Configuration\Exceptions $exceptions): void {})
    ->create();
