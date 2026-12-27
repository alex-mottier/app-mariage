<?php

declare(strict_types=1);

use App\Support\Tenancy\WeddingJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Tests\Support\RuntimeRules;

/*
 * Isolation à l'exécution (S6, tâche 15). Complète tests/Arch/DomainBoundariesTest.php (frontières) ; les contournements
 * du scope Eloquent (`DB::table`, `withoutGlobalScopes`…) sont dans tests/Arch/TenantBypassTest.php.
 *
 * - Pest Arch : classes (use, noms qualifiés) ; lecture des jetons PHP : alias, appels de fonctions, identifiants de
 *   conteneur (voir RuntimeRules). Les dossiers lus sont ceux de la règle.
 */

const RUNTIME_ROOT = __DIR__.'/../..';

/**
 * Dossiers où l'état doit mourir avec la requête. Tout `app/` : le worker Octane sert toutes les requêtes avec les
 * mêmes classes, et `app/` n'a aujourd'hui aucune propriété `static`. Les domaines et `Support/Tenancy` sont le
 * minimum exigé par la tâche 15 ; une exception justifiée s'ajoutera ici, en liste blanche explicite.
 */
const STATELESS_DIRECTORIES = ['app'];

/**
 * Classes (ou traits, énumérations) déclarées sous un dossier de `app/`, d'après la convention PSR-4 `App\`.
 *
 * @return list<class-string>
 */
function runtimeClasses(string $directory): array
{
    $classes = [];

    foreach (RuntimeRules::files(RUNTIME_ROOT, $directory) as $path) {
        $class = 'App\\'.str_replace('/', '\\', substr($path, strlen('app/'), -strlen('.php')));

        if (class_exists($class) || trait_exists($class) || enum_exists($class) || interface_exists($class)) {
            $classes[] = $class;
        }
    }

    return $classes;
}

// Une règle par classe : avec une liste, `not->toBeUsedIn()` n'échoue que si TOUTES les cibles sont utilisées (vérifié
// en rejouant une violation). Classes nommées seulement : un espace de noms entier (`Illuminate\Cache`, `Aws`…) ferait
// lire tout le vendor à Pest Arch (mémoire épuisée) ; les espaces de noms sont couverts par la lecture des jetons.
foreach ([
    'Illuminate\Support\Facades\Cache',
    'Illuminate\Support\Facades\Storage',
    'Illuminate\Support\Facades\File',
    'Illuminate\Support\Facades\Redis',
    'Illuminate\Contracts\Cache\Repository',
    'Illuminate\Contracts\Cache\Factory',
    'Illuminate\Contracts\Filesystem\Filesystem',
    'Illuminate\Contracts\Filesystem\Factory',
    'Illuminate\Filesystem\FilesystemManager',
] as $forbidden) {
    arch("domains do not use {$forbidden}: go through WeddingCache and WeddingFiles")
        ->expect($forbidden)
        ->not->toBeUsedIn('App\Domains');
}

foreach (['cache', 'storage_path'] as $helper) {
    arch("domains do not call the {$helper}() helper")
        ->expect($helper)
        ->not->toBeUsedIn('App\Domains');
}

/*
 * Un `ShouldQueue` d'un domaine est un job, un mailable ou une notification : il implémente `WeddingJob` (le
 * middleware lit son `wedding_id`) et utilise `Queueable`. Un listener en file n'a pas d'état où porter l'id : il est
 * refusé (il n'utilise pas `Queueable`) ; un listener synchrone expédie un `WeddingJob`.
 */
it('makes every queued class of a domain a wedding job, and allows no queued listener', function (): void {
    $violations = [];

    foreach (runtimeClasses('app/Domains') as $class) {
        if (! is_subclass_of($class, ShouldQueue::class)) {
            continue;
        }

        if (! is_subclass_of($class, WeddingJob::class)) {
            $violations[] = "{$class} is queued but is not a WeddingJob";
        }

        if (! in_array(Queueable::class, class_uses_recursive($class), true)) {
            $violations[] = "{$class} is queued without Queueable: a queued listener is not allowed, dispatch a WeddingJob from a synchronous listener";
        }
    }

    expect($violations)->toBe([]);
});

