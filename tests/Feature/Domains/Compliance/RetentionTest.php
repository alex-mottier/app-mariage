<?php

declare(strict_types=1);

use App\Domains\Compliance\Public\Actions\ComputePurgeDate;
use App\Domains\Compliance\Public\Data\RetentionAnchor;
use App\Domains\Compliance\Public\Data\RetentionRuleData;
use App\Domains\Compliance\Public\Queries\ListRetentionRules;
use Carbon\CarbonImmutable;

it('lists the retention rules of securite.md as DTOs', function () {
    $rules = app(ListRetentionRules::class)();

    expect($rules)->each->toBeInstanceOf(RetentionRuleData::class)
        ->and(collect($rules)->pluck('key')->all())->toBe(['allergies', 'guest_data', 'access_logs', 'exports', 'deleted_people'])
        ->and($rules[0]->toArray())->toBe(['key' => 'allergies', 'interval' => 'P30D', 'anchor' => 'wedding_date'])
        ->and($rules[3]->interval)->toBe('PT48H')
        ->and($rules[3]->anchor)->toBe(RetentionAnchor::CreatedAt);
});

it('computes the purge date at the grain of the rule', function () {
    $compute = app(ComputePurgeDate::class);

    expect($compute('allergies', CarbonImmutable::parse('2027-06-12'))->toDateString())->toBe('2027-07-12')
        ->and($compute('guest_data', CarbonImmutable::parse('2027-06-12'))->toDateString())->toBe('2028-06-12')
        ->and($compute('exports', CarbonImmutable::parse('2027-06-12 10:00:00'))->toDateTimeString())->toBe('2027-06-14 10:00:00');
});

it('rejects an unknown rule', function () {
    app(ComputePurgeDate::class)('nope', CarbonImmutable::now());
})->throws(InvalidArgumentException::class, 'Unknown retention rule');

it('rejects an invalid configuration', function (array $rule) {
    config()->set('compliance.retention', ['broken' => $rule]);

    app(ListRetentionRules::class)();
})->throws(InvalidArgumentException::class, 'Retention rule "broken"')->with([
    'missing interval' => [['anchor' => 'created_at']],
    'unknown anchor' => [['interval' => 'P1D', 'anchor' => 'whenever']],
    'bad interval' => [['interval' => '48 hours', 'anchor' => 'created_at']],
]);
