<?php

declare(strict_types=1);

use App\Models\User;

/*
 * S8 : le back-office n'est jamais mis en cache ; la déconnexion vide l'historique Inertia du navigateur.
 */

it('sends no-store and private on authenticated back-office pages', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get(route('dashboard'))->assertOk();

    expect($response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');
});

it('clears the Inertia history on logout', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('logout'))->assertRedirect();

    expect(session('inertia.clear_history'))->toBeTrue();
    $this->assertGuest();
});
