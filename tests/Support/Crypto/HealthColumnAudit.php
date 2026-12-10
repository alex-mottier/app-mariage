<?php

declare(strict_types=1);

namespace Tests\Support\Crypto;

use App\Support\Crypto\HealthColumn;
use App\Support\Crypto\HealthEncrypted;
use Illuminate\Database\Eloquent\Model;

/**
 * Audit des colonnes de santé (S12, S13) : toute colonne castée en `HealthEncrypted` doit être masquée (`$hidden`, sinon
 * `toArray()`, `toJson()` et les journaux la rendent en clair) et déclarée par une source de `health.sources` (sinon
 * `health:reencrypt` la saute et la rotation de clé la rend illisible).
 */
final class HealthColumnAudit
{
    /**
     * @param  list<class-string<Model>>  $models
     * @param  list<HealthColumn>  $sources
     * @return list<string>
     */
    public static function violations(array $models, array $sources): array
    {
        $declared = [];

        foreach ($sources as $source) {
            foreach ($source->columns() as $model => $columns) {
                foreach ($columns as $column) {
                    $declared[$model][$column] = true;
                }
            }
        }

        $violations = [];

        foreach ($models as $class) {
            $model = new $class;

            foreach ($model->getCasts() as $column => $cast) {
                if ($cast !== HealthEncrypted::class) {
                    continue;
                }

                if (! in_array($column, $model->getHidden(), true)) {
                    $violations[] = "{$class}::{$column} is not in \$hidden";
                }

                if (! isset($declared[$class][$column])) {
                    $violations[] = "{$class}::{$column} is not declared by a source in config/health.php (sources)";
                }
            }
        }

        return $violations;
    }

    private static function appPath(): string
    {
        return dirname(__DIR__, 3).'/app';
    }

    /**
     * Sources déclarées dans `config/health.php`, lues sans démarrer l'application (test d'architecture).
     *
     * @return list<HealthColumn>
     */
    public static function configuredSources(): array
    {
        $config = require dirname(__DIR__, 3).'/config/health.php';
        $sources = [];

        foreach (is_array($config) && is_array($config['sources'] ?? null) ? $config['sources'] : [] as $class) {
            $source = is_string($class) ? new $class : null;

            if ($source instanceof HealthColumn) {
                $sources[] = $source;
            }
        }

        return $sources;
    }

    /**
     * @return list<class-string<Model>>
     */
    public static function appModels(): array
    {
        $models = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::appPath(), \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (! $file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }

            $class = 'App\\'.str_replace(['/', '.php'], ['\\', ''], substr($file->getPathname(), strlen(self::appPath()) + 1));

            if (class_exists($class) && is_subclass_of($class, Model::class) && ! (new \ReflectionClass($class))->isAbstract()) {
                $models[] = $class;
            }
        }

        return $models;
    }
}
