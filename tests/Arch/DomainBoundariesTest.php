<?php

declare(strict_types=1);

use Tests\Support\DomainBoundaries;

const APP_DIR = __DIR__.'/../../app';

/*
 * Frontières de domaines (ADR 002, CLAUDE.md). Générique : le test lit app/Domains, il ne liste aucun domaine.
 */

it('keeps every domain behind its Public area', function () {
    $violations = [];

    foreach (DomainBoundaries::files(APP_DIR) as $path) {
        $violations = [...$violations, ...DomainBoundaries::violations($path, (string) file_get_contents(APP_DIR.'/'.$path))];
    }

    expect($violations)->toBe([]);
});

it('only puts Public and Internal at the root of a domain', function () {
    expect(DomainBoundaries::misplacedFolders(APP_DIR.'/Domains'))->toBe([]);
});

describe('the rule itself', function () {
    it('allows a domain to use another domain Public area', function () {
        $source = "<?php\nuse App\\Domains\\Planning\\Public\\Queries\\ListTasks;\n";

        expect(DomainBoundaries::violations('Domains/Guests/Internal/Foo.php', $source))->toBe([]);
    });

    it('rejects another domain Internal area, by use statement or inline name', function () {
        $use = "<?php\nuse App\\Domains\\Planning\\Internal\\Task;\n";
        $inline = "<?php\n\$x = new \\App\\Domains\\Planning\\Internal\\Task();\n";

        expect(DomainBoundaries::violations('Domains/Guests/Public/Foo.php', $use))->toHaveCount(1)
            ->and(DomainBoundaries::violations('Domains/Guests/Public/Foo.php', $inline))->toHaveCount(1);
    });

    it('rejects a reference to anything but Public, including the domain root', function () {
        $source = "<?php\nuse App\\Domains\\Planning\\Task;\n";

        expect(DomainBoundaries::violations('Domains/Guests/Public/Foo.php', $source))->toHaveCount(1);
    });

    it('allows a domain to use itself and Core', function () {
        $source = "<?php\nuse App\\Domains\\Guests\\Internal\\Guest;\nuse App\\Domains\\Core\\Weddings\\Wedding;\n";

        expect(DomainBoundaries::violations('Domains/Guests/Public/Foo.php', $source))->toBe([]);
    });

    it('rejects Core depending on a domain', function () {
        $source = "<?php\nuse App\\Domains\\Guests\\Public\\Queries\\ListGuests;\n";

        expect(DomainBoundaries::violations('Domains/Core/Weddings/Foo.php', $source))->toHaveCount(1);
    });

    it('rejects code outside the domains reaching an Internal area', function () {
        $source = "<?php\nuse App\\Domains\\Guests\\Internal\\Guest;\nuse App\\Domains\\Guests\\Public\\Queries\\ListGuests;\n";

        expect(DomainBoundaries::violations('Http/Controllers/Foo.php', $source))->toHaveCount(1);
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
