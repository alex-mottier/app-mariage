<?php

declare(strict_types=1);

use Tests\Support\ReservedClasses;

/*
 * Tâche 22b2a (S5, S11, m293) : un mariage ne se crée qu'avec une trace. Pest Arch ne voit ni une fermeture dans
 * `routes/` ni une chaîne de classe ; cette lecture du texte source les attrape.
 */

const RESERVED_ROOT = __DIR__.'/../..';

it('names a reserved class only from its permitted files', function () {
    $violations = [];

    foreach (ReservedClasses::files(RESERVED_ROOT) as $path) {
        array_push($violations, ...ReservedClasses::violations($path, (string) file_get_contents(RESERVED_ROOT.'/'.$path)));
    }

    expect($violations)->toBe([]);
});

it('catches a route closure that creates a wedding', function () {
    $source = "<?php\nRoute::get('/quick', fn () => app(\\App\\Domains\\Core\\Public\\Actions\\CreateWedding::class));\n";

    expect(ReservedClasses::violations('routes/web.php', $source))->not->toBe([]);
});

it('catches a class-name string, with doubled or single backslashes', function () {
    $doubled = "<?php\nclass X { function f() { return app('App\\\\Domains\\\\Core\\\\Public\\\\Actions\\\\CreateWedding'); } }\n";
    $single = "<?php\nclass X { function f() { return app('App\\Domains\\Core\\Public\\Actions\\CreateWedding'); } }\n";

    expect(ReservedClasses::violations('app/X.php', $doubled))->not->toBe([])
        ->and(ReservedClasses::violations('app/X.php', $single))->not->toBe([]);
});

it('catches the audited Action called from an unlisted file', function () {
    $source = "<?php\nuse App\\Domains\\Access\\Public\\Actions\\CreateWeddingAsPlatformAdmin;\nfinal class Y { function f() { app(CreateWeddingAsPlatformAdmin::class); } }\n";

    expect(ReservedClasses::violations('app/Http/Controllers/Y.php', $source))->not->toBe([]);
});

it('lets permitted files, declaring files, comments and longer names through', function () {
    $call = "<?php\nuse App\\Domains\\Core\\Public\\Actions\\CreateWedding;\napp(CreateWedding::class);\n";
    $comment = "<?php\n/** Voir CreateWedding. */\n// CreateWedding\nclass Z {}\n";
    $longer = "<?php\nclass CreateWeddingController {}\n";

    expect(ReservedClasses::violations('app/Domains/Access/Public/Actions/CreateWeddingAsPlatformAdmin.php', $call))->toBe([])
        ->and(ReservedClasses::violations('app/Domains/Core/Public/Actions/CreateWedding.php', $call))->toBe([])
        ->and(ReservedClasses::violations('app/Z.php', $comment))->toBe([])
        ->and(ReservedClasses::violations('app/Http/Controllers/Admin/CreateWeddingController.php', $longer))->toBe([]);
});