/**
 * Seuls ces fichiers de `app/` touchent au cache ou au stockage directement : les helpers de mariage, et le limiteur de
 * débit de connexion (et de réinitialisation du mot de passe) et le défi TOTP de la console (clés par utilisateur et par IP, pas par mariage) et celui des écritures du module Invités (clé
 * compte + slug, compteur de requêtes sans donnée de mariage, tâche 26). Tout le reste de `app/` (domaines, traits et
 * classes de `Support` qu'un domaine emploierait) passe par `WeddingCache` / `WeddingFiles`.
 */
const DIRECT_ACCESS_ALLOWLIST = [
    'app/Support/Tenancy/WeddingCache.php',
    'app/Support/Tenancy/WeddingFiles.php',
    'app/Providers/AccessLinkRateLimitServiceProvider.php',
    'app/Providers/AdminLoginRateLimitServiceProvider.php',
    'app/Providers/PasswordResetRateLimitServiceProvider.php',
    'app/Http/Controllers/Admin/AdminTotpController.php',
    'app/Providers/FortifyServiceProvider.php',
    'app/Providers/GuestSiteRateLimitServiceProvider.php',
    'app/Providers/GuestWriteRateLimitServiceProvider.php',
    'app/Providers/TeamWriteRateLimitServiceProvider.php',
];

it('has no direct cache, storage or rate limiter access in app/, outside the explicit allowlist', function (): void {
    $violations = [];

    foreach (RuntimeRules::files(RUNTIME_ROOT, 'app') as $path) {
        if (in_array($path, DIRECT_ACCESS_ALLOWLIST, true)) {
            continue;
        }

        $violations = [...$violations, ...RuntimeRules::directCacheOrStorage($path, (string) file_get_contents(RUNTIME_ROOT.'/'.$path))];
    }

    expect($violations)->toBe([]);
});

it('has no raw file function, path helper or dispatched closure in the domains', function (): void {
    $violations = [];

    foreach (RuntimeRules::files(RUNTIME_ROOT, 'app/Domains') as $path) {
        $violations = [...$violations, ...RuntimeRules::domainCalls($path, (string) file_get_contents(RUNTIME_ROOT.'/'.$path))];
    }

    expect($violations)->toBe([]);
});

it('keeps no state that outlives a request in app/', function (): void {
    $violations = [];

    foreach (STATELESS_DIRECTORIES as $directory) {
        foreach (RuntimeRules::files(RUNTIME_ROOT, $directory) as $path) {
            $violations = [...$violations, ...RuntimeRules::mutableState($path, (string) file_get_contents(RUNTIME_ROOT.'/'.$path))];
        }
    }

    expect($violations)->toBe([]);
});

it('declares no static property on any class of app/, whatever its type', function (): void {
    $statics = [];

    foreach (STATELESS_DIRECTORIES as $directory) {
        foreach (runtimeClasses($directory) as $class) {
            // Les propriétés `static` héritées du framework (modèles Eloquent…) ne sont pas les nôtres.
            foreach ((new ReflectionClass($class))->getProperties(ReflectionProperty::IS_STATIC) as $property) {
                if ($property->getDeclaringClass()->getName() === $class) {
                    $statics[] = "{$class}::\${$property->getName()}";
                }
            }
        }
    }

    expect($statics)->toBe([]);
});

