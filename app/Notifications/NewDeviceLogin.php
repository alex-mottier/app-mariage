<?php

declare(strict_types=1);

namespace App\Notifications;

use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

/**
 * E-mail au titulaire d'un compte après une connexion depuis un appareil jamais vu (tâche 23c1, S19). Il donne la date
 * et un navigateur approximatif, puis la marche à suivre ; jamais l'adresse IP ni un lien (un lien de connexion dans un
 * e-mail d'alerte apprendrait à cliquer sur les imitations). Notification de compte, hors de tout mariage.
 *
 * Un compte supprimé entre-temps, ou un ancien id entier resté en file (m26), fait supprimer le job sans erreur.
 */
#[DeleteWhenMissingModels]
final class NewDeviceLogin extends Notification implements ShouldQueue
{
    use Queueable;

    /** Fuseau d'affichage de la date : le service et ses comptes sont en Suisse. */
    private const string TIMEZONE = 'Europe/Zurich';

    public function __construct(
        public readonly CarbonImmutable $occurredAt,
        public readonly string $browser,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('login_alert.subject'))
            ->view(['mail.new-device-login', 'mail.new-device-login-text'], [
                'when' => $this->occurredAt->setTimezone(self::TIMEZONE)->settings(['locale' => 'fr'])->isoFormat('D MMMM YYYY [à] HH:mm'),
                'browser' => $this->browser,
            ]);
    }
}
