<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Limite de débit plus stricte des liens d'invitation `/i/*` (tâche 31b, S2), limiteur `guest-invitation`
 * (`hosts.guest_invitation_rate_limit`), en plus de `guest-site`. Même placement avant le contexte et la session (priorité
 * déclarée dans bootstrap/app.php). Pas d'héritage de `ThrottleGuestSite` : la liste de priorité de Laravel traite un
 * héritier comme son parent.
 */
final readonly class ThrottleGuestInvitation
{
    public function __construct(private ThrottleGuestSite $site) {}

    public function handle(Request $request, Closure $next): Response
    {
        return $this->site->handle($request, $next, 'guest-invitation');
    }
}
