<?php

declare(strict_types=1);

use App\Support\Crypto\HealthKeyException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Crypto\HealthNote;

beforeEach(function (): void {
    Schema::create('health_crypto_test_rows', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->text('allergies')->nullable();
    });
});

function rawAllergies(string $id): ?string
{
    $value = DB::table('health_crypto_test_rows')->where('id', $id)->value('allergies');

    return is_string($value) ? $value : null;
}

it('stores the attribute encrypted and reads it back in clear', function (): void {
    $note = HealthNote::create(['id' => 'a', 'allergies' => 'arachides, kiwi']);

    expect(rawAllergies('a'))->not->toBeNull()->not->toContain('arachides')
        ->and(HealthNote::query()->find('a')?->allergies)->toBe('arachides, kiwi')
        ->and($note->allergies)->toBe('arachides, kiwi');
});

it('keeps null as null and an empty string readable', function (): void {
    HealthNote::create(['id' => 'n', 'allergies' => null]);
    HealthNote::create(['id' => 'e', 'allergies' => '']);

    expect(rawAllergies('n'))->toBeNull()
        ->and(HealthNote::query()->find('n')?->allergies)->toBeNull()
        ->and(HealthNote::query()->find('e')?->allergies)->toBe('');
});

it('never leaks the clear value through serialization of the stored column', function (): void {
    HealthNote::create(['id' => 'a', 'allergies' => 'sésame']);

    expect(DB::table('health_crypto_test_rows')->get()->toJson())->not->toContain('sésame');
});

it('fails closed on write and read when HEALTH_KEY is missing', function (): void {
    HealthNote::create(['id' => 'a', 'allergies' => 'sésame']);
    config(['health.key' => null]);

    expect(fn () => HealthNote::create(['id' => 'b', 'allergies' => 'sésame']))->toThrow(HealthKeyException::class)
        ->and(fn () => HealthNote::query()->find('a')?->allergies)->toThrow(HealthKeyException::class);
});

it('is not affected by an APP_KEY rotation', function (): void {
    HealthNote::create(['id' => 'a', 'allergies' => 'sésame']);

    config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);

    expect(HealthNote::query()->find('a')?->allergies)->toBe('sésame');
});
