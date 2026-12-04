<?php

declare(strict_types=1);

use Tests\Support\Authorization\GlobalGateRules;
use Tests\Support\RuntimeRules;

/*
 * S9 (tâche 20) : pas de `Gate::before` ni `Gate::after`, ni de méthode `before`/`after` dans une Policy (ils ouvriraient
 * tous les mariages, admin de la plateforme compris, S11).
 */

/** @return list<string> */
function authorizationSourceFiles(): array
{
    $root = __DIR__.'/../..';

    return [...RuntimeRules::files($root, 'app'), ...RuntimeRules::files($root, 'bootstrap')];
}

it('never registers Gate::before or Gate::after (a global gate would open every wedding)', function (): void {
    $hits = [];

    foreach (authorizationSourceFiles() as $path) {
        if (GlobalGateRules::registersGlobalGate((string) file_get_contents(__DIR__.'/../../'.$path))) {
            $hits[] = $path;
        }
    }

    expect($hits)->toBe([]);
});

it('never declares before() or after() in a Policy (the platform-admin bypass)', function (): void {
    $hits = [];

    foreach (authorizationSourceFiles() as $path) {
        if (GlobalGateRules::policyDeclaresBeforeOrAfter($path, (string) file_get_contents(__DIR__.'/../../'.$path))) {
            $hits[] = $path;
        }
    }

    expect($hits)->toBe([]);
});

it('detects the global gate under every spelling', function (string $code): void {
    expect(GlobalGateRules::registersGlobalGate($code))->toBeTrue();
})->with([
    'facade' => 'Gate::before(fn () => true);',
    'facade after' => 'Gate::after(fn () => true);',
    'lowercase facade' => 'gate::before(fn () => true);',
    'app array access' => '$this->app[\'gate\']->before(fn () => true);',
    'app helper' => 'app(\'gate\')->before(fn () => true);',
    'resolve helper' => 'resolve(\'gate\')->after(fn () => true);',
    'class constant' => 'app(Gate::class)->before(fn () => true);',
    'spaced' => 'Gate :: before (fn () => true);',
]);

it('ignores code that never touches the gate', function (): void {
    expect(GlobalGateRules::registersGlobalGate('$this->user->can(\'x\'); $q->before($x);'))->toBeFalse();
});

it('detects before() or after() declared in a Policy only', function (): void {
    $code = 'final class WeddingPolicy { public function before(User $u): ?bool { return true; } }';

    expect(GlobalGateRules::policyDeclaresBeforeOrAfter('app/Domains/X/Internal/WeddingPolicy.php', $code))->toBeTrue()
        ->and(GlobalGateRules::policyDeclaresBeforeOrAfter('app/Domains/X/Internal/WeddingPolicy.php', str_replace('before', 'AFTER', $code)))->toBeTrue()
        ->and(GlobalGateRules::policyDeclaresBeforeOrAfter('app/Domains/X/Internal/Other.php', $code))->toBeFalse();
});
