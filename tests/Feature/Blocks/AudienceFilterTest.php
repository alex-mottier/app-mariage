<?php

declare(strict_types=1);

use App\Domains\Core\Internal\Wedding;
use App\Support\Blocks\AudienceFilter;
use App\Support\Blocks\GuestViewer;
use App\Support\Tenancy\WeddingContext;
use App\Support\Tenancy\WeddingContextMismatch;

/*
 * Matrice complète de l'audience (S8) : chaque genre d'audience contre un visiteur anonyme, un foyer du mariage du contexte
 * (dans le groupe visé, hors groupe) et un foyer d'un AUTRE mariage (refusé avec une exception, jamais traité comme un invité).
 */

const GROUP_A = '0194f0aa-0000-7000-8000-00000000000a';
const GROUP_B = '0194f0aa-0000-7000-8000-00000000000b';

beforeEach(function (): void {
    $this->wedding = Wedding::factory()->create(['slug' => 'demo']);
    $this->other = Wedding::factory()->create(['slug' => 'autre']);
    app(WeddingContext::class)->set($this->wedding);
});

function audience(string $kind, array $groups = []): array
{
    return ['kind' => $kind, 'groups' => array_map(fn (string $id): array => ['groupId' => $id], $groups)];
}

it('decides visibility for every audience kind and visitor', function (array $audience, string $viewer, bool $expected): void {
    $viewers = [
        'anonymous' => null,
        'in group A' => new GuestViewer($this->wedding->id, 'h1', [GROUP_A]),
        'in group B' => new GuestViewer($this->wedding->id, 'h2', [GROUP_B]),
        'no group' => new GuestViewer($this->wedding->id, 'h3', []),
    ];

    expect(app(AudienceFilter::class)->allows($audience, $viewers[$viewer]))->toBe($expected);
})->with([
    'public / anonymous' => [fn () => audience('public'), 'anonymous', true],
    'public / household' => [fn () => audience('public'), 'in group A', true],
    'guests / anonymous' => [fn () => audience('guests'), 'anonymous', false],
    'guests / household' => [fn () => audience('guests'), 'no group', true],
    'groups / anonymous' => [fn () => audience('groups', [GROUP_A]), 'anonymous', false],
    'groups / member' => [fn () => audience('groups', [GROUP_A]), 'in group A', true],
    'groups / other group' => [fn () => audience('groups', [GROUP_A]), 'in group B', false],
    'groups / no group' => [fn () => audience('groups', [GROUP_A]), 'no group', false],
    'groups / empty list' => [fn () => audience('groups'), 'in group A', false],
    'unknown kind' => [fn () => ['kind' => 'everybody', 'groups' => []], 'in group A', false],
    'malformed' => [fn () => [], 'in group A', false],
]);

it('refuses a household of another wedding for every audience, public included', function (string $kind): void {
    $foreign = new GuestViewer($this->other->id, 'h9', [GROUP_A]);

    expect(fn () => app(AudienceFilter::class)->allows(audience($kind, [GROUP_A]), $foreign))
        ->toThrow(WeddingContextMismatch::class);
})->with(['public', 'guests', 'groups']);
