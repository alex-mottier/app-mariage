<?php

declare(strict_types=1);

namespace App\Domains\Site\Public\Actions;

use App\Domains\Site\Internal\SitePage;
use App\Domains\Site\Internal\StarterSite;

/**
 * Pose le site de départ (modèle n° 1) sur le mariage COURANT (contexte), par `SaveSiteDraft` : même validation et même
 * assainissement que les modifications des mariés (m399). Idempotent : si la page d'accueil existe déjà, rien n'est écrit
 * (le travail des mariés n'est jamais écrasé). Renvoie `true` si le modèle a été appliqué.
 */
final readonly class ApplyStarterSite
{
    public function __construct(private SaveSiteDraft $save) {}

    public function __invoke(): bool
    {
        if (SitePage::query()->where('slug', StarterSite::PAGE)->exists()) {
            return false;
        }

        ($this->save)(StarterSite::PAGE, StarterSite::json());

        return true;
    }
}
