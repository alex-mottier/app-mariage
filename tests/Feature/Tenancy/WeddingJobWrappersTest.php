<?php

declare(strict_types=1);

use App\Domains\Core\Internal\Wedding;
use App\Support\Tenancy\JobWithoutWedding;
use App\Support\Tenancy\RestoreWeddingContext;
use App\Support\Tenancy\WeddingContext;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\SendQueuedMailable;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Tenancy\WeddingMail;
use Tests\Support\Tenancy\WeddingNotification;

/*
 * Mailables et notifications en file : Laravel met en file un enveloppe (`SendQueuedMailable`,
 * `SendQueuedNotifications`) ; le middleware lit le `wedding_id` de l'objet enveloppé. File `sync` : le job passe par
 * `CallQueuedHandler` et ses middlewares comme sur un worker.
 */

beforeEach(function (): void {
    $this->a = Wedding::factory()->create(['slug' => 'alpha']);
    $this->context = app(WeddingContext::class);
    WeddingNotification::$sentIn = [];

    app(ChannelManager::class)->extend('wedding-test', fn () => new class
    {
        public function send(mixed $notifiable, WeddingNotification $notification): void
        {
            $notification->send();
        }
    });
});

it('sends a queued mailable in its own wedding, even when queued outside any context', function (): void {
    config(['mail.default' => 'array']);
    $mail = $this->context->run($this->a, fn () => new WeddingMail);

    Mail::to('guest@example.test')->queue($mail);

    $sent = Mail::mailer('array')->getSymfonyTransport()->messages();

    expect($sent)->toHaveCount(1)
        ->and($sent[0]->getOriginalMessage()->getSubject())->toBe('context:alpha')
        ->and($this->context->has())->toBeFalse();
});

it('sends a queued notification in its own wedding', function (): void {
    $notification = $this->context->run($this->a, fn () => new WeddingNotification);

    Notification::route('wedding-test', 'x')->notify($notification);

    expect(WeddingNotification::$sentIn)->toBe(['alpha'])
        ->and($this->context->has())->toBeFalse();
});

it('fails a queued mailable that carries no wedding', function (): void {
    $mail = $this->context->run($this->a, fn () => new WeddingMail);
    (new ReflectionProperty($mail, 'weddingId'))->setValue($mail, null);
    $wrapper = new SendQueuedMailable($mail);

    expect(fn () => (new RestoreWeddingContext)->handle($wrapper, fn () => 'sent'))->toThrow(JobWithoutWedding::class);
});

it('fails a wrapper around an object that is not a wedding job', function (): void {
    $wrapper = new SendQueuedMailable(new class extends Mailable {});

    expect(fn () => (new RestoreWeddingContext)->handle($wrapper, fn () => 'sent'))->toThrow(JobWithoutWedding::class);
});
