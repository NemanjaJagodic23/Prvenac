<?php

use App\Http\Responses\ApiResponse;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Response language (sr/en) from the Accept-Language header — before everything else, so errors are translated too
        $middleware->api(prepend: [
            \App\Http\Middleware\SetLocale::class,
        ]);

        // The visitor's real IP behind a load balancer / CDN — only from TRUSTED_PROXIES (see the middleware)
        $middleware->replace(\Illuminate\Http\Middleware\TrustProxies::class, \App\Http\Middleware\TrustProxies::class);

        $middleware->alias([
            'admin' => \App\Http\Middleware\EnsureUserIsAdmin::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // The API always returns JSON errors (e.g. 422 for validation), even when the client
        // does not send "Accept: application/json" — otherwise Laravel redirects.
        $exceptions->shouldRenderJsonWhen(fn ($request) => $request->is('api/*') || $request->expectsJson());

        // Every API error has the same shape: { success: false, message, errors } (see ApiResponse)
        $exceptions->render(function (\Illuminate\Validation\ValidationException $e, $request) {
            if ($request->is('api/*')) {
                return ApiResponse::error($e->getMessage(), $e->status, $e->errors());
            }
        });

        $exceptions->render(function (\Illuminate\Auth\AuthenticationException $e, $request) {
            if ($request->is('api/*')) {
                return ApiResponse::error(__('You are not logged in.'), 401);
            }
        });

        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e, $request) {
            if ($request->is('api/*')) {
                return ApiResponse::error(__('Resource not found.'), 404);
            }
        });

        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException $e, $request) {
            if ($request->is('api/*')) {
                return ApiResponse::error(__('You do not have permission for this action.'), 403);
            }
        });

        // Other HTTP errors (429 too many attempts, 405, 503 maintenance …) — headers such as Retry-After are kept
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e, $request) {
            if ($request->is('api/*')) {
                $status = $e->getStatusCode();

                return ApiResponse::error(
                    $e->getMessage() ?: (\Symfony\Component\HttpFoundation\Response::$statusTexts[$status] ?? 'Error'),
                    $status,
                    null,
                    $e->getHeaders(),
                );
            }
        });

        // Unexpected errors: details only in debug mode, otherwise a general message in the same shape
        $exceptions->render(function (\Throwable $e, $request) {
            if ($request->is('api/*') && !config('app.debug')) {
                return ApiResponse::error(__('Something went wrong. Please try again.'), 500);
            }
        });
    })->create();
