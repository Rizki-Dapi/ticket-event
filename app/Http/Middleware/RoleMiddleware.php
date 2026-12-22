<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        return $request->user();

        if (! $user || ! in_array($user->role?->name, $roles, true)) {
            return response()->json([
                'error' => 'Forbidden',
                'message' => 'You do not have access to this resource.',
            ], 403);
        }

        return $next($request);
    }
}
