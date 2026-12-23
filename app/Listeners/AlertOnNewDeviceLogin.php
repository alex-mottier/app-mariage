<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Auth\BrowserLabel;
use App\Auth\KnownDevices;
use App\Models\User;
use App\Notifications\NewDeviceLogin;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;

/**
 * Alerte de nouvelle connexion (tâche 23c1, S19). Seul le garde `web` (back-office des mariés) est concerné : la console
 * plateforme impose déjà son propre second facteur, et le site du mariage n'a pas de compte. Avec le code à deux
 * étapes, `Login` n'est émis qu'après le défi réussi.
 */
final readonly class AlertOnNewDeviceLogin
{
    public function __construct(private KnownDevices $devices, private Request $request) {}

    public function handleLogin(Login $event): void
    {
        if ($event->guard !== 'web' || ! $event->user instanceof User) {
            return;
        }

        if (! $this->devices->recognize($event->user, $this->request)) {
            $event->user->notify(new NewDeviceLogin(CarbonImmutable::now(), BrowserLabel::describe($this->request->userAgent())));
        }
    }

    /** L'inscription connecte aussitôt le compte : son navigateur est retenu avant, sans alerte. */
    public function handleRegistered(Registered $event): void
    {
        if ($event->user instanceof User) {
            $this->devices->recognize($event->user, $this->request);
        }
    }
}
