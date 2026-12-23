<?php

declare(strict_types=1);

use App\Domains\Compliance\Internal\PlatformAuditEvent;
use App\Domains\Compliance\Public\PlatformAuditAction;
use App\Models\User;
use App\Notifications\QueuedResetPassword;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

/*
 * Tâche 23c2, A1 et A2 de la relecture sécurité. A1 : l'e-mail de réinitialisation part en file, la requête ne l'envoie
 * jamais elle-même : sa durée ne dépend plus de l'existence du compte. A2 : « mot de passe oublié » et la réinitialisation
 * sont limités par IP (IPv6 sur son /64) et par adresse saisie ; un blocage est journalisé dans l'audit de la plateforme.
 */

describe('queued reset e-mail (A1)', function (): void {
    it('queues the reset notification and does not send it during the request', function (): void {
        Queue::fake();
        Event::fake([NotificationSent::class]);
        $user = User::factory()->create();

        $this->post(route('password.email'), ['email' => $user->email])->assertRedirect();

        Queue::assertPushed(SendQueuedNotifications::class, fn (SendQueuedNotifications $job): bool => $job->notification instanceof QueuedResetPassword
            && $job->notifiables->first()?->is($user));
        Event::assertNotDispatched(NotificationSent::class);
    });

    it('is a queued, encrypted reset notification', function (): void {
        $notification = new QueuedResetPassword('token');

        expect($notification)->toBeInstanceOf(ResetPassword::class)
            ->toBeInstanceOf(ShouldQueue::class)
            ->toBeInstanceOf(ShouldBeEncrypted::class);
    });

    it('never stores the reset token in clear in the jobs table', function (): void {
        config(['queue.default' => 'database']);
        $user = User::factory()->create();

        $this->post(route('password.email'), ['email' => $user->email])->assertRedirect();

        $payload = json_decode((string) DB::table('jobs')->sole()->payload, true);
        $command = Crypt::decrypt($payload['data']['command']);
        $token = unserialize($command)->notification->token;

        expect($token)->toBeString()->not->toBeEmpty()
            ->and(json_encode($payload))->not->toContain($token);
    });
});

describe('rate limits (A2)', function (): void {
    beforeEach(function (): void {
        Queue::fake();
    });

    it('limits the reset-link form per address, whatever the IP', function (): void {
        foreach (range(1, 5) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "203.0.113.{$i}"])
                ->post(route('password.email'), ['email' => 'Cible@example.com'])->assertRedirect();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.99'])
            ->post(route('password.email'), ['email' => 'cible@example.com'])->assertStatus(429);
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.99'])
            ->post(route('password.email'), ['email' => 'autre@example.com'])->assertRedirect();
    });

    it('limits the reset-link form per IP, an IPv6 /64 counting as one client', function (): void {
        foreach (range(1, 5) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "2001:db8:1:2::{$i}"])
                ->post(route('password.email'), ['email' => "membre{$i}@example.com"])->assertRedirect();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:2:ffff::1'])
            ->post(route('password.email'), ['email' => 'membre9@example.com'])->assertStatus(429);
        $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:3::1'])
            ->post(route('password.email'), ['email' => 'membre10@example.com'])->assertRedirect();
    });

    it('limits the reset form per address and per IP', function (): void {
        $attempt = fn (string $ip, string $email) => $this->withServerVariables(['REMOTE_ADDR' => $ip])->post(route('password.update'), [
            'token' => 'bad-token', 'email' => $email, 'password' => 'correct-horse-battery-9', 'password_confirmation' => 'correct-horse-battery-9',
        ]);

        foreach (range(1, 5) as $i) {
            $attempt("198.51.100.{$i}", 'cible@example.com')->assertRedirect();
        }
        $attempt('198.51.100.50', 'cible@example.com')->assertStatus(429);

        foreach (range(1, 5) as $i) {
            $attempt('192.0.2.7', "membre{$i}@example.com")->assertRedirect();
        }
        $attempt('192.0.2.7', 'membre9@example.com')->assertStatus(429);
    });

    it('keeps an hourly ceiling per address', function (): void {
        foreach (range(1, 20) as $i) {
            $this->travel(61)->seconds();
            $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.'.($i % 4 + 1)])
                ->post(route('password.email'), ['email' => 'cible@example.com'])->assertRedirect();
        }

        $this->travel(61)->seconds();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.200'])
            ->post(route('password.email'), ['email' => 'cible@example.com'])->assertStatus(429);
    });

    it('does not give a 500 for an address sent as an array (m254)', function (): void {
        $this->post(route('password.email'), ['email' => ['x@example.com']])->assertSessionHasErrors('email');
    });

    it('records one platform event per minute and IP, with the limiter name only', function (): void {
        foreach (range(1, 7) as $i) {
            $this->post(route('password.email'), ['email' => 'cible@example.com']);
        }
        foreach (range(1, 6) as $i) {
            $this->post(route('password.update'), [
                'token' => 'secret-token', 'email' => 'cible@example.com', 'password' => 'correct-horse-battery-9', 'password_confirmation' => 'correct-horse-battery-9',
            ]);
        }

        $events = PlatformAuditEvent::query()->where('action', PlatformAuditAction::PasswordResetThrottled)->orderBy('created_at')->get();
        expect($events)->toHaveCount(2)
            ->and($events->pluck('context')->all())->toEqualCanonicalizing([['limiter' => 'password.email'], ['limiter' => 'password.update']])
            ->and($events->pluck('user_id')->filter()->all())->toBe([])
            ->and(json_encode($events->toArray()))->not->toContain('cible@example.com')->not->toContain('secret-token');
    });
});
