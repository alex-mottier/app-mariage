<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * E-mail de réinitialisation du mot de passe, envoyé en file (tâche 23c2, A1, S19) : envoyé pendant la requête, il
 * allongeait de plusieurs centaines de millisecondes la réponse pour un compte existant, et révélait donc le compte malgré
 * la réponse neutre. Le payload est chiffré : il porte le jeton en clair jusqu'à l'envoi (la table ne garde qu'un haché).
 * Hors `app/Domains` : le compte n'appartient à aucun mariage, ce n'est pas un `WeddingJob`.
 */
final class QueuedResetPassword extends ResetPassword implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;
}
