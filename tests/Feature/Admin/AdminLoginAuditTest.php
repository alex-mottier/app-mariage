<?php

declare(strict_types=1);

use App\Domains\Compliance\Internal\PlatformAuditEvent;
use App\Domains\Compliance\Public\Actions\RecordPlatformAuditEvent;
use App\Domains\Compliance\Public\PlatformAuditAction;
use App\Http\Controllers\Admin\AdminTotpController;
use App\Models\User;
use App\Support\Tenancy\BelongsToWedding;
use App\Support\Tenancy\WeddingTables;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Timebox;

/*
 * Tâche 23a3 (S11, m252, m253, m280, m284) : les connexions à la console vont au journal de la plateforme, hors mariage, et
 * une entrée mal formée donne une erreur de validation, jamais une 500.
 */

function auditUrl(string $path = '/'): string
{
    return 'https://'.config('hosts.admin').$path;
}

function auditAdmin(): User
{
    $user = User::factory()->create(['password' => 'correct-horse-battery-9']);
    $user->forceFill(['is_platform_admin' => true])->save();

    return $user;
}

beforeEach(function (): void {
    $this->mock(Timebox::class)->shouldReceive('call')->andReturnUsing(fn (Closure $callback) => $callback(new Timebox));
});

afterEach(function (): void {
    RateLimiter::clear('admin-login-ip|127.0.0.1');
    Cache::flush();
});

it('records a successful password step with the account, the IP and a truncated user agent', function (): void {
    $admin = auditAdmin();

    $this->withHeader('User-Agent', str_repeat('a', 500))
        ->post(auditUrl('/login'), ['email' => $admin->email, 'password' => 'correct-horse-battery-9'])
        ->assertRedirect(route('admin.totp'));

    $event = PlatformAuditEvent::query()->sole();
    expect($event->action)->toBe(PlatformAuditAction::LoginSucceeded)
        ->and($event->user_id)->toBe($admin->id)
        ->and($event->ip)->toBe('127.0.0.1')
        ->and(mb_strlen((string) $event->user_agent))->toBe(200)
        ->and($event->context)->toBe([]);
});

it('records a failed sign in with a fingerprint, never the password or the address of an unknown account', function (): void {
    $this->post(auditUrl('/login'), ['email' => 'Nobody@Example.test', 'password' => 'a-very-secret-guess-1'])
        ->assertSessionHasErrors('email');

    $event = PlatformAuditEvent::query()->sole();
    expect($event->action)->toBe(PlatformAuditAction::LoginFailed)
        ->and($event->user_id)->toBeNull()
        ->and($event->context)->toBe(['email_fp' => RecordPlatformAuditEvent::fingerprint('nobody@example.test')]);

    $raw = json_encode($event->getAttributes(), JSON_THROW_ON_ERROR);
    expect($raw)->not->toContain('a-very-secret-guess-1')->not->toContain('nobody@example.test')->not->toContain('Nobody');
});

it('records a wrong password on a known account like an unknown one, without naming the account', function (): void {
    $admin = auditAdmin();

    $this->post(auditUrl('/login'), ['email' => $admin->email, 'password' => 'wrong-password-12345'])->assertSessionHasErrors('email');

    $event = PlatformAuditEvent::query()->sole();
    expect($event->action)->toBe(PlatformAuditAction::LoginFailed)->and($event->user_id)->toBeNull();
});

it('records a sign in blocked by the rate limit, once per minute and IP', function (): void {
    for ($i = 0; $i < 5; $i++) {
        $this->post(auditUrl('/login'), ['email' => 'x@example.test', 'password' => 'wrong-password-12345']);
    }
    $this->post(auditUrl('/login'), ['email' => 'x@example.test', 'password' => 'wrong-password-12345'])->assertTooManyRequests();
    $this->post(auditUrl('/login'), ['email' => 'x@example.test', 'password' => 'wrong-password-12345'])->assertTooManyRequests();

    expect(PlatformAuditEvent::query()->where('action', PlatformAuditAction::LoginFailed->value)->count())->toBe(5);
    $blocked = PlatformAuditEvent::query()->where('action', PlatformAuditAction::LoginThrottled->value)->sole();
    // m336 : on the password step no account is known yet, so none is named (an unknown address is no actor).
    expect($blocked->context)->toBe(['limiter' => 'admin-login'])
        ->and($blocked->user_id)->toBeNull();
});

