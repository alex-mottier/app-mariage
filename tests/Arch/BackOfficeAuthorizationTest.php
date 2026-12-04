<?php

declare(strict_types=1);

use Tests\Support\RuntimeRules;

/*
 * S9 (tâche 20) : pas de `Gate::before` ni
 * `Gate::after` (ils ouvriraient tous les mariages, admin de la plateforme compris, S11).
 */

it('never registers Gate::before or Gate::after (a global gate would open every wedding)', function (): void {
    $hits = [];

    foreach (RuntimeRules::files(__DIR__.'/../..', 'app') as $path) {
        $code = (string) file_get_contents(__DIR__.'/../../'.$path);

        if (preg_match('/\bGate\b/', $code) === 1 && preg_match('/(?:::|->)\s*(?:before|after)\s*\(/i', $code) === 1) {
            $hits[] = $path;
        }
    }

    expect($hits)->toBe([]);
});
