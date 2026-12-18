<?php

declare(strict_types=1);

use App\Domains\Access\Internal\AccountInvitationIndex;
use App\Domains\Access\Internal\InvitationLinkIndex;
use App\Domains\Access\Internal\MembershipIndex;
use App\Models\User;
use Database\Factories\WeddingFactory;
use Database\Seeders\DatabaseSeeder;
use Tests\Support\Tenancy\Note;
use Tests\Support\Tenancy\TenantAB;
use Tests\Support\Tenancy\UnscopedNote;
use Tests\Support\WeddingModelCoverage;

/*
 * B1 (relecture sécurité tâche 16) : tout modèle de `app/` dont la table porte `wedding_id` utilise `BelongsToWedding`.
 * Liste blanche explicite : classe => raison. Le schéma est celui des migrations (RefreshDatabase) et des tables de test.
 */

const COVERAGE_ALLOWLIST = [
    MembershipIndex::class => 'index des appartenances d\'un compte, en lecture seule (requête de base RootQueryBuilder : un compte désigné, aucune écriture) ; Membership porte le trait',
    InvitationLinkIndex::class => 'index des liens d\'invitation, en lecture seule (requête de base RootQueryBuilder : une empreinte de jeton désignée, aucune écriture) ; InvitationLink porte le trait',
    AccountInvitationIndex::class => 'index des liens d\'accès, en lecture seule (requête de base RootQueryBuilder : une empreinte de jeton désignée, aucune écriture) ; AccountInvitation porte le trait',
];

it('has no model of app/ on a wedding table without BelongsToWedding', function (): void {
    expect(WeddingModelCoverage::violations(WeddingModelCoverage::appClasses(base_path()), COVERAGE_ALLOWLIST))->toBe([]);
});

it('reads the real schema: the migrated tables have no stray wedding_id', function (): void {
    // Garde-fou du test lui-même : il voit les classes autoloadées en production (`app/`, factories, seeders), dont `User`.
    expect(WeddingModelCoverage::appClasses(base_path()))->toContain(User::class, WeddingFactory::class, DatabaseSeeder::class)
        ->and(WeddingModelCoverage::violations([User::class]))->toBe([]);
});

it('fails for a model without the trait on a wedding table (the probe)', function (): void {
    $violations = WeddingModelCoverage::violations([UnscopedNote::class, Note::class]);

    expect($violations)->toHaveCount(1)
        ->and($violations[0])->toContain(UnscopedNote::class)->toContain('tenancy_test_notes');
});

it('lets an explicit allowlist entry through, and refuses a stale or unexplained one', function (): void {
    expect(WeddingModelCoverage::violations([UnscopedNote::class], [UnscopedNote::class => 'table globale, colonne sans rapport']))->toBe([])
        ->and(WeddingModelCoverage::violations([User::class], [User::class => 'inutile']))->toHaveCount(1)
        ->and(WeddingModelCoverage::violations([UnscopedNote::class], [UnscopedNote::class => ' ']))->toHaveCount(1);
});

it('proves the leak the test is there to prevent: a model without the trait reads every wedding', function (): void {
    $ab = TenantAB::fresh();
    $ab->seed(fn (string $label) => Note::create(['body' => $label]));
    $ab->actAsA();

    $leaked = UnscopedNote::query()->pluck('body')->all();

    expect($leaked)->toHaveCount(2);
});
