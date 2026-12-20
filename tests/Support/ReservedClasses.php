<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Classes réservées : une classe qui ne doit être appelée que par une liste fermée de fichiers (m293, S5, S11).
 *
 * `toOnlyBeUsedIn` de Pest Arch ne voit que les classes chargées par Composer et les références `X::class` ou `use`.
 * Cette lecture du texte source, sur `app/`, `routes/` et `database/`, attrape aussi une fermeture dans `routes/*.php`
 * et une chaîne de classe (`app('App\\...\\X')`). Les commentaires sont retirés : citer une classe en PHPDoc n'est pas
 * l'appeler. Le fichier qui déclare la classe est toujours permis.
 *
 * Pour réserver une autre classe, ajouter une ligne à `RESERVED` (FQCN => fichiers permis, relatifs à la racine).
 */
final class ReservedClasses
{
    /** Dossiers lus, relatifs à la racine du projet. */
    public const array ROOTS = ['app', 'routes', 'database'];

    /** @var array<class-string|string, list<string>> classe réservée => fichiers qui ont le droit de la nommer */
    public const array RESERVED = [
        'App\Domains\Core\Public\Actions\CreateWedding' => [
            'app/Domains/Access/Public/Actions/CreateWeddingAsPlatformAdmin.php',
        ],
        'App\Domains\Access\Public\Actions\CreateWeddingAsPlatformAdmin' => [
            'app/Http/Controllers/Admin/CreateWeddingController.php',
            'database/seeders/DatabaseSeeder.php',
        ],
        'App\Support\Tenancy\PlatformWeddingDirectory' => [
            'app/Domains/Access/Public/Queries/ListWeddingsAsPlatformAdmin.php',
            'app/Domains/Access/Public/Queries/ShowWeddingAsPlatformAdmin.php',
        ],
        'App\Domains\Access\Public\Queries\ListWeddingsAsPlatformAdmin' => [
            'app/Http/Controllers/Admin/AdminWeddingListController.php',
        ],
        'App\Domains\Access\Public\Queries\ShowWeddingAsPlatformAdmin' => [
            'app/Http/Controllers/Admin/AdminWeddingShowController.php',
        ],
        'App\Domains\Access\Public\Actions\IssueCoupleLinkAsPlatformAdmin' => [
            'app/Http/Controllers/Admin/AdminWeddingShowController.php',
        ],
        'App\Domains\Access\Public\Actions\IssueAccessLinkAsPlatformAdmin' => [
            'app/Domains/Access/Public/Actions/IssueCoupleLinkAsPlatformAdmin.php',
        ],
    ];

    /**
     * Violations d'un fichier. `$path` est relatif à la racine du projet.
     *
     * @param  array<string, list<string>>  $reserved
     * @return list<string>
     */
    public static function violations(string $path, string $source, array $reserved = self::RESERVED): array
    {
        $code = self::withoutComments($source);
        $found = [];

        foreach ($reserved as $class => $allowed) {
            $short = substr(strrchr('\\'.$class, '\\'), 1);

            if ($path === self::declaringFile($class) || in_array($path, $allowed, true)) {
                continue;
            }

            if (preg_match('/(?<![A-Za-z0-9_])'.preg_quote($short, '/').'(?![A-Za-z0-9_])/', $code) === 1) {
                $found[] = "{$path} : names {$class}, reserved to ".implode(', ', $allowed ?: ['no one']);
            }
        }

        return $found;
    }

    /** @return list<string> chemins relatifs à la racine du projet */
    public static function files(string $root): array
    {
        $files = [];

        foreach (self::ROOTS as $dir) {
            if (! is_dir($root.'/'.$dir)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/'.$dir, \FilesystemIterator::SKIP_DOTS));

            foreach ($iterator as $file) {
                if ($file->getExtension() === 'php') {
                    $files[] = ltrim(substr($file->getPathname(), strlen($root)), '/');
                }
            }
        }

        sort($files);

        return $files;
    }

    private static function declaringFile(string $class): string
    {
        return 'app/'.str_replace('\\', '/', substr($class, strlen('App\\'))).'.php';
    }

    private static function withoutComments(string $source): string
    {
        $out = '';

        foreach (token_get_all($source) as $token) {
            if (is_array($token)) {
                if ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
                    continue;
                }

                $out .= $token[1];
            } else {
                $out .= $token;
            }
        }

        return $out;
    }
}
