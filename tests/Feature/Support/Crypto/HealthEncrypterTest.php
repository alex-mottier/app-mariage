<?php

declare(strict_types=1);

use App\Support\Crypto\HealthEncrypter;
use App\Support\Crypto\HealthKeyException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;

function newHealthKey(): string
{
    return 'base64:'.base64_encode(random_bytes(32));
}

it('encrypts with the dedicated key and round-trips', function (): void {
    $encrypter = HealthEncrypter::fromConfig();

    $payload = $encrypter->encrypt('arachides');

    expect($payload)->not->toContain('arachides')
        ->and($encrypter->decrypt($payload))->toBe('arachides');
});

it('produces data the application key cannot read', function (): void {
    $payload = HealthEncrypter::fromConfig()->encrypt('gluten');

    expect(fn () => Crypt::decryptString($payload))->toThrow(DecryptException::class);
});

it('fails closed when HEALTH_KEY is missing', function (?string $value): void {
    config(['health.key' => $value]);

    expect(fn () => HealthEncrypter::fromConfig())->toThrow(HealthKeyException::class, 'HEALTH_KEY is not set');
})->with([null, '']);

it('rejects a malformed key without echoing it', function (): void {
    config(['health.key' => 'base64:c2hvcnQ=']);

    try {
        HealthEncrypter::fromConfig();
        $this->fail('Expected HealthKeyException');
    } catch (HealthKeyException $e) {
        expect($e->getMessage())->toContain('HEALTH_KEY')->not->toContain('c2hvcnQ');
    }
});

it('refuses a health key identical to APP_KEY', function (): void {
    config(['health.key' => config('app.key')]);

    expect(fn () => HealthEncrypter::fromConfig())->toThrow(HealthKeyException::class, 'must differ from APP_KEY');
});

it('keeps health data readable when APP_KEY is rotated', function (): void {
    $payload = HealthEncrypter::fromConfig()->encrypt('lactose');
    $oldAppKey = (string) config('app.key');

    // Rotation d'APP_KEY : nouvelle clé, l'ancienne passe en APP_PREVIOUS_KEYS, sans toucher à HEALTH_KEY.
    config(['app.key' => newHealthKey(), 'app.previous_keys' => [$oldAppKey]]);

    expect(HealthEncrypter::fromConfig()->decrypt($payload))->toBe('lactose');
});

it('reads data written with a previous health key and rewrites it with the current one', function (): void {
    $oldKey = (string) config('health.key');
    $oldPayload = HealthEncrypter::fromConfig()->encrypt('noix');

    config(['health.key' => $newKey = newHealthKey(), 'health.previous_keys' => [$oldKey]]);
    $encrypter = HealthEncrypter::fromConfig();

    expect($encrypter->usesPreviousKey($oldPayload))->toBeTrue()
        ->and($encrypter->decrypt($oldPayload))->toBe('noix');

    $rewritten = $encrypter->reencrypt($oldPayload);

    expect($encrypter->usesPreviousKey($rewritten))->toBeFalse();

    $raw = base64_decode(substr($newKey, 7), true);
    expect((new Encrypter((string) $raw, 'AES-256-CBC'))->decryptString($rewritten))->toBe('noix');
});

it('stops reading old data once the previous key is dropped', function (): void {
    $oldKey = (string) config('health.key');
    $oldPayload = HealthEncrypter::fromConfig()->encrypt('noix');

    config(['health.key' => newHealthKey(), 'health.previous_keys' => []]);

    expect(fn () => HealthEncrypter::fromConfig()->decrypt($oldPayload))->toThrow(DecryptException::class)
        ->and($oldKey)->not->toBe(config('health.key'));
});
