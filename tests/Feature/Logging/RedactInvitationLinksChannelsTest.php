<?php

declare(strict_types=1);

use App\Support\Logging\RedactInvitationLinksTap;
use Illuminate\Support\Facades\Log;

/*
 * Tâche 31b (S2) : tout canal de journal qui écrit quelque part masque les liens d'invitation.
 */

it('taps every logging channel that writes somewhere with the redaction processor', function (): void {
    $missing = collect((array) config('logging.channels'))
        // `browser` : canal de dev ajouté par Laravel Boost (journaux du navigateur, sans requête serveur).
        ->reject(fn (array $channel, string $name): bool => ($channel['driver'] ?? null) === 'stack' || in_array($name, ['null', 'emergency', 'browser'], true))
        ->reject(fn (array $channel): bool => in_array(RedactInvitationLinksTap::class, $channel['tap'] ?? [], true))
        ->keys()
        ->all();

    expect($missing)->toBe([]);
});

it('writes no invitation token to a log file', function (): void {
    $path = storage_path('logs/redact-test-'.uniqid().'.log');
    config()->set('logging.channels.redact_test', [
        'driver' => 'single',
        'path' => $path,
        'tap' => [RedactInvitationLinksTap::class],
    ]);

    Log::channel('redact_test')->error('Not found: /i/k3J9xQ2mZpL8vR4tYw7NaB', ['url' => 'https://a.test/i/k3J9xQ2mZpL8vR4tYw7NaB']);

    $content = (string) file_get_contents($path);
    @unlink($path);

    expect($content)->toContain('/i/[redacted]')->not->toContain('k3J9xQ2mZpL8vR4tYw7NaB');
});
