<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Grammars\Grammar;
use Illuminate\Database\Query\Processors\Processor;

/**
 * Requête de base du pivot de mariage (`WeddingBelongsToMany::newPivotStatement()`) : la borne `<pivot>.wedding_id = <mariage
 * du contexte>` est donnée **au constructeur**, pour toujours, et compilée avec la requête (voir `WeddingQueryBuilder`).
 * Aucune méthode ne la fixe, ne la change ni ne la retire : il n'y a donc rien à joindre par un transfert d'appel.
 */
final class WeddingPivotQueryBuilder extends WeddingQueryBuilder
{
    public function __construct(ConnectionInterface $connection, Grammar $grammar, Processor $processor, string $pinnedColumn)
    {
        parent::__construct($connection, $grammar, $processor);

        $this->pinnedColumn = $pinnedColumn;
        $this->weddingScoped = true;
    }

    /** Les groupes et sous-requêtes qu'une condition ouvre sont de simples requêtes de mariage, non bornées. */
    public function newQuery()
    {
        return new WeddingQueryBuilder($this->connection, $this->grammar, $this->processor);
    }
}
