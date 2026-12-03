<?php

declare(strict_types=1);

namespace Tests\Support;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Règle des frontières de domaines (ADR 002), lue directement dans le code source : aucune liste de domaines,
 * tout dossier `app/Domains/<Domaine>` est couvert dès sa création.
 *
 * - un domaine ne référence d'un autre domaine que son `Public` (ou le noyau `Core`, ouvert à tous) ;
 * - hors `app/Domains`, seul le `Public` d'un domaine est référençable (contrôleurs, jobs, commandes) ;
 * - `Core` ne dépend d'aucun autre domaine (sens des dépendances : domaine vers Core, jamais l'inverse) ;
 * - un dossier de domaine ne contient que `Public` et `Internal`.
 */
final class DomainBoundaries
{
    public const string CORE = 'Core';

    private const string REFERENCE = '/\\\\?App\\\\Domains\\\\(?<domain>[A-Za-z0-9_]+)(?:\\\\(?<area>[A-Za-z0-9_]+))?/';

    /**
     * Violations d'un fichier. `$path` est relatif à `app/` (ex. `Domains/Planning/Internal/Task.php`).
     *
     * @return list<string>
     */
    public static function violations(string $path, string $source): array
    {
        $owner = self::owner($path);
        $found = [];

        // Les commentaires et PHPDoc comptent aussi : un `@see` vers un Internal est déjà un couplage.
        preg_match_all(self::REFERENCE, $source, $matches, PREG_SET_ORDER);

        foreach ($matches as $match) {
            $domain = $match['domain'];
            $area = $match['area'] ?? '';

            if ($domain === $owner) {
                continue;
            }

            if ($owner === self::CORE) {
                $found[] = "{$path} : Core must not depend on another domain ({$domain})";

                continue;
            }

            if ($domain === self::CORE) {
                continue;
            }

            if ($area !== 'Public') {
                $found[] = "{$path} : references {$domain}\\".($area === '' ? '' : $area)." ; only {$domain}\\Public is allowed";
            }
        }

        return array_values(array_unique($found));
    }

    /**
     * @return list<string> chemins relatifs à `app/`
     */
    public static function files(string $appPath): array
    {
        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($appPath, FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file->getExtension() === 'php') {
                $files[] = ltrim(substr($file->getPathname(), strlen($appPath)), '/');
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
        return preg_match('#^Domains/(?<domain>[^/]+)/#', $path, $m) === 1 ? $m['domain'] : null;
    }
}