describe('the cache and storage rule', function (): void {
    $violations = fn (string $code): array => RuntimeRules::directCacheOrStorage('app/Domains/Guests/Internal/Foo.php', "<?php\n{$code}\n");

    it('rejects every spelling of a direct access', function (string $code) use ($violations): void {
        expect($violations($code))->not->toBe([]);
    })->with([
        'facade call' => 'Cache::get("k");',
        'facade, global alias' => '\Cache::put("k", 1);',
        'facade, qualified' => 'Facades\Storage::disk("s3");',
        'facade, fully qualified' => '\Illuminate\Support\Facades\Storage::get("a");',
        'File facade' => 'File::put($p, $c);',
        'Redis facade' => 'Redis::get("k");',
        'use of the facade' => 'use Illuminate\Support\Facades\Cache;',
        'use of an alias' => 'use Illuminate\Support\Facades\Storage as Disk;',
        'use of the cache contract' => 'use Illuminate\Contracts\Cache\Repository;',
        'use of the filesystem contract' => 'use Illuminate\Contracts\Filesystem\Filesystem;',
        'use of Flysystem' => 'use League\Flysystem\Filesystem;',
        'cache() helper' => '$x = cache("k");',
        'cache() helper, fully qualified' => '$x = \cache()->get("k");',
        'storage_path() helper' => '$p = storage_path("app");',
        'container id' => '$c = app("cache");',
        'container id, double quotes' => "\$c = app('filesystem.disk');",
        'upper case' => 'CACHE::get("k");',
        'root alias' => 'use Cache as Store; Store::get("k");',
        'root alias, storage' => 'use Storage as Disk;',
        'PSR-16' => 'use Psr\SimpleCache\CacheInterface;',
        'PSR-6' => 'use Psr\Cache\CacheItemPoolInterface;',
        'PSR container' => 'use Psr\Container\ContainerInterface;',
        'container id, psr6' => '$c = app("cache.psr6");',
        'container id, resolve()' => '$c = resolve("filesystem");',
        'container id, make()' => '$c = $this->container->make("redis");',
        'container id, files' => '$c = app("files");',
        'container get()' => '$c = app()->get("cache");',
        'container facade get()' => '$c = App::get("cache");',
        'container offset, getInstance' => '$c = Container::getInstance()["cache"];',
        'container offset, app property' => '$c = $this->app["cache"];',
        'container offsetGet' => '$c = $this->app->offsetGet("filesystem");',
        'container offset, redis' => '$c = $app[\'redis.connection\'];',
        'rate limiter facade' => 'RateLimiter::hit("k");',
        'rate limiter, fully qualified' => '\Illuminate\Support\Facades\RateLimiter::attempt("k", 5, fn () => 1);',
    ]);

    it('allows what is not a direct access', function (string $code) use ($violations): void {
        expect($violations($code))->toBe([]);
    })->with([
        'the helpers' => 'use App\Support\Tenancy\WeddingCache; $cache->get("k");',
        'a method named cache' => '$this->cache("k"); $x->cache();',
        'a method named storage_path' => '$this->storage_path();',
        'a function declared cache' => 'function cache() {}',
        'a comment' => '// Cache::get("k") and cache() are forbidden',
        'a PHPDoc' => '/** @see Illuminate\Support\Facades\Storage */ function f() {}',
        'a string' => '$s = "Cache::get";',
        'a class constant named Cache' => '$x = Foo::CACHE;',
        'a plain string' => '$s = app("cached-view"); $t = "files-list";',
        'an array literal' => '$a = ["files", "cache"]; $b = [\'redis\'];',
        'an unrelated get' => '$x = $collection->get("name"); $y = $row["files_count"];',
    ]);
});

