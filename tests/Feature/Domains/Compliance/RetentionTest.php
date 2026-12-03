<?php

declare(strict_types=1);

use App\Domains\Compliance\Public\Actions\ComputePurgeDate;
use App\Domains\Compliance\Public\Data\RetentionRuleData;
use App\Domains\Compliance\Public\Queries\ListRetentionRules;
use Carbon\CarbonImmutable;
use Tests\TestCase;

uses(TestCase::class);

it('lists the retention rules as DTOs', function () {
    $rules = app(ListRetentionRules::class)();

    expect($rules)->each->toBeInstanceOf(RetentionRuleData::class)
        ->and(collect($rules)->pluck('key')->all())->toBe(['allergies', 'access_logs', 'exports'])
        ->and($rules[0]->toArray())->toBe(['key' => 'allergies', 'days' => 30, 'anchor' => 'wedding_date']);
});

it('computes the purge date from the anchor', function () {
    $purge = app(ComputePurgeDate::class)('allergies', CarbonImmutable::parse('2027-06-12'));

    expect($purge->toDateString())->toBe('2027-07-12');
});

it('rejects an unknown rule', function () {
    app(ComputePurgeDate::class)('nope', CarbonImmutable::now());
})->throws(InvalidArgumentException::class);
