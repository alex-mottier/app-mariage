<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Symfony\Component\HttpFoundation\Response;

/**
 * Limite de débit par IP de tout le groupe invité (tâche 28c, m40, S2), limiteur nommé `guest-site`
 * (`GuestSiteRateLimitServiceProvider`, réglage `hosts.guest_rate_limit`). Placé AVANT le contexte de mariage et la session
 * (priorité déclarée dans bootstrap/app.php) : un 404 compte comme une requête, donc l'énumération des slugs est freinée.
 * Délègue à `ThrottleRequests` sans en hériter : un héritier prendrait sa place dans la liste de priorité de Laravel
 * (après la session) et ferait aussi remonter les limiteurs du back-office avant l'authentification.
 */
final readonly class ThrottleGuestSite
{
    public function __construct(private ThrottleRequests $throttle) {}

    public function handle(Request $request, Closure $next): Response
    {
        return $this->throttle->handle($request, $next, 'guest-site');
    }
}
