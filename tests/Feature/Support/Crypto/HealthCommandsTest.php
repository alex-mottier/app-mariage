<?php

declare(strict_types=1);

use App\Support\Crypto\HealthEncrypter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Crypto\HealthNote;
use Tests\Support\Crypto\HealthNoteSource;

it('health:check passes with a valid key', function (): void {
    $this->artisan('health:check')->assertExitCode(0);
});

it('health:check fails without a key', function (): void {
    config(['health.key' => null]);

    $this->artisan('health:check')->expectsOutputToContain('HEALTH_KEY')->assertExitCode(1);
});

it('health:check fails when the key equals APP_KEY', function (): void {
    config(['health.key' => config('app.key')]);

    $this->artisan('health:check')->assertExitCode(1);
});

describe('health:reencrypt', function (): void {
    beforeEach(function (): void {
        Schema::create('health_crypto_test_rows', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->text('allergies')->nullable();
        });
        config(['health.sources' => [HealthNoteSource::class]]);
    });

    it('rewrites data from the previous key to the current key, then the previous key can be dropped', function (): void {
        $oldKey = (string) config('health.key');
        HealthNote::create(['id' => 'a', 'allergies' => 'arachides']);
        HealthNote::create(['id' => 'b', 'allergies' => null]);

        config(['health.key' => 'base64:'.base64_encode(random_bytes(32)), 'health.previous_keys' => [$oldKey]]);

        $this->artisan('health:reencrypt')->expectsOutputToContain('1 value')->assertExitCode(0);

        config(['health.previous_keys' => []]);

        expect(HealthNote::query()->find('a')?->allergies)->toBe('arachides')
            ->and(HealthNote::query()->find('b')?->allergies)->toBeNull();
    });

    it('does not bring back a value erased or corrected while the rotation runs', function (): void {
        $oldKey = (string) config('health.key');
        HealthNote::create(['id' => 'a', 'allergies' => 'arachides']);
        HealthNote::create(['id' => 'b', 'allergies' => 'gluten']);
        config(['health.key' => 'base64:'.base64_encode(random_bytes(32)), 'health.previous_keys' => [$oldKey]]);
        $corrected = HealthEncrypter::fromConfig()->encrypt('lait');

        $raced = false;
        DB::listen(function ($query) use (&$raced, $corrected): void {
            if (! $raced && str_starts_with($query->sql, 'select') && str_contains($query->sql, 'health_crypto_test_rows')) {
                $raced = true;
                DB::table('health_crypto_test_rows')->where('id', 'a')->update(['allergies' => null]);
                DB::table('health_crypto_test_rows')->where('id', 'b')->update(['allergies' => $corrected]);
            }
        });

        $this->artisan('health:reencrypt')->expectsOutputToContain('0 value')->assertExitCode(0);

        expect(DB::table('health_crypto_test_rows')->where('id', 'a')->value('allergies'))->toBeNull()
            ->and(HealthNote::query()->find('b')?->allergies)->toBe('lait');
    });

    it('does nothing on data already under the current key', function (): void {
        HealthNote::create(['id' => 'a', 'allergies' => 'arachides']);
        $before = DB::table('health_crypto_test_rows')->value('allergies');

        $this->artisan('health:reencrypt')->expectsOutputToContain('0 value')->assertExitCode(0);

        expect(DB::table('health_crypto_test_rows')->value('allergies'))->toBe($before);
    });

    it('refuses to run without a health key', function (): void {
        config(['health.key' => null]);

        $this->artisan('health:reencrypt')->assertExitCode(1);
    });

    it('rejects a source that is not a HealthColumn', function (): void {
        config(['health.sources' => [stdClass::class]]);

        $this->artisan('health:reencrypt')->assertExitCode(1);
    });

    it('leaves nothing in clear in a rewritten row', function (): void {
        $oldKey = (string) config('health.key');
        HealthNote::create(['id' => 'a', 'allergies' => 'arachides']);
        config(['health.key' => 'base64:'.base64_encode(random_bytes(32)), 'health.previous_keys' => [$oldKey]]);

        $this->artisan('health:reencrypt')->assertExitCode(0);

        $raw = (string) DB::table('health_crypto_test_rows')->value('allergies');
        expect($raw)->not->toContain('arachides')
            ->and(HealthEncrypter::fromConfig()->usesPreviousKey($raw))->toBeFalse();
    });
});

it('health:reencrypt with no declared source says so and keeps the old key', function (): void {
    config(['health.sources' => []]);

    $this->artisan('health:reencrypt')
        ->expectsOutputToContain('No health source is declared')
        ->expectsOutputToContain('Keep the old key')
        ->doesntExpectOutputToContain('Remove the old key')
        ->assertExitCode(0);
});
