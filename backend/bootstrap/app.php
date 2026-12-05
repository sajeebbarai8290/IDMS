<?php

use App\Core\Http\Middleware\CorrelationIdMiddleware;
use App\Core\Http\Middleware\KeycloakAuthenticate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: 'api',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->appendToGroup('api', [
            CorrelationIdMiddleware::class,
        ]);

        $middleware->alias([
            'keycloak.auth' => KeycloakAuthenticate::class,
            'role' => \App\Core\Http\Middleware\RequireRole::class,
        ]);

        // Trust proxies only when explicitly configured via TRUSTED_PROXIES (fail closed)
        $trustedProxies = env('TRUSTED_PROXIES');
        if (is_string($trustedProxies) && trim($trustedProxies) !== '') {
            $proxyList = array_values(array_filter(array_map('trim', explode(',', $trustedProxies))));
            if (!empty($proxyList)) {
                $middleware->trustProxies(
                    at: count($proxyList) === 1 && $proxyList[0] === '*' ? '*' : $proxyList
                );
            }
        }
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Centralized API Exception Formatting for IDMS
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'error' => [
                        'code' => 'UNAUTHENTICATED',
                        'message' => $e->getMessage() ?: 'Valid Keycloak Bearer token required.',
                    ],
                    'timestamp' => now()->toIso8601String(),
                ], 401);
            }
        });

        $exceptions->render(function (AuthorizationException|AccessDeniedHttpException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'error' => [
                        'code' => 'FORBIDDEN',
                        'message' => $e->getMessage() ?: 'You do not have permission to access this resource.',
                    ],
                    'timestamp' => now()->toIso8601String(),
                ], 403);
            }
        });

        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'error' => [
                        'code' => 'VALIDATION_FAILED',
                        'message' => 'The given data failed validation.',
                        'details' => $e->errors(),
                    ],
                    'timestamp' => now()->toIso8601String(),
                ], 422);
            }
        });

        $exceptions->render(function (NotFoundHttpException|ModelNotFoundException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'error' => [
                        'code' => 'NOT_FOUND',
                        'message' => 'The requested endpoint or resource was not found.',
                    ],
                    'timestamp' => now()->toIso8601String(),
                ], 404);
            }
        });

        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                $status = $e->getStatusCode();
                return response()->json([
                    'success' => false,
                    'error' => [
                        'code' => $status === 429 ? 'RATE_LIMIT_EXCEEDED' : 'HTTP_ERROR',
                        'message' => $e->getMessage() ?: 'Request could not be completed.',
                    ],
                    'timestamp' => now()->toIso8601String(),
                ], $status, $e->getHeaders());
            }
        });

        $exceptions->render(function (Throwable $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                $isProduction = app()->environment('production');
                return response()->json([
                    'success' => false,
                    'error' => [
                        'code' => 'SERVER_ERROR',
                        'message' => $isProduction ? 'Internal Server Error' : $e->getMessage(),
                    ],
                    'timestamp' => now()->toIso8601String(),
                ], 500);
            }
        });
    })->create();
