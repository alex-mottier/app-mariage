<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Garde d'environnement : 404 hors `local`, avant l'authentification (voir `bootstrap/app.php`, liste de priorité).
 * Une route réservée au développement n'a ainsi pas d'existence visible ailleurs, même sans session.
 */
final class EnsureLocalEnvironment
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(app()->environment('local'), 404);

        return $next($request);
    }
}
