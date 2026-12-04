<?php

declare(strict_types=1);

use App\Http\Data\UserData;
use App\Models\User;
use Illuminate\Database\Eloquent\MassAssignmentException;

/*
 * S11 : `is_platform_admin` n'est jamais assignable en masse, ni par le modèle, ni par l'inscription.
 */

it('is not mass assignable', function (): void {
    expect((new User)->isFillable('is_platform_admin'))->toBeFalse();

    $user = new User;

    try {
        $user->fill(['name' => 'X', 'email' => 'x@example.com', 'password' => 'secret-pass-123', 'is_platform_admin' => true]);
    } catch (MassAssignmentException) {
        // Selon la configuration d'Eloquent, l'attribut est refusé ou ignoré : dans les deux cas il n'est pas posé.
    }

    expect($user->getAttribute('is_platform_admin'))->not->toBeTrue();
});

it('stays false when an account is created from a mass assignment or by registration', function (): void {
    $created = User::query()->create(['name' => 'X', 'email' => 'x@example.com', 'password' => 'secret-pass-123', 'is_platform_admin' => true]);

    $this->post(route('register.store'), [
        'name' => 'Y',
        'email' => 'y@example.com',
        'password' => 'correct-horse-battery-9',
        'password_confirmation' => 'correct-horse-battery-9',
        'is_platform_admin' => '1',
    ]);

    expect($created->fresh()->is_platform_admin)->toBeFalse()
        ->and(User::query()->where('email', 'y@example.com')->firstOrFail()->is_platform_admin)->toBeFalse();
});

it('is false by default and not exposed in the shared user DTO', function (): void {
    $user = User::factory()->create();

    expect($user->fresh()->is_platform_admin)->toBeFalse()
        ->and(array_keys(UserData::fromModel($user)->toArray()))->not->toContain('is_platform_admin', 'isPlatformAdmin');
});
