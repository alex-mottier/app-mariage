<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Hosts\HostGroup;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Session\Store;
use LogicException;

/**
 * Démarre la session en la liant à l'hôte (ADR 003, S3, A1) :
 *
 * 1. un nom de cookie par groupe d'hôtes (`__Host-app-session`, `__Host-admin-session`, `__Host-guest-session`) ;
 *    Laravel lie la valeur chiffrée au nom du cookie : un cookie recopié d'un groupe vers un autre est rejeté ;
 * 2. l'hôte exact est stocké dans la session ; si une session arrive sur un autre hôte (deux sites invités
 *    partagent le même nom de cookie), elle est vidée et son identifiant régénéré. L'ancienne session n'est
 *    pas détruite : elle reste valable sur son hôte d'origine.
 *
 * 3. l'URL courante n'est jamais gardée (`_previous.url`) sur les routes `guest.invitation*` (A1, S2) : Laravel y
 *    écrit l'URL complète du GET, jeton compris, dans la session, donc dans la table `sessions` et ses sauvegardes.
 *
 * Le nom est posé sur le magasin de session À CHAQUE requête (jamais dans un état statique) : en mode worker
 * (Octane), deux requêtes successives sur deux hôtes n'héritent pas l'une de l'autre ; Octane vide en plus le
 * magasin entre deux requêtes (FlushSessionState).
 */
class StartHostBoundSession extends StartSession
{
    public const string HOST_KEY = '_bound_host';

    public function getSession(Request $request)
    {
        $session = $this->manager->driver();

        if (! $session instanceof Store) {
            throw new LogicException('Le pilote de session doit être un '.Store::class.'.');
        }

        $group = HostGroup::fromHost($request->getHost());
        $session->setName($group !== null
            ? $group->sessionCookieName()
            : config()->string('session.cookie'));
        $session->setId($request->cookies->get($session->getName()));

        return $session;
    }

    protected function startSession(Request $request, $session)
    {
        $session = parent::startSession($request, $session);
        $host = strtolower($request->getHost());

        if ($session->has(self::HOST_KEY) && $session->get(self::HOST_KEY) !== $host) {
            $this->discardForeignSession($session);
        }

        $session->put(self::HOST_KEY, $host);

        return $session;
    }

    /**
     * @param  Session  $session
     */
    protected function storeCurrentUrl(Request $request, $session)
    {
        $name = (string) $request->route()?->getName();

        // Le jeton d'un lien ne doit pas finir dans `_previous.url` (31a A1 pour l'invité, 22c2 m327 pour le lien d'accès).
        if (str_starts_with($name, 'guest.invitation') || str_starts_with($name, 'access-link.')) {
            return;
        }

        parent::storeCurrentUrl($request, $session);
    }

    private function discardForeignSession(Session $session): void
    {
        $session->flush();
        $session->regenerate(false);
    }
}
