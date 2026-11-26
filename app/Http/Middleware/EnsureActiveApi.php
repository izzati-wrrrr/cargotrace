<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Akun yang dinonaktifkan admin langsung ditolak dan seluruh tokennya dicabut. */
class EnsureActiveApi
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->is_active) {
            $user->tokens()->delete();

            return response()->json(['message' => 'Akunmu dinonaktifkan. Hubungi admin.'], 403);
        }

        return $next($request);
    }
}