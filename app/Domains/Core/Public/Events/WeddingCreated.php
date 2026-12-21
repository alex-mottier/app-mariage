<?php

declare(strict_types=1);

namespace App\Domains\Core\Public\Events;

use App\Domains\Core\Internal\Wedding;

/**
 * Événement public : un mariage vient d'être créé (la ligne racine et ses événements de base), dans la transaction de
 * `CreateWedding`. Les autres domaines l'écoutent pour préparer leurs données de départ (par exemple le site, 39a3) ; `Core`
 * ne dépend d'aucun d'eux. Les écouteurs tournent de façon synchrone et établissent eux-mêmes le contexte du mariage ;
 * un écouteur qui échoue annule la création.
 */
final readonly class WeddingCreated
{
    public function __construct(public Wedding $wedding) {}
}
