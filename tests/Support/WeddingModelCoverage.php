<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Support\Tenancy\BelongsToWedding;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use ReflectionClass;

/**
 * Oubli du trait (S5, relecture sécurité tâche 16 : B1). `BelongsToWedding` protège les modèles qui l'utilisent ; un modèle
 * qui pointe sur une table de mariage **sans** le trait lirait tous les mariages, sans qu'aucune autre protection le voie.
 *
 * Règle : tout modèle concret dont la table porte `wedding_id` utilise `BelongsToWedding`. La table est lue dans le schéma
 * (migrations jouées par `RefreshDatabase`, plus les tables de test), pas dans le code du modèle. Un modèle qui doit
 * rester sans trait (table globale qui n'a que la colonne par hasard) est inscrit dans la liste blanche, avec sa raison.
 */
final class WeddingModelCoverage
{
    /**
     * @param  list<class-string>  $classes
     * @param  array<class-string, string>  $allowlist  classe => raison
     * @return list<string>
     */
    public static function violations(array $classes, array $allowlist = []): array
    {
        $found = [];
        $withColumn = [];

        foreach ($classes as $class) {
            if (! is_subclass_of($class, Model::class) || (new ReflectionClass($class))->isAbstract()) {
                continue;
            }

            $model = new $class;

            if (! Schema::connection($model->getConnectionName())->hasColumn($model->getTable(), 'wedding_id')) {
                continue;
            }

            $withColumn[] = $class;

            if (! in_array(BelongsToWedding::class, class_uses_recursive($class), true) && ! isset($allowlist[$class])) {
                $found[] = "{$class} reads table [{$model->getTable()}] which has wedding_id, but does not use BelongsToWedding";
            }
        }

        foreach ($allowlist as $class => $reason) {
            if (trim($reason) === '') {
                $found[] = "{$class} is allowlisted without a reason";
            }

            if (! in_array($class, $withColumn, true)) {
                $found[] = "{$class} is allowlisted but no longer reads a table with wedding_id: remove the entry";
            }
        }

        return $found;
    }

    /**
     * Classes autoloadées en production (`app/`, `database/factories`, `database/seeders`, selon le PSR-4 de composer.json),
     * hors migrations.
     *
     * @return list<class-string>
     */
    public static function appClasses(string $root): array
    {
        $classes = [];

        foreach (['app' => 'App\\', 'database/factories' => 'Database\\Factories\\', 'database/seeders' => 'Database\\Seeders\\'] as $directory => $namespace) {
            foreach (RuntimeRules::files($root, $directory) as $path) {
                $class = $namespace.str_replace('/', '\\', substr($path, strlen($directory) + 1, -strlen('.php')));

                if (class_exists($class)) {
                    $classes[] = $class;
                }
            }
        }

        return $classes;
    }
}
