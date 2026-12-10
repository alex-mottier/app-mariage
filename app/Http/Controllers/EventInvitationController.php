<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Core\Internal\Wedding;
use App\Domains\Guests\Public\Actions\InviteGroupToEvent;
use App\Domains\Guests\Public\Actions\UninviteGroupFromEvent;
use Illuminate\Http\RedirectResponse;

/**
 * Grille « qui est invité à quoi » (tâche 27b) : convier un groupe à un événement, ou le retirer. Les routes exigent
 * `events.manage` (`can`) et sont limitées en débit ; le contrôleur délègue aux Actions, qui relisent l'événement et le groupe
 * dans le mariage du contexte (inconnu ou d'un autre mariage : 404, jamais 403, S5). Après écriture, retour à l'écran Événements.
 */
final class EventInvitationController extends Controller
{
    public function invite(Wedding $wedding, string $event, string $group, InviteGroupToEvent $invite): RedirectResponse
    {
        $invite($event, $group);

        return to_route('wedding.events', ['wedding' => $wedding], 303);
    }

    public function uninvite(Wedding $wedding, string $event, string $group, UninviteGroupFromEvent $uninvite): RedirectResponse
    {
        $uninvite($event, $group);

        return to_route('wedding.events', ['wedding' => $wedding], 303);
    }
}
