<?php

declare(strict_types=1);

use App\Support\Crypto\HealthEncrypted;
use App\Support\Crypto\HealthEncrypter;
use App\Support\Crypto\HealthKeyException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\StreamHandler;
use Monolog\Logger;
use Tests\Support\Crypto\HealthNote;

beforeEach(function (): void {
    Schema::create('health_crypto_test_rows', function (Blueprint $table): void {
        $table->string('id')->primary();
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

it('never renders the clear value through toArray, toJson or a log context', function (): void {
    $note = HealthNote::create(['id' => 'a', 'allergies' => 'arachides-secret']);
    $logged = '';
    Log::listen(function ($event) use (&$logged): void {
        $logged .= json_encode($event->context);
    });
    $handler = new StreamHandler('php://memory');
    $handler->setFormatter(new JsonFormatter);
    $logger = new Logger('t', [$handler]);
    $logger->error('x', ['person' => $note]);
    rewind($handler->getStream() ?? throw new RuntimeException);
    $written = (string) stream_get_contents($handler->getStream());

    expect(json_encode($note->toArray()))->not->toContain('arachides')
        ->and($note->toJson())->not->toContain('arachides')
        ->and($written)->toContain('"person"')->not->toContain('arachides');
});

it('keeps neither the key nor the value in the trace of an exception (A1)', function (): void {
    $clear = 'arachides-secret';
    $key = (string) config('health.key');

    $traceOf = function (Closure $run): string {
        try {
            $run();
        } catch (Throwable $e) {
            $text = '';
            foreach ($e->getTrace() as $frame) {
                // Les niveaux de Laravel (Model::setAttribute...) sont couverts par zend.exception_ignore_args (php.ini), pas par nous.
                if (! str_starts_with($frame['class'] ?? '', 'App\\Support\\Crypto\\')) {
                    continue;
                }

                $text .= json_encode($frame['args'] ?? [], JSON_PARTIAL_OUTPUT_ON_ERROR);
            }

            return 'frames:'.$text.$e->getMessage();
        }

        return 'no exception';
    };

    $traces = [
        // clé invalide : le constructeur reçoit la clé et la clé d'application
        $traceOf(fn () => new HealthEncrypter('base64:@@@'.$clear, [$key], 'AES-256-CBC', $key)),
        // écriture sans clé
        $traceOf(function () use ($clear): void {
            config(['health.key' => null]);
            HealthNote::create(['id' => 'z', 'allergies' => $clear]);
        }),
        // lecture d'une valeur illisible
        $traceOf(function () use ($clear): void {
            config(['health.key' => null]);
            (new HealthEncrypted)->get(new HealthNote, 'allergies', $clear, ['allergies' => $clear]);
        }),
        // lecture d'une valeur en clair en base, clé valide
        $traceOf(fn () => (new HealthEncrypted)->get(new HealthNote, 'allergies', $clear, ['allergies' => $clear])),
    ];

    foreach ($traces as $trace) {
        expect($trace)->not->toBe('no exception')->not->toContain($clear)->not->toContain(substr($key, 7, 12));
    }
});
