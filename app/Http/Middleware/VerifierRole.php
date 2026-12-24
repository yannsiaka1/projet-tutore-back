<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Usage : ->middleware('role:enseignant,responsable academique') */
class VerifierRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        if (!in_array($request->user()?->role?->nom, $roles, true)) {
            return response()->json(['message' => 'Non autorisé'], 403);
        }

        return $next($request);
    }
}
