<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

abstract class RequireRole
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            return $request->expectsJson()
                ? response()->json(['message' => static::GUEST_MESSAGE], 401)
                : redirect()->guest(route('login'));
        }

        abort_unless($user->role === static::ROLE, 403, static::FORBIDDEN_MESSAGE);

        return $next($request);
    }
}