describe('the domain calls rule', function (): void {
    $violations = fn (string $code): array => RuntimeRules::domainCalls('app/Domains/Guests/Internal/Foo.php', "<?php\n{$code}\n");

    it('rejects raw files, path helpers and dispatched closures', function (string $code) use ($violations): void {
        expect($violations($code))->not->toBe([]);
    })->with([
        'file_put_contents' => 'file_put_contents(public_path("x.txt"), "a");',
        'public_path' => '$p = public_path("x");',
        'base_path' => '$p = base_path(".env");',
        'fopen' => '$h = fopen("/tmp/x", "w");',
        'fully qualified' => '\file_get_contents($p);',
        'unlink' => 'unlink($p);',
        'dispatch of a closure' => 'dispatch(function () { return 1; });',
        'dispatch of an arrow function' => 'dispatch(fn () => 1);',
        'dispatch of a static closure' => 'dispatch(static fn () => 1);',
        'SplFileObject' => '$f = new SplFileObject("/tmp/x", "w");',
        'SplFileObject, qualified' => '$f = new \SplFileObject("/tmp/x");',
        'require' => 'require base_path("x.php");',
        'include_once' => 'include_once "/etc/x.php";',
        'class_alias' => 'class_alias("Illuminate\\Support\\Facades\\Cache", "Store");',
        'custom facade' => 'final class CacheFacade extends \Illuminate\Support\Facades\Facade { protected static function getFacadeAccessor(): string { return "cache"; } }',
        'facade accessor alone' => 'function getFacadeAccessor() { return "filesystem"; }',
        'container class' => 'use Illuminate\Container\Container;',
        'container contract' => 'use Illuminate\Contracts\Container\Container;',
        'application contract' => 'use Illuminate\Contracts\Foundation\Application;',
        'App facade' => 'use Illuminate\Support\Facades\App;',
        'App facade, root alias' => 'App::make("cache");',
        'Container::getInstance' => 'Container::getInstance();',
        'upload store' => '$path = $request->file("photo")->store("photos");',
        'upload storeAs' => '$request->photo->storeAs("p", "a.jpg");',
        'upload storePublicly' => '$f?->storePublicly("p");',
    ]);

    it('allows what is not a raw file or a closure', function (string $code) use ($violations): void {
        expect($violations($code))->toBe([]);
    })->with([
        'dispatch of a job' => 'dispatch(new SendReminder($id));',
        'a method named copy' => '$this->copy(); $x->unlink();',
        'a declared function' => 'function file() {}',
        'defer' => 'defer(fn () => 1);',
        'a store function of our own' => 'store($x); $this->stores(); Foo::store($y);',
        'a class named Application' => 'use App\Domains\Guests\Public\Application;',
    ]);
});

describe('the static state rule', function (): void {
    $violations = fn (string $code): array => RuntimeRules::mutableState('app/Domains/Guests/Internal/Foo.php', "<?php\n{$code}\n");

    it('rejects state that outlives a request', function (string $code) use ($violations): void {
        expect($violations($code))->not->toBe([]);
    })->with([
        'static property' => 'class A { public static $x; }',
        'private static, with a default' => 'class A { private static array $cache = []; }',
        'nullable typed static' => 'class A { protected static ?int $n = null; }',
        'static first' => 'class A { static public string $s = ""; }',
        'union typed static' => 'class A { public static int|string $s = 1; }',
        'static variable in a method' => 'class A { function f() { static $memo = []; return $memo; } }',
        'static variable in a function' => 'function f() { static $n = 0; return ++$n; }',
        'global keyword' => 'function f() { global $config; }',
        'trait' => 'trait T { private static $instance; }',
        'GLOBALS read' => '$x = $GLOBALS["config"];',
        'GLOBALS write' => 'function f() { $GLOBALS["n"] = 1; }',
        'anonymous class' => '$o = new class { public static $x; };',
    ]);

    it('allows what keeps no state', function (string $code) use ($violations): void {
        expect($violations($code))->toBe([]);
    })->with([
        'class constant' => 'class A { public const array X = [1]; private const Y = "y"; }',
        'static method' => 'class A { public static function make(): static { return new static; } }',
        'static::' => 'class A { function f() { return static::class . static::make(); } }',
        'new static with arguments' => 'class A { function f($x) { return new static($x); } }',
        'return type' => 'class A { function f(): ?static { return $this; } function g(): static|null { return null; } }',
        'static closure' => '$f = static fn ($x) => $x; $g = static function ($y) { return $y; };',
        'instanceof static' => 'class A { function f($o) { if ($o instanceof static) { $x = 1; } } }',
        'a comment' => '// public static $x; static $y;',
    ]);
});
