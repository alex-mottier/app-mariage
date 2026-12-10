<?php

declare(strict_types=1);

use App\Console\Local\DemoInvitationUrl;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Console\Application;
use Illuminate\Support\Facades\Artisan;

/*
 * Tâche 31c : l'adresse d'invitation de démonstration ne sort qu'en local (S2).
 */

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
    Artisan::registerCommand(app(DemoInvitationUrl::class));
});

it('is not registered outside the local environment', function (): void {
    // L'environnement de test n'est pas `local` : le fournisseur n'a pas enregistré la commande.
    expect(app()->environment('local'))->toBeFalse();
    $names = array_keys((new Application(app(), app('events'), '1'))->all());

    expect($names)->not->toContain('demo:invitation');
});

it('refuses to print any token outside the local environment', function (): void {
    $this->artisan('demo:invitation')->assertFailed()->expectsOutputToContain('local');
});

it('prints the invitation url of a demo household in the local environment, and the same one again', function (): void {
    app()->detectEnvironment(fn (): string => 'local');

    Artisan::call('demo:invitation');
    $first = trim(Artisan::output());

    expect($first)->toContain('://demo.'.config('hosts.guest_domain'))->toContain('/i/');

    Artisan::call('demo:invitation');
    expect(trim(Artisan::output()))->toBe($first);
});

it('fails cleanly for an unknown wedding or household, without a token', function (): void {
    app()->detectEnvironment(fn (): string => 'local');

    $this->artisan('demo:invitation', ['slug' => 'inconnu'])->assertFailed();
    $this->artisan('demo:invitation', ['--household' => 'Personne'])->assertFailed();
});
