<?php

declare(strict_types=1);

namespace App\Auth;

use Illuminate\Auth\Recaller;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Garde de la console plateforme (`admin.`, tâche 22a, S11) : une session, jamais un « Se souvenir de moi ».
 *
 * Distinct de `web` : Laravel nomme la clé de session et le cookie de rappel d'après le nom du garde, donc une session
 * ou un cookie `remember_web_*` du back-office ne connecte rien ici. En plus, ce garde n'écrit ni ne lit aucun cookie de
 * rappel, même si quelqu'un en rejoue un sous son propre nom : la connexion d'un administrateur ne survit pas à sa session.
 */
final class AdminGuard extends SessionGuard
{
    /**
     * @param  bool  $remember  ignoré : toujours faux
     */
    #[\Override]
    public function login(Authenticatable $user, $remember = false): void
    {
        parent::login($user, false);
    }

    #[\Override]
    protected function recaller(): ?Recaller
    {
        return null;
    }
}
