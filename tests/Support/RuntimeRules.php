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
 *   les helpers `cache()` et `storage_path()`, et les identifiants de conteneur (`cache*`, `filesystem*`, `files`,
 *   `redis*`, dont `cache.psr6`) passés à `app()`, `resolve()`, `make()`, `makeWith()` ou `bound()`.
 *   Pourquoi les helpers : `cache()` écrit une clé libre dans l'espace commun à tous les mariages ; `storage_path()`
 *   donne un dossier local partagé par tous les mariages, hors du S3 privé (S14).
 * - `domainCalls()` : dans un domaine, ni chemins ni fonctions de fichiers natives (`public_path()`, `file_put_contents()`,
 *   `fopen()`…), ni `SplFileObject`, `require`/`include`, `class_alias()`, ni conteneur (`Container`, `Application`, façade
 *   `App`, `Facade`/`getFacadeAccessor`), ni `dispatch(Closure)`, ni `->store()`/`->storeAs()`/`->storePublicly()` d'un
 *   fichier téléversé (S14 : un upload passe par `WeddingFiles`).
 * - `mutableState()` : pas d'état qui survit à une requête sous Octane (worker). Interdits : propriété `static`
 *   (typée ou non ; les types DNF sont vus par la réflexion du test), variable `static` dans une fonction, et
 *   `global` et `$GLOBALS`. Les constantes de classe et les méthodes `static` restent permises.
 *
 * Limites assumées : une chaîne construite (`'ca'.'che'`) ou un appel dynamique (`$f = 'cache'; $f()`) échappent
 * à la lecture ; `WeddingCache` et `WeddingFiles` ne peuvent pas être contournés par réflexion ici.
 */
final class RuntimeRules
{
    /** Façades qui touchent à un état partagé entre mariages. */
    private const array FORBIDDEN_FACADES = ['cache', 'storage', 'file', 'redis', 'ratelimiter'];

    /** Espaces de noms interdits en `use` ou en nom qualifié (insensible à la casse). */
    private const array FORBIDDEN_NAMESPACES = [
        'illuminate\\support\\facades\\cache',
        'illuminate\\support\\facades\\storage',
        'illuminate\\support\\facades\\file',
        'illuminate\\support\\facades\\redis',
        'illuminate\\support\\facades\\ratelimiter',
        'illuminate\\cache\\',
        'illuminate\\contracts\\cache\\',
        'illuminate\\filesystem\\',
        'illuminate\\contracts\\filesystem\\',
        'illuminate\\redis\\',
        'illuminate\\contracts\\redis\\',
        'league\\flysystem\\',
        'aws\\',
        'psr\\simplecache\\',
        'psr\\cache\\',
        'psr\\container\\',
    ];

    private const array FORBIDDEN_FUNCTIONS = ['cache', 'storage_path'];

    /** Identifiants de conteneur du cache, des fichiers et de Redis : `cache`, `cache.store`, `cache.psr6`, `filesystem.disk`, `files`, `redis`… */
    private const string CONTAINER_ID = '/\A(cache|filesystem|files|redis)(\.[a-z0-9_.-]+)?\z/i';

    /** Fonctions de chemins et de fichiers natives : un domaine passe par `WeddingFiles` (S3 privé). */
    private const array RAW_FILE_FUNCTIONS = [
        'public_path', 'base_path', 'app_path', 'resource_path', 'database_path', 'config_path', 'lang_path',
        'file_put_contents', 'file_get_contents', 'fopen', 'tmpfile', 'tempnam', 'unlink', 'mkdir', 'rename', 'copy',
        'touch', 'readfile', 'file',
    ];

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

                $before = $tokens[$i - 1] ?? null;
                $after = $tokens[$i + 1] ?? null;

