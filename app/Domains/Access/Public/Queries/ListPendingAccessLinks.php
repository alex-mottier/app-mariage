<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Queries;

use App\Domains\Access\Internal\AccountInvitation;
use App\Domains\Access\Internal\AccountInvitationState;
use App\Domains\Access\Public\Data\PendingAccessLinkData;
use App\Domains\Access\Public\Data\PendingAccessLinksData;
use Illuminate\Support\Facades\Date;

/**
 * Query : les liens d'accès du mariage du contexte qui n'ont été ni acceptés ni révoqués (S5, fail-closed sans contexte : le
 * scope du modèle), les plus récents d'abord, **bornés** à `LIMIT` (la page ne s'allonge pas sans fin) avec leur nombre total.
 * L'état est lu par `AccountInvitation::state()` (m328) : `pending`, ou `expired` pour un lien dont la date est passée. Un DTO
 * par lien, jamais le modèle, jamais le jeton ni son empreinte (S1, S8). Ne vérifie pas le droit : la route exige `team.manage`.
 */
final readonly class ListPendingAccessLinks
{
    public const int LIMIT = 10;

    public function __invoke(): PendingAccessLinksData
    {
        $open = static fn () => AccountInvitation::query()->whereNull('consumed_at')->whereNull('revoked_at');
        $links = [];

        foreach ($open()->orderByDesc('created_at')->orderByDesc('id')->limit(self::LIMIT)->get() as $invitation) {
            $state = $invitation->state();

            if (! in_array($state, [AccountInvitationState::Pending, AccountInvitationState::Expired], true)) {
                continue;
            }

            $links[] = new PendingAccessLinkData(
                $invitation->id,
                $invitation->preset->value,
                $state->value,
                Date::instance($invitation->created_at ?? Date::now())->utc()->toIso8601String(),
                Date::instance($invitation->expires_at)->utc()->toIso8601String(),
            );
        }

        return new PendingAccessLinksData($links, $open()->count());
    }
}
