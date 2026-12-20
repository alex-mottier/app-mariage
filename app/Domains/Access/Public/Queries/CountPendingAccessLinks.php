<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Queries;

use App\Domains\Access\Internal\AccountInvitation;
use Illuminate\Support\Facades\Date;

/**
 * Query : nombre de liens d'accès du mariage du contexte encore utilisables (ni consommés, ni révoqués, ni expirés). Ne lit jamais un
 * jeton ni une empreinte.
 */
final readonly class CountPendingAccessLinks
{
    public function __invoke(): int
    {
        return AccountInvitation::query()->whereNull('consumed_at')->whereNull('revoked_at')->where('expires_at', '>', Date::now())->count();
    }
}
