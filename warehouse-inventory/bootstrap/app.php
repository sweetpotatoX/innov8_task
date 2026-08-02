<?php

use App\Exceptions\InsufficientInventoryException;
use App\Exceptions\InvalidReservationException;
use App\Exceptions\InvalidShipmentException;
use App\Exceptions\InventoryNotFoundException;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->api(prepend: [
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            EnsureFrontendRequestsAreStateful::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );

        $exceptions->dontReportDuplicates();

        $exceptions->render(fn (InventoryNotFoundException $e): JsonResponse => response()->json(
            ['message' => $e->getMessage()], 404,
        ));

        $exceptions->render(fn (InsufficientInventoryException $e): JsonResponse => response()->json(
            ['message' => $e->getMessage()], 422,
        ));

        $exceptions->render(fn (InvalidReservationException $e): JsonResponse => response()->json(
            ['message' => $e->getMessage()], 409,
        ));

        $exceptions->render(fn (InvalidShipmentException $e): JsonResponse => response()->json(
            ['message' => $e->getMessage()], 409,
        ));
    })->create();
