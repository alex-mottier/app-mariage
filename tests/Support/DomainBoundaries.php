<?php

declare(strict_types=1);

namespace Tests\Support;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Frontières de domaines (ADR 002), complément du Pest Arch de `tests/Arch/DomainBoundariesTest.php`.
 *
 * Pest Arch résout les noms de classes (`use` groupés, noms relatifs, `database/`) mais ne voit ni les chaînes de
 * classe littérales (`'App\\Domains\\X\\Internal\\Y'`) ni les fichiers sans classe (`routes/`, `config/`). Cette
 * lecture du texte source couvre ces deux cas, sur `app/`, `routes/`, `database/` et `config/` :
 *
 * - un domaine ne référence d'un autre que son `Public` (ou le noyau `Core`, ouvert à tous) ;
 * - hors `app/Domains`, seul le `Public` d'un domaine est référençable ;
 * - `Core` ne dépend d'aucun autre domaine ;
 * - un dossier de domaine ne contient que `Public` et `Internal`.
 *
 * Limite assumée : un nom relatif (`use App\Domains;` puis `Domains\X\Internal\Y`) ou une chaîne construite par
 * concaténation échappent à ce texte ; le premier est vu par Pest Arch dans les classes, pas dans `routes/`.
 */
final class DomainBoundaries
{
    public const string CORE = 'Core';

    /** Dossiers lus, relatifs à la racine du projet. */
    public const array ROOTS = ['app', 'routes', 'database', 'config'];

    private const string REFERENCE = '/\\\\?App\\\\Domains\\\\(?<domain>[A-Za-z0-9_]+)(?:\\\\(?<area>[A-Za-z0-9_]+))?/i';

    /**
     * Violations d'un fichier. `$path` est relatif à la racine du projet (ex. `app/Domains/Planning/Internal/Task.php`).
     *
     * @return list<string>
     */
    public static function violations(string $path, string $source): array
    {
        $owner = self::owner($path);
        $found = [];

        // Les commentaires et PHPDoc comptent aussi : un `@see` vers un Internal est déjà un couplage.
        preg_match_all(self::REFERENCE, self::normalize($source), $matches, PREG_SET_ORDER);

        foreach ($matches as $match) {
            $domain = $match['domain'];
            $area = $match['area'] ?? '';

            if ($owner !== null && strcasecmp($domain, $owner) === 0) {
                continue;
            }

            if ($owner !== null && strcasecmp($owner, self::CORE) === 0) {
                $found[] = "{$path} : Core must not depend on another domain ({$domain})";

                continue;
            }

            if (strcasecmp($domain, self::CORE) === 0) {
                continue;
            }

            if (strcasecmp($area, 'Public') !== 0) {
                $found[] = "{$path} : references {$domain}\\{$area} ; only {$domain}\\Public is allowed";
            }
        }

        return array_values(array_unique($found));
    }

    /**
     * Développe les `use` groupés (`use A\{B\C, D}` devient `A\B\C`, `A\D`) et ramène les backslashes doublés
     * des chaînes (`'App\\Domains\\X'`) à un seul.
     */
    private static function normalize(string $source): string
    {
        $source = (string) preg_replace_callback(
            '/\buse\s+(?:function\s+|const\s+)?(?<prefix>[A-Za-z0-9_\\\\]*?)\\\\?\{(?<members>[^{}]*)\}/i',
            static function (array $m): string {
                $out = [];

                foreach (explode(',', $m['members']) as $member) {
                    $out[] = rtrim($m['prefix'], '\\').'\\'.trim($member);
                }

                return implode(' ', $out);
            },
            $source,
        );

        return (string) preg_replace('/\\\\{2,}/', '\\', $source);
    }

    /**
     * @return list<string> chemins relatifs à la racine du projet
     */
    public static function files(string $root): array
    {
        $files = [];

        foreach (self::ROOTS as $dir) {
            if (! is_dir($root.'/'.$dir)) {
                continue;
            }

            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$dir, FilesystemIterator::SKIP_DOTS));

            foreach ($iterator as $file) {
                if ($file->getExtension() === 'php') {
                    $files[] = ltrim(substr($file->getPathname(), strlen($root)), '/');
                }
            }
        }

        sort($files);

        return $files;
    }

    /**
     * Dossiers de premier niveau d'un domaine autres que `Public` et `Internal` (hors Core, libre).
     *
     * @return list<string>
     */
    public static function misplacedFolders(string $domainsPath): array
    {
        $misplaced = [];

        foreach (glob($domainsPath.'/*', GLOB_ONLYDIR) ?: [] as $domainDir) {
            if (basename($domainDir) === self::CORE) {
                continue;
            }

            foreach (glob($domainDir.'/*') ?: [] as $entry) {
                if (! is_dir($entry) || ! in_array(basename($entry), ['Public', 'Internal'], true)) {
                    $misplaced[] = basename($domainDir).'/'.basename($entry);
                }
            }
        }

        return $misplaced;
    }

    private static function owner(string $path): ?string
    {
        return preg_match('#^app/Domains/(?<domain>[^/]+)/#', $path, $m) === 1 ? $m['domain'] : null;
    }
}
