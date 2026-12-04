<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Public\Queries\CountWeddingMembers;
use App\Support\Tenancy\MissingWeddingContext;
use Tests\Support\Tenancy\TenantAB;

it('counts the memberships of the current wedding only (A/B)', function (): void {
    $ab = TenantAB::fresh();
    $ab->seed(fn (string $label) => Membership::factory()->create());
    $ab->inA(fn () => Membership::factory()->coOrganizer()->create());

    $ab->assertAggregateEquals(fn () => app(CountWeddingMembers::class)(), 2);
    expect($ab->inB(fn () => app(CountWeddingMembers::class)()))->toBe(1);
});

it('refuses to count without a wedding context', function (): void {
    app(CountWeddingMembers::class)();
})->throws(MissingWeddingContext::class);
