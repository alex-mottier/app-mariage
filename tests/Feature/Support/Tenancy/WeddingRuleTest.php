<?php

declare(strict_types=1);

use App\Domains\Core\Internal\Wedding;
use App\Support\Tenancy\MissingWeddingContext;
use App\Support\Tenancy\WeddingRule;
use Illuminate\Support\Facades\Validator;
use Tests\Support\Tenancy\Note;
use Tests\Support\Tenancy\SoftNote;
use Tests\Support\Tenancy\TenantAB;

beforeEach(function (): void {
    $this->ab = TenantAB::fresh();
    [$this->noteA, $this->noteB] = $this->ab->seed(fn (string $label) => Note::create(['body' => "same {$label}"]));
    $this->ab->inA(fn () => Note::create(['body' => 'shared']));
    $this->ab->inB(fn () => Note::create(['body' => 'shared']));
});

/**
 * @param  array<string, mixed>  $data
 * @param  array<string, mixed>  $rules
 */
function passes(array $data, array $rules): bool
{
    return ! Validator::make($data, $rules)->fails();
}

it('accepts an id of the current wedding and refuses the id of another wedding', function (): void {
    $this->ab->actAsA();

    expect(passes(['note' => $this->noteA->id], ['note' => [WeddingRule::exists(Note::class)]]))->toBeTrue()
        ->and(passes(['note' => $this->noteB->id], ['note' => [WeddingRule::exists(Note::class)]]))->toBeFalse();
});

it('checks another column with exists', function (): void {
    $this->ab->actAsA();

    expect(passes(['b' => 'same A'], ['b' => [WeddingRule::exists(Note::class, 'body')]]))->toBeTrue()
        ->and(passes(['b' => $this->noteB->body], ['b' => [WeddingRule::exists(Note::class, 'body')]]))->toBeFalse();
});

it('looks for duplicates in the current wedding only', function (): void {
    $this->ab->actAsA();

    // le corps de la ligne de B existe dans B, pas dans A : libre. « same A » existe dans A : pris.
    expect(passes(['body' => $this->noteB->body], ['body' => [WeddingRule::unique(Note::class, 'body')]]))->toBeTrue()
        ->and(passes(['body' => 'same A'], ['body' => [WeddingRule::unique(Note::class, 'body')]]))->toBeFalse();
});

it('keeps the ignore() of the unique rule', function (): void {
    $this->ab->actAsA();

    expect(passes(['body' => 'same A'], ['body' => [WeddingRule::unique(Note::class, 'body')->ignore($this->noteA->id)]]))->toBeTrue();
});

it('lets the same value exist in two weddings', function (): void {
    expect($this->ab->inA(fn () => passes(['body' => 'shared'], ['body' => [WeddingRule::unique(Note::class, 'body')]])))->toBeFalse()
        ->and($this->ab->inB(fn () => passes(['body' => 'brand new'], ['body' => [WeddingRule::unique(Note::class, 'body')]])))->toBeTrue();
});

it('ignores the rows deleted softly when the model uses SoftDeletes', function (): void {
    $this->ab->actAsA();
    $soft = SoftNote::query()->where('body', 'same A')->firstOrFail();
    $soft->delete();

    expect(passes(['note' => $soft->id], ['note' => [WeddingRule::exists(SoftNote::class)]]))->toBeFalse();
});

it('refuses to build a rule without a wedding context', function (): void {
    expect(fn () => WeddingRule::exists(Note::class))->toThrow(MissingWeddingContext::class)
        ->and(fn () => WeddingRule::unique(Note::class, 'body'))->toThrow(MissingWeddingContext::class);
});

it('refuses a model that is not a wedding table', function (): void {
    $this->ab->actAsA();

    expect(fn () => WeddingRule::exists(Wedding::class))->toThrow(InvalidArgumentException::class)
        ->and(fn () => WeddingRule::unique(stdClass::class))->toThrow(InvalidArgumentException::class);
});
