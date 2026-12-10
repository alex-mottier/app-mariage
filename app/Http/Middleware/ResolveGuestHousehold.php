<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Site du mariage : revérifie le foyer de la session à CHAQUE requête (S3), avant le contrôleur. Un lien révoqué ou un
 * foyer d'un autre mariage est oublié ici, même si la page n'utilise pas le foyer. Après la session (`web`).
 */
final class ResolveGuestHousehold
{
    public function handle(Request $request, Closure $next): Response
    {
        Auth::guard('guest')->user();

        return $next($request);
    }
}
