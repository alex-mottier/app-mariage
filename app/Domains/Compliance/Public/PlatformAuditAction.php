<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Public;

/**
 * Actions du journal de la plateforme (S11), en code : une valeur par intention, jamais une chaîne libre. Les valeurs
 * `Totp*` sont écrites par `AdminTotpController` (23a2).
 */
enum PlatformAuditAction: string
{
    /** Mot de passe juste : la console reste fermée jusqu'au code à deux étapes. */
    case LoginSucceeded = 'login.succeeded';
    case LoginFailed = 'login.failed';
    case LoginThrottled = 'login.throttled';
    case TotpEnabled = 'totp.enabled';
    case TotpChallengeSucceeded = 'totp.challenge_succeeded';
    case TotpChallengeFailed = 'totp.challenge_failed';
    /** Lecture de la liste de tous les mariages par la console (S5, S11) : hors scope, donc journalisée. */
    case WeddingsListed = 'weddings.listed';
    /** Mariage créé depuis la console (m292) : le mariage pour sujet (`wedding`), jamais les prénoms. */
    case WeddingCreated = 'wedding.created';
    /** Lien d'accès émis depuis la console (S1, S11) : le mariage pour sujet (`wedding`), jamais le jeton. */
    case AccessLinkIssued = 'access_link.issued';
    /** Fiche d'un mariage ouverte depuis la console (S5, S11) : hors scope, donc journalisée ; le mariage pour sujet (`wedding`). */
    case WeddingViewed = 'wedding.viewed';
    /** Limite de débit de la page « Accepter » dépassée (S1, m319) : le nom du limiteur seulement, jamais le jeton. */
    case AccessLinkThrottled = 'access_link.throttled';
    /** Limite de débit de « mot de passe oublié » ou de la réinitialisation dépassée (23c2, A2) : le nom de la route seulement, jamais l'adresse ni le jeton. */
    case PasswordResetThrottled = 'password_reset.throttled';

    /**
     * Clés admises dans `context` (toutes facultatives) : jamais de texte libre ni de donnée d'une personne.
     *
     * @return list<string>
     */
    public function contextKeys(): array
    {
        return match ($this) {
            self::LoginFailed => ['email_fp'],
            self::LoginThrottled, self::AccessLinkThrottled, self::PasswordResetThrottled => ['limiter'],
            self::WeddingCreated, self::AccessLinkIssued, self::WeddingViewed => ['wedding'],
            default => [],
        };
    }
}
