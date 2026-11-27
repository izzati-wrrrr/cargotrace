<?php

use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => EnsureRole::class,
        ]);

        // Header keamanan untuk semua respons (web dan API).
        $middleware->append(SecurityHeaders::class);

        // Semua route /api selalu dijawab JSON, apa pun header Accept dari klien.
        $middleware->api(prepend: [ForceJsonResponse::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Format error API yang seragam: {"message": "...", "errors": {...}} dan tanpa stack trace.
        // Detail teknis tetap tercatat di log (storage/logs), tidak dikirim ke klien.
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*')) {
                return null; // halaman web memakai penanganan bawaan
            }

            // Validasi (422) sudah berformat {"message", "errors"} dari Laravel.
            if ($e instanceof ValidationException) {
                return null;
            }

            $headers = $e instanceof HttpExceptionInterface ? $e->getHeaders() : [];

            [$status, $message] = match (true) {
                $e instanceof AuthenticationException => [401, 'Belum login atau token tidak valid.'],
                $e instanceof AccessDeniedHttpException => [
                    403,
                    ($e->getMessage() && $e->getMessage() !== 'This action is unauthorized.')
                        ? $e->getMessage()
                        : 'Kamu tidak punya izin untuk aksi ini.',
                ],
                $e instanceof NotFoundHttpException => [404, 'Data tidak ditemukan.'],
                $e instanceof MethodNotAllowedHttpException => [405, 'Metode HTTP tidak diizinkan untuk alamat ini.'],
                $e instanceof ThrottleRequestsException => [429, 'Terlalu banyak permintaan. Coba lagi sebentar.'],
                $e instanceof HttpExceptionInterface => [$e->getStatusCode(), 'Permintaan tidak dapat diproses.'],
                default => [500, 'Terjadi kesalahan pada server.'],
            };

            return response()->json(['message' => $message], $status, $headers);
        });
    })->create();