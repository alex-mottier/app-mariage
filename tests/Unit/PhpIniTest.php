<?php

declare(strict_types=1);

/*
 * Tâche 31b (S2, S12) : les arguments des traces de pile (jeton d'invitation, allergies) ne doivent jamais atteindre
 * les journaux. Le fichier est copié dans l'image `base`, dont héritent les étages `dev` et `prod`.
 */

it('hides exception arguments in the image php.ini shared by the dev and prod stages', function (): void {
    $ini = file_get_contents(dirname(__DIR__, 2).'/docker/php/php.ini');
    $dockerfile = file_get_contents(dirname(__DIR__, 2).'/Dockerfile');

    expect($ini)->toMatch('/^\s*zend\.exception_ignore_args\s*=\s*(On|1)\s*$/mi')
        ->and($dockerfile)->toContain('COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-app.ini');

    // Le COPY est dans l'étage `base`, avant `tools`, `dev` et `prod` : aucun étage ne le remplace.
    expect(strpos($dockerfile, 'zz-app.ini'))->toBeLessThan(strpos($dockerfile, 'FROM base AS prod'))
        ->and(strpos($dockerfile, 'zz-app.ini'))->toBeGreaterThan(strpos($dockerfile, 'FROM ${FRANKENPHP_IMAGE} AS base'))
        ->and(strpos($dockerfile, 'zz-app.ini'))->toBeLessThan(strpos($dockerfile, 'FROM base AS tools'));
});
