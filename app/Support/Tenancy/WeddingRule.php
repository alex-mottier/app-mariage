<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;
use InvalidArgumentException;

/**
 * Règles de validation `exists` et `unique` bornées au mariage courant (S5). Les règles Laravel brutes
 * (`'exists:notes,id'`, `Rule::exists()`) lisent la table de **tous** les mariages : elles dévoilent l'existence d'une
 * ligne d'un autre mariage (oracle) ou refusent une valeur parce qu'un autre mariage l'utilise. Un test d'architecture
 * (tests/Arch/TenantBypassTest.php) interdit les règles brutes hors de ce fichier.
 *
 * - on passe la **classe du modèle** (`BelongsToWedding`), jamais un nom de table : un modèle sans scope est refusé ;
 * - le mariage est lu à la construction : construire la règle dans `rules()` (par requête), jamais dans une constante ou
 *   une propriété statique ; sans contexte, `MissingWeddingContext` ;
 * - `exists` ignore les lignes supprimées en douce si le modèle utilise `SoftDeletes` ; `unique` n'y touche pas
 *   (`->withoutTrashed()` si le métier le veut), et garde `->ignore($id)`.
 *
 * Pour une table globale (utilisateurs, passkeys), garder `Rule::unique(User::class)` : fichier à inscrire dans la liste
 * blanche du test d'architecture, avec la raison.
 */
final class WeddingRule
{
    /**
     * @param  class-string<Model>  $model
     */
    public static function exists(string $model, string $column = 'id'): Exists
    {
        $rule = Rule::exists(self::scoped($model), $column)->where('wedding_id', app(WeddingContext::class)->id());

        return in_array(SoftDeletes::class, class_uses_recursive($model), true) ? $rule->withoutTrashed() : $rule;
    }

    /**
     * @param  class-string<Model>  $model
     */
    public static function unique(string $model, string $column = 'NULL'): Unique
    {
        return Rule::unique(self::scoped($model), $column)->where('wedding_id', app(WeddingContext::class)->id());
    }

    /**
     * @return class-string<Model>
     */
    private static function scoped(string $model): string
    {
        if (! is_subclass_of($model, Model::class) || ! in_array(BelongsToWedding::class, class_uses_recursive($model), true)) {
            throw new InvalidArgumentException("[{$model}] is not a wedding model (BelongsToWedding): use a plain Rule only for a global table, from an allowlisted file.");
        }

        return $model;
    }
}
