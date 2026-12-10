<?php

declare(strict_types=1);

use App\Support\Crypto\HealthEncrypted;
use Illuminate\Database\Eloquent\Model;
use Tests\Support\Crypto\HealthColumnAudit;
use Tests\Support\Crypto\HealthNote;
use Tests\Support\Crypto\HealthNoteSource;

it('hides and declares every column cast as HealthEncrypted in app/ (S12, S13)', function (): void {
    expect(HealthColumnAudit::violations(HealthColumnAudit::appModels(), HealthColumnAudit::configuredSources()))->toBe([]);
});

it('catches a health column that is neither hidden nor declared', function (): void {
    $forgetful = new class extends Model
    {
        protected $hidden = [];

        protected function casts(): array
        {
            return ['allergies' => HealthEncrypted::class];
        }
    };

    $violations = HealthColumnAudit::violations([$forgetful::class], []);

    expect($violations)->toHaveCount(2)
        ->and($violations[0])->toContain('not in $hidden')
        ->and($violations[1])->toContain('not declared by a source');
});

it('passes a health column that is hidden and declared', function (): void {
    expect(HealthColumnAudit::violations([HealthNote::class], [new HealthNoteSource]))->toBe([]);
});
