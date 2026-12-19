<?php

use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Sanctum SPA cookie authentication for first-party frontend requests.
        $middleware->statefulApi();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // One error shape for the API: { message, code, errors? } (docs/03-architecture.md §3.5).
        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'message' => $e->getMessage(),
                    'code' => 'VALIDATION_FAILED',
                    'errors' => $e->errors(),
                ], $e->status);
            }
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'You are not logged in.', 'code' => 'UNAUTHENTICATED'], 401);
            }
        });

        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            $status = $e->getStatusCode();
            $code = match ($status) {
                403 => 'FORBIDDEN',
                404 => 'NOT_FOUND',
                419 => 'CSRF_TOKEN_MISMATCH',
                429 => 'TOO_MANY_REQUESTS',
                default => 'HTTP_'.$status,
            };
            $message = match ($status) {
                403 => 'You do not have access to this.',
                404 => 'Not found.',
                419 => 'Your session expired. Please reload the page.',
                429 => 'Too many requests. Please wait a moment.',
                default => $e->getMessage() !== '' ? $e->getMessage() : 'Request failed.',
            };

            return response()->json(['message' => $message, 'code' => $code], $status, $e->getHeaders());
        });
    })->create();