                if (self::startsWithForbiddenNamespace($lower)) {
                    $found[] = "{$path}:{$token->line} uses {$text} ; go through WeddingCache / WeddingFiles";
                } elseif (in_array($short, self::FORBIDDEN_FACADES, true) && ($after?->text === '::' || $before?->is(T_USE) || $after?->is(T_AS))) {
                    $found[] = "{$path}:{$token->line} uses the {$text} facade directly (call or alias) ; go through WeddingCache / WeddingFiles";
                } elseif (in_array($short, self::FORBIDDEN_FUNCTIONS, true) && ($tokens[$i + 1] ?? null)?->text === '(' && self::isCall($tokens, $i)) {
                    $found[] = "{$path}:{$token->line} calls {$text}() ; go through WeddingCache / WeddingFiles";
                }
            } elseif ($token->is(T_CONSTANT_ENCAPSED_STRING) && preg_match(self::CONTAINER_ID, trim($token->text, '\'"')) === 1 && self::isContainerAccess($tokens, $i)) {
                $found[] = "{$path}:{$token->line} resolves the container service {$token->text} ; go through WeddingCache / WeddingFiles";
            }
        }

        return $found;
    }

    /**
     * Vrai si la chaîne à `$i` est lue dans le conteneur : argument de `app()`, `resolve()`, `make()`, `makeWith()`,
     * `bound()`, `get()`, `has()` ou `offsetGet()`, ou indice `[...]` (`$this->app['cache']`, `Container::getInstance()['cache']`).
     * Un tableau littéral (`['files', 'x']`) n'est pas un accès.
     *
     * @param  list<PhpToken>  $tokens
     */
    private static function isContainerAccess(array $tokens, int $i): bool
    {
        $before = $tokens[$i - 1] ?? null;
        $owner = $tokens[$i - 2] ?? null;

        if ($before?->text === '(') {
            return in_array(strtolower(ltrim($owner?->text ?? '', '\\')), ['app', 'resolve', 'make', 'makewith', 'bound', 'get', 'has', 'offsetget'], true);
        }

        return $before?->text === '[' && ($owner?->is([T_VARIABLE, T_STRING]) || in_array($owner?->text, [')', ']'], true));
    }

    /**
     * Appels interdits dans un domaine, en plus de `directCacheOrStorage()` : chemins et fonctions de fichiers natives
     * (`public_path()`, `file_put_contents()`, `fopen()`…), et `dispatch(Closure)` : une closure mise en file n'a pas de
     * middleware (donc pas de contexte de mariage) ; un job est une classe `WeddingJob`.
     *
     * @return list<string>
     */
    public static function domainCalls(string $path, string $source): array
    {
        $tokens = self::code($source);
        $found = [];

        foreach ($tokens as $i => $token) {
            if ($token->is([T_REQUIRE, T_REQUIRE_ONCE, T_INCLUDE, T_INCLUDE_ONCE])) {
                $found[] = "{$path}:{$token->line} uses {$token->text} ; a domain loads no file by hand";

                continue;
            }

            if ($token->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED])) {
                $lower = strtolower(ltrim($token->text, '\\'));
                $short = strtolower(self::lastSegment($token->text));
                $next = $tokens[$i + 1] ?? null;

                if (self::startsWithForbiddenContainerNamespace($lower) || in_array($short, ['splfileobject', 'spltempfileobject', 'getfacadeaccessor'], true)) {
                    $found[] = "{$path}:{$token->line} uses {$token->text} ; a domain reaches no container, facade accessor or raw file object";
                } elseif ($next?->text === '::' && in_array($short, ['app', 'container'], true)) {
                    $found[] = "{$path}:{$token->line} calls {$token->text}:: ; a domain does not read the container";
                } elseif ($short === 'class_alias' && $next?->text === '(') {
                    $found[] = "{$path}:{$token->line} calls class_alias() ; it would rename a forbidden class";
                } elseif (in_array($short, ['store', 'storeas', 'storepublicly', 'storepubliclyas'], true) && $next?->text === '(' && ($tokens[$i - 1] ?? null)?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR])) {
                    $found[] = "{$path}:{$token->line} calls ->{$token->text}() ; an upload goes through WeddingFiles (S14)";
                }
            }

            if (! $token->is([T_STRING, T_NAME_FULLY_QUALIFIED]) || ($tokens[$i + 1] ?? null)?->text !== '(' || ! self::isCall($tokens, $i)) {
                continue;
            }

            $name = strtolower(ltrim($token->text, '\\'));

            if (in_array($name, self::RAW_FILE_FUNCTIONS, true)) {
                $found[] = "{$path}:{$token->line} calls {$name}() ; files go through WeddingFiles (private S3)";
            } elseif ($name === 'dispatch' && ($tokens[$i + 2] ?? null)?->is([T_FUNCTION, T_FN, T_STATIC])) {
                $found[] = "{$path}:{$token->line} dispatches a closure ; a queued closure has no wedding context, use a WeddingJob";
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
            if ($token->is(T_GLOBAL) || ($token->is(T_VARIABLE) && $token->text === '$GLOBALS')) {
                $found[] = "{$path}:{$token->line} uses global state ({$token->text}) ; it would outlive the request";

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

    /** Le conteneur, l'application et les façades maison : par eux, une chaîne `cache` donne le cache. */
    private static function startsWithForbiddenContainerNamespace(string $lowerName): bool
    {
        foreach (['illuminate\\container\\', 'illuminate\\contracts\\container\\', 'illuminate\\contracts\\foundation\\application', 'illuminate\\foundation\\application', 'illuminate\\support\\facades\\app', 'illuminate\\support\\facades\\facade'] as $namespace) {
            if (str_ends_with($namespace, '\\') ? str_starts_with($lowerName, $namespace) : $lowerName === $namespace) {
                return true;
            }
        }

        return false;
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
