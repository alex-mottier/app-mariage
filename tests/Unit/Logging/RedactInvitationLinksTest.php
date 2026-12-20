<?php

declare(strict_types=1);

use App\Support\Logging\RedactInvitationLinks;
use Monolog\Level;
use Monolog\LogRecord;

/*
 * Tâche 31b (S2) : le processeur retire le jeton d'un lien d'invitation de toute ligne de journal.
 */

const RIL_TOKEN = 'k3J9xQ2mZpL8vR4tYw7NaB'; // gitleaks:allow (faux jeton de test)

/**
 * @param  array<string, mixed>  $context
 * @param  array<string, mixed>  $extra
 */
function rilRecord(string $message, array $context = [], array $extra = []): LogRecord
{
    return new LogRecord(new DateTimeImmutable, 'test', Level::Error, $message, $context, $extra);
}

it('masks the token in the message, with or without a leading slash and with a full URL', function (string $message, string $expected): void {
    expect((new RedactInvitationLinks)(rilRecord($message))->message)->toBe($expected);
})->with([
    'path' => ['GET /i/'.RIL_TOKEN.' failed', 'GET /i/[redacted] failed'],
    'url' => ['https://lea-marc.invites.localhost:8443/i/'.RIL_TOKEN.'?utm=1', 'https://lea-marc.invites.localhost:8443/i/[redacted]?utm=1'],
    'route without slash' => ['The route i/'.RIL_TOKEN.' could not be found.', 'The route i/[redacted] could not be found.'],
    'quoted' => ['url "/i/'.RIL_TOKEN.'"', 'url "/i/[redacted]"'],
]);

it('masks the token in nested context and extra values', function (): void {
    $record = (new RedactInvitationLinks)(rilRecord('x', ['url' => '/i/'.RIL_TOKEN, 'deep' => ['a' => ['/i/'.RIL_TOKEN]], 'n' => 3], ['path' => '/i/'.RIL_TOKEN]));

    expect(json_encode($record->context))->not->toContain(RIL_TOKEN)
        ->and($record->context['n'])->toBe(3)
        ->and($record->extra['path'])->toBe('/i/[redacted]');
});

it('replaces an exception whose message holds a link, and keeps any other exception', function (): void {
    $leaky = new RuntimeException('No route for /i/'.RIL_TOKEN);
    $clean = new RuntimeException('Boom');

    $record = (new RedactInvitationLinks)(rilRecord('x', ['exception' => $leaky, 'other' => $clean]));

    expect($record->context['exception'])->toBeString()->not->toContain(RIL_TOKEN)->toContain('RuntimeException')->toContain('/i/[redacted]')
        ->and($record->context['other'])->toBe($clean);
});

it('leaves unrelated messages untouched', function (string $message): void {
    expect((new RedactInvitationLinks)(rilRecord($message))->message)->toBe($message);
})->with(['/api/items/42', 'multi/path/here', 'https://x.test/i/', 'user said hi']);

it('replaces an exception whose link sits only in a previous exception, at any depth', function (): void {
    $deep = new InvalidArgumentException('No route /i/'.RIL_TOKEN);
    $wrapped = new RuntimeException('wrapped', 0, new LogicException('middle', 0, $deep));

    $record = (new RedactInvitationLinks)(rilRecord('x', ['exception' => $wrapped]));

    expect($record->context['exception'])->toBeString()
        ->not->toContain(RIL_TOKEN)
        ->toContain('RuntimeException')->toContain('LogicException')->toContain('InvalidArgumentException')
        ->toContain('/i/[redacted]');
});

it('keeps an exception chain that holds no link', function (): void {
    $chain = new RuntimeException('outer', 0, new LogicException('inner'));

    expect((new RedactInvitationLinks)(rilRecord('x', ['exception' => $chain]))->context['exception'])->toBe($chain);
});

it('masks the token of an access link page (22c2)', function (): void {
    expect(RedactInvitationLinks::redactString('POST https://app.example.test/invitation/'.RIL_TOKEN.' failed'))
        ->toBe('POST https://app.example.test/invitation/[redacted] failed');
});
