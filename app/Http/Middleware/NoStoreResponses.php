<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * S8 : les pages du back-office contiennent des données de mariage et de compte ; ni le navigateur ni un cache
 * partagé ne les gardent (bouton retour après déconnexion, poste partagé).
 */
final class NoStoreResponses
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
