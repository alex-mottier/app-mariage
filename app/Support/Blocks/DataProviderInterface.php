<?php

declare(strict_types=1);

namespace App\Support\Blocks;

/**
 * Données personnalisées d'un bloc (le foyer, ses événements, une date limite) : le seul chemin autorisé. Un
 * composant ne lit jamais la base ; la définition du bloc déclare sa clé (`dataProvider`), le rendu appelle le
 * fournisseur et envoie le résultat dans `data`. Une implémentation travaille toujours dans le mariage du contexte.
 */
interface DataProviderInterface
{
    /** Clé déclarée par la définition du bloc (`defineBlock({ dataProvider })`). */
    public function key(): string;

    /**
     * @param  array<string, mixed>  $props  props publiques du bloc
     * @return array<string, mixed> doit respecter la forme `data` de la définition
     */
    public function provide(?GuestViewer $viewer, array $props): array;
}
