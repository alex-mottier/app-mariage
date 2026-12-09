<?php

declare(strict_types=1);

namespace App\Support\Database;

use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Exécute un travail dans une transaction : tout est écrit ou rien (une exception défait tout). Les Actions des domaines
 * l'injectent au lieu d'appeler la façade `DB`, interdite dans `app/Domains` (test d'architecture : une requête brute
 * contournerait le scope du mariage). Une transaction ne lit ni n'écrit de ligne elle-même : le scope reste celui des modèles.
 */
final readonly class Atomically
{
    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function __invoke(Closure $work): mixed
    {
        // `DB::transaction` passe la connexion à la closure : on ne la transmet jamais (sinon `$db->table(...)` contournerait le
        // scope du mariage depuis un domaine, relecture security 24b A1).
        return DB::transaction(static fn (): mixed => $work());
    }
}
