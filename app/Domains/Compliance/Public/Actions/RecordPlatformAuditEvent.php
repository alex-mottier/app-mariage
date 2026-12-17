<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Public\Actions;

use App\Domains\Compliance\Internal\PlatformAuditEvent;
use App\Domains\Compliance\Public\PlatformAuditAction;
use App\Models\User;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Action : écrit un événement dans le journal de la plateforme, hors mariage (S11). `context` suit la liste blanche
 * `PlatformAuditAction::contextKeys()` ; chaque valeur est un court jeton `[a-z0-9_.-]` (un nom de limiteur, une
 * empreinte), jamais un texte libre. L'adresse e-mail d'un compte inconnu n'y entre qu'en empreinte (`fingerprint()`),
 * jamais en clair ; le mot de passe n'y entre jamais. Le user-agent est tronqué.
 */
final readonly class RecordPlatformAuditEvent
{
    private const USER_AGENT_MAX = 200;

    /**
     * @param  array<string, string>  $context
     */
    public function __invoke(PlatformAuditAction $action, ?Request $request = null, ?User $actor = null, array $context = []): void
    {
        foreach ($context as $key => $value) {
            if (! in_array($key, $action->contextKeys(), true) || preg_match('/^[a-z0-9_.-]{1,64}$/', $value) !== 1) {
                throw new InvalidArgumentException("Invalid platform audit context key or value: {$key}.");
            }
        }

        $userAgent = $request?->userAgent();

        $event = new PlatformAuditEvent;
        $event->forceFill([
            'action' => $action,
            'user_id' => $actor?->id,
            'ip' => $request?->ip(),
            'user_agent' => $userAgent === null ? null : mb_substr($userAgent, 0, self::USER_AGENT_MAX),
            'context' => $context,
            'created_at' => now(),
        ]);
        $event->save();
    }

    /** Empreinte d'une adresse e-mail saisie : HMAC à clé d'application, tronqué ; ne permet pas de retrouver l'adresse par dictionnaire sans la clé. */
    public static function fingerprint(string $email): string
    {
        return substr(hash_hmac('sha256', mb_strtolower(trim($email)), config()->string('app.key')), 0, 16);
    }
}
