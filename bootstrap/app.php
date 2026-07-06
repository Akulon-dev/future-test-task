<?php

use App\Exceptions\StaleTaskException;
use App\Exceptions\TaskNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );

        // Единый формат ошибок RFC 7807 (application/problem+json) для доменных исключений.
        // Ошибки валидации (422) намеренно остаются в стандартном формате Laravel.
        $problem = static fn (int $status, string $title, string $detail): JsonResponse => response()->json([
            'type'   => 'about:blank',
            'title'  => $title,
            'status' => $status,
            'detail' => $detail,
        ], $status, ['Content-Type' => 'application/problem+json']);

        $exceptions->render(
            fn (TaskNotFoundException $e) => $problem(404, 'Not Found', $e->getMessage())
        );

        $exceptions->render(
            fn (StaleTaskException $e) => $problem(409, 'Conflict', $e->getMessage())
        );
    })->create();