it('counts an IPv6 client by its /64, not by full address, but keeps separate /64 apart', function (): void {
    $attempt = fn (string $ip) => $this->withServerVariables(['REMOTE_ADDR' => $ip])
        ->post(auditUrl('/login'), ['email' => 'x@example.test', 'password' => 'wrong-password-12345']);

    foreach (['2001:db8:aaaa:1::1', '2001:db8:aaaa:1::2', '2001:db8:aaaa:1:ffff::3', '2001:db8:aaaa:1::4', '2001:db8:aaaa:1::5'] as $ip) {
        $attempt($ip)->assertStatus(302);
    }
    $attempt('2001:db8:aaaa:1::99')->assertTooManyRequests();
    $attempt('2001:db8:aaaa:1::100')->assertTooManyRequests();
    $attempt('2001:db8:bbbb:2::1')->assertStatus(302);

    expect(PlatformAuditEvent::query()->where('action', PlatformAuditAction::LoginThrottled->value)->count())->toBe(1);
});

it('declares the TOTP actions for the hardened console session', function (): void {
    expect(array_map(static fn (PlatformAuditAction $a): string => $a->value, PlatformAuditAction::cases()))
        ->toContain('totp.enabled', 'totp.challenge_succeeded', 'totp.challenge_failed');
});

it('refuses a free-text or unknown context', function (): void {
    $record = app(RecordPlatformAuditEvent::class);

    expect(fn () => $record(PlatformAuditAction::LoginFailed, null, null, ['email_fp' => 'someone@example.test']))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $record(PlatformAuditAction::LoginFailed, null, null, ['note' => 'abc']))->toThrow(InvalidArgumentException::class);
});

it('is append-only, by the model and by a mass query', function (): void {
    app(RecordPlatformAuditEvent::class)(PlatformAuditAction::LoginFailed);
    $event = PlatformAuditEvent::query()->sole();

    expect(fn () => $event->forceFill(['ip' => '1.1.1.1'])->save())->toThrow(LogicException::class)
        ->and(fn () => $event->delete())->toThrow(LogicException::class)
        ->and(fn () => PlatformAuditEvent::query()->update(['ip' => '1.1.1.1']))->toThrow(LogicException::class)
        ->and(fn () => PlatformAuditEvent::query()->delete())->toThrow(LogicException::class)
        ->and(fn () => PlatformAuditEvent::query()->truncate())->toThrow(LogicException::class);
});

it('rehashes the password when the hashing cost has changed (m284)', function (): void {
    $admin = auditAdmin();
    $before = $admin->getRawOriginal('password');
    config(['hashing.bcrypt.rounds' => 6]);
    Hash::forgetDrivers();

    $this->post(auditUrl('/login'), ['email' => $admin->email, 'password' => 'correct-horse-battery-9'])->assertRedirect(route('admin.totp'));

    $after = $admin->fresh()->getRawOriginal('password');
    expect($after)->not->toBe($before)->and(Hash::check('correct-horse-battery-9', $after))->toBeTrue();
});

it('answers a validation error, not a 500, when the email is an array (m253)', function (): void {
    $this->post(auditUrl('/login'), ['email' => ['x'], 'password' => 'wrong-password-12345'])->assertSessionHasErrors('email');
});

it('does not fail the second-step limiter on an array email either (m280)', function (): void {
    $this->post(auditUrl('/two-factor'), ['email' => ['x'], 'code' => '123456'])->assertRedirect(auditUrl('/login'));

    $admin = auditAdmin();
    $this->withSession([AdminTotpController::PENDING => ['user_id' => $admin->id, 'at' => time(), 'attempts' => 0]])
        ->post(auditUrl('/two-factor'), ['email' => ['x'], 'code' => ['1']])->assertSessionHasErrors('code');
});

/* Pas de `wedding_id` : ce n'est pas une table de mariage (exemption voulue de `BelongsToWedding`), et aucun couple n'y lit rien. */
it('keeps the platform audit table out of the wedding tables, and out of the couples audit reading', function (): void {
    expect(app(WeddingTables::class)->isWeddingTable(DB::connection(), 'platform_audit_events'))->toBeFalse()
        ->and(in_array(BelongsToWedding::class, class_uses_recursive(PlatformAuditEvent::class), true))->toBeFalse();

    $couple = User::factory()->create();
    app(RecordPlatformAuditEvent::class)(PlatformAuditAction::LoginSucceeded, null, $couple);

    expect(DB::table('audit_events')->count())->toBe(0);
});
