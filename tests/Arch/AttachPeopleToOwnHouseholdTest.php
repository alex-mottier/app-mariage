<?php

declare(strict_types=1);

/*
 * `AttachPeopleToOwnHousehold` est une Action publique sans acteur ni audit, gardée pour la seule migration de rattachement
 * (24e1) : depuis la contrainte `people.household_id` non nul elle ne fait plus rien. Une migration ne peut pas importer un
 * `Internal` (`DomainBoundariesTest`) et on ne réécrit pas une migration existante : l'Action reste publique, mais aucun
 * autre fichier du code (app, database, routes, config, bootstrap) ne doit la nommer (m165). À retirer avec la migration.
 */
it('is referenced only by its own file and the attach migration', function () {
    $allowed = [
        'app/Domains/Guests/Public/Actions/AttachPeopleToOwnHousehold.php',
        'database/migrations/2026_12_12_100000_attach_people_without_household.php',
    ];
    $root = realpath(__DIR__.'/../..');
    $offenders = [];

    foreach (['app', 'bootstrap', 'config', 'database', 'routes'] as $folder) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$folder, FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            $relative = substr($file->getPathname(), strlen($root) + 1);

            if ($file->getExtension() === 'php' && ! in_array($relative, $allowed, true)
                && str_contains((string) file_get_contents($file->getPathname()), 'AttachPeopleToOwnHousehold')) {
                $offenders[] = $relative;
            }
        }
    }

    expect($offenders)->toBe([]);
});
