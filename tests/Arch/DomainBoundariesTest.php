<?php

declare(strict_types=1);

use Tests\Support\DomainBoundaries;

/*
 * Frontières de domaines (ADR 002, CLAUDE.md). Générique : les tests lisent app/Domains, aucun domaine n'est listé.
 *
 * - Pest Arch : classes (use groupés, noms relatifs, app/, database/ et tests/ chargés par Composer) ;
 * - lecture du texte source : chaînes de classe littérales, routes/, config/ (voir DomainBoundaries).
 */

const PROJECT_ROOT = __DIR__.'/../..';

/** @var list<string> $domains */
$domains = array_map('basename', glob(PROJECT_ROOT.'/app/Domains/*', GLOB_ONLYDIR) ?: []);

foreach ($domains as $domain) {
    if ($domain === DomainBoundaries::CORE) {
        $others = array_map(
            static fn (string $d): string => "App\\Domains\\{$d}",
            array_values(array_diff($domains, [DomainBoundaries::CORE])),
        );

        if ($others !== []) {
            arch('Core depends on no other domain')
                ->expect('App\Domains\Core')
                ->not->toUse($others);
        }

        continue;
    }

    arch("{$domain} Internal is only used inside {$domain}")
        ->expect("App\\Domains\\{$domain}\\Internal")
        ->toOnlyBeUsedIn("App\\Domains\\{$domain}");
}

it('has no class-name string or route/config file crossing a domain boundary', function () {
    $violations = [];

    foreach (DomainBoundaries::files(PROJECT_ROOT) as $path) {
        $violations = [...$violations, ...DomainBoundaries::violations($path, (string) file_get_contents(PROJECT_ROOT.'/'.$path))];
    }

    expect($violations)->toBe([]);
});

it('only puts Public and Internal at the root of a domain', function () {
    expect(DomainBoundaries::misplacedFolders(PROJECT_ROOT.'/app/Domains'))->toBe([]);
});

describe('the text rule', function () {
    $violations = fn (string $path, string $code): array => DomainBoundaries::violations($path, "<?php\n{$code}\n");

    it('allows a domain to use another domain Public area, itself and Core', function () use ($violations) {
        expect($violations('app/Domains/Guests/Internal/Foo.php', 'use App\Domains\Planning\Public\Queries\ListTasks;'))->toBe([])
            ->and($violations('app/Domains/Guests/Public/Foo.php', 'use App\Domains\Guests\Internal\Guest; use App\Domains\Core\Weddings\Wedding;'))->toBe([])
            ->and($violations('app/Domains/Guests/Public/Foo.php', 'use App\Domains\Planning\{Public\B, Public\C};'))->toBe([])
            ->and($violations('app/Http/Foo.php', 'use App\Domains\Planning\{Public\B};'))->toBe([]);
    });

    it('rejects a reference to another domain Internal, in every spelling', function (string $code) use ($violations) {
        expect($violations('app/Domains/Guests/Public/Foo.php', $code))->toHaveCount(1)
            ->and($violations('routes/web.php', $code))->toHaveCount(1);
    })->with([
        'use' => 'use App\Domains\Planning\Internal\Task;',
        'inline name' => '$x = new \App\Domains\Planning\Internal\Task();',
        'group below the domain' => 'use App\Domains\Planning\{Internal\Task, Public\B};',
        'group of one' => 'use App\Domains\{Planning\Internal\Task};',
        'group at App' => 'use App\{Domains\Planning\Internal\Task};',
        'single-quoted string, doubled backslashes' => "\$c = 'App\\\\Domains\\\\Planning\\\\Internal\\\\Task';",
        'double-quoted string, doubled backslashes' => '$c = "App\\\\Domains\\\\Planning\\\\Internal\\\\Task";',
        'single-quoted string, single backslashes' => "\$c = 'App\\Domains\\Planning\\Internal\\Task';",
        'lower case' => 'use app\domains\planning\internal\Task;',
        'domain root' => 'use App\Domains\Planning\Task;',
    ]);

    it('rejects Core depending on a domain', function () use ($violations) {
        expect($violations('app/Domains/Core/Weddings/Foo.php', 'use App\Domains\Guests\Public\Queries\ListGuests;'))->toHaveCount(1);
    });

    it('rejects code outside the domains reaching an Internal area', function () use ($violations) {
        expect($violations('database/factories/FooFactory.php', 'use App\Domains\Guests\Internal\Guest;'))->toHaveCount(1);
    });

    it('detects a folder other than Public and Internal at the root of a domain', function () {
        $root = sys_get_temp_dir().'/domains-'.bin2hex(random_bytes(4));
        mkdir($root.'/Foo/Public', 0777, true);
        mkdir($root.'/Foo/Models', 0777, true);

        expect(DomainBoundaries::misplacedFolders($root))->toBe(['Foo/Models']);

        rmdir($root.'/Foo/Public');
        rmdir($root.'/Foo/Models');
        rmdir($root.'/Foo');
        rmdir($root);
    });
});
