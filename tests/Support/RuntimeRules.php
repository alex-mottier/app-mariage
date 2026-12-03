<?php

declare(strict_types=1);

namespace Tests\Support;

use FilesystemIterator;
use PhpToken;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Règles d'architecture d'exécution (S6), complément de `tests/Arch/TenancyRuntimeTest.php`. Lecture des **jetons** PHP
 * (`PhpToken`), pas du texte : les commentaires, PHPDoc et chaînes ne comptent pas, sauf ce qui est dit plus bas.
 *
 * - `directCacheOrStorage()` : un domaine n'atteint ni le cache ni les fichiers autrement que par `WeddingCache` et
 *   `WeddingFiles` (clés `w:{id}:…`, chemins `weddings/{id}/…`). Interdits : les façades `Cache`, `Storage`, `File`,
 *   `Redis` (appel statique, quel que soit l'alias ou le nom qualifié), `use` de ces façades ou des espaces de noms
 *   `Illuminate\Cache`, `Contracts\Cache`, `Filesystem`, `Contracts\Filesystem`, `Redis`, `League\Flysystem`, `Aws`,
 *   les helpers `cache()` et `storage_path()`, et les identifiants de conteneur `'cache'`, `'cache.store'`,
 *   `'filesystem'`, `'filesystem.disk'`, `'redis'` en chaîne (`app('cache')`).
 *   Pourquoi les helpers : `cache()` écrit une clé libre dans l'espace commun à tous les mariages ; `storage_path()`
 *   donne un dossier local partagé par tous les mariages, hors du S3 privé (S14).
 * - `mutableState()` : pas d'état qui survit à une requête sous Octane (worker). Interdits : propriété `static`
 *   (typée ou non ; les types DNF sont vus par la réflexion du test), variable `static` dans une fonction, et
 *   `global`. Les constantes de classe et les méthodes `static` restent permises.
 *
 * Limites assumées : une chaîne construite (`'ca'.'che'`) ou un appel dynamique (`$f = 'cache'; $f()`) échappent
 * à la lecture ; `WeddingCache` et `WeddingFiles` ne peuvent pas être contournés par réflexion ici.
 */
final class RuntimeRules
{
    /** Façades qui touchent à un état partagé entre mariages. */
    private const array FORBIDDEN_FACADES = ['cache', 'storage', 'file', 'redis'];

    /** Espaces de noms interdits en `use` ou en nom qualifié (insensible à la casse). */
    private const array FORBIDDEN_NAMESPACES = [
        'illuminate\\support\\facades\\cache',
        'illuminate\\support\\facades\\storage',
        'illuminate\\support\\facades\\file',
        'illuminate\\support\\facades\\redis',
        'illuminate\\cache\\',
        'illuminate\\contracts\\cache\\',
        'illuminate\\filesystem\\',
        'illuminate\\contracts\\filesystem\\',
        'illuminate\\redis\\',
        'illuminate\\contracts\\redis\\',
        'league\\flysystem\\',
        'aws\\',
    ];

    private const array FORBIDDEN_FUNCTIONS = ['cache', 'storage_path'];

    private const array FORBIDDEN_CONTAINER_IDS = ['cache', 'cache.store', 'filesystem', 'filesystem.disk', 'redis'];

    /**
     * @return list<string> chemins relatifs à `$root` des fichiers PHP sous `$directory`
     */
    public static function files(string $root, string $directory): array
    {
        $found = [];
        $base = $root.'/'.$directory;

        if (! is_dir($base)) {
            return [];
        }

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $found[] = $directory.'/'.substr($file->getPathname(), strlen($base) + 1);
            }
        }

        sort($found);

        return $found;
    }

    /**
     * @return list<string>
     */
    public static function directCacheOrStorage(string $path, string $source): array
    {
        $tokens = self::code($source);
        $found = [];

        foreach ($tokens as $i => $token) {
            $text = ltrim($token->text, '\\');
            $lower = strtolower($text);

            if ($token->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED])) {
                $short = strtolower(self::lastSegment($text));

                if (self::startsWithForbiddenNamespace($lower)) {
                    $found[] = "{$path}:{$token->line} uses {$text} ; go through WeddingCache / WeddingFiles";
                } elseif (in_array($short, self::FORBIDDEN_FACADES, true) && ($tokens[$i + 1] ?? null)?->text === '::') {
                    $found[] = "{$path}:{$token->line} calls {$text}:: directly ; go through WeddingCache / WeddingFiles";
                } elseif (in_array($short, self::FORBIDDEN_FUNCTIONS, true) && ($tokens[$i + 1] ?? null)?->text === '(' && self::isCall($tokens, $i)) {
                    $found[] = "{$path}:{$token->line} calls {$text}() ; go through WeddingCache / WeddingFiles";
                }
            } elseif ($token->is(T_CONSTANT_ENCAPSED_STRING) && in_array(strtolower(trim($token->text, '\'"')), self::FORBIDDEN_CONTAINER_IDS, true)) {
                $found[] = "{$path}:{$token->line} resolves the container service {$token->text} ; go through WeddingCache / WeddingFiles";
            }
        }

        return $found;
    }

    /**
     * @return list<string>
     */
    public static function mutableState(string $path, string $source): array
    {
        $tokens = self::code($source);
        $found = [];

        foreach ($tokens as $i => $token) {
            if ($token->is(T_GLOBAL)) {
                $found[] = "{$path}:{$token->line} uses the global keyword ; state would outlive the request";

                continue;
            }

            if (! $token->is(T_STATIC) || self::startsExpression($tokens, $i)) {
                continue;
            }

            // `static` suivi (après un type éventuel) d'une variable : propriété `static` ou variable `static` de fonction.
            for ($j = $i + 1; $j < count($tokens); $j++) {
                $next = $tokens[$j];

                if ($next->is(T_VARIABLE)) {
                    $found[] = "{$path}:{$token->line} declares static state ({$next->text}) ; it would outlive the request";

                    break;
                }

                if (! $next->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_ARRAY, T_CALLABLE, T_PUBLIC, T_PROTECTED, T_PRIVATE]) && ! in_array($next->text, ['?', '|', '&'], true)) {
                    break;
                }
            }
        }

        return $found;
    }

    /**
     * Jetons de code seulement : sans espaces ni commentaires.
     *
     * @return list<PhpToken>
     */
    private static function code(string $source): array
    {
        return array_values(array_filter(
            PhpToken::tokenize($source),
            static fn (PhpToken $token): bool => ! $token->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT]),
        ));
    }

    private static function lastSegment(string $name): string
    {
        $position = strrpos($name, '\\');

        return $position === false ? $name : substr($name, $position + 1);
    }

    private static function startsWithForbiddenNamespace(string $lowerName): bool
    {
        foreach (self::FORBIDDEN_NAMESPACES as $namespace) {
            if (str_ends_with($namespace, '\\') ? str_starts_with($lowerName, $namespace) : $lowerName === $namespace) {
                return true;
            }
        }

        return false;
    }

    /**
     * Vrai si le nom à `$i` est un appel de fonction (et non une méthode, une déclaration ou un `new`).
     *
     * @param  list<PhpToken>  $tokens
     */
    private static function isCall(array $tokens, int $i): bool
    {
        $before = $tokens[$i - 1] ?? null;

        return $before === null || ! $before->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW, T_CONST]);
    }

    /**
     * Vrai si `static` à `$i` n'est pas un modificateur de propriété : `new static`, `instanceof static`,
     * `static::`, `static fn`, `static function`, `: static` (type de retour).
     *
     * @param  list<PhpToken>  $tokens
     */
    private static function startsExpression(array $tokens, int $i): bool
    {
        $before = $tokens[$i - 1] ?? null;
        $after = $tokens[$i + 1] ?? null;

        return ($before !== null && ($before->is([T_NEW, T_INSTANCEOF]) || in_array($before->text, [':', '?', '|', '&'], true)))
            || ($after !== null && $after->is([T_DOUBLE_COLON, T_FUNCTION, T_FN]));
    }
}
