<?php

declare(strict_types=1);

namespace App\Domains\Access\Internal;

/** État d'un lien d'accès, dérivé de ses colonnes de date (m328). */
enum AccountInvitationState: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Revoked = 'revoked';
    case Expired = 'expired';
}
