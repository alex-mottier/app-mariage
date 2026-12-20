<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Actions;

use App\Domains\Access\Public\Data\IssuedAccessLink;
use App\Domains\Access\Public\MembershipPreset;
use App\Domains\Core\Internal\Wedding;
use App\Models\User;
use DateInterval;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;

/**
 * Action de la console plateforme (S1, S11) : émet le lien d'accès des mariés (préréglage `Couple`, valable 7 jours) pour le
 * mariage désigné par son slug, par `IssueAccessLinkAsPlatformAdmin` (audit des deux journaux, annulation du lien précédent
 * encore en attente). `$admin` est revérifié avant toute lecture : un compte qui n'est pas administrateur ne peut pas
 * sonder les slugs.
 *
 * @throws AuthorizationException
 * @throws ModelNotFoundException slug inconnu
 */
final readonly class IssueCoupleLinkAsPlatformAdmin
{
    public const string VALIDITY = 'P7D';

    public function __construct(private IssueAccessLinkAsPlatformAdmin $issue) {}

    public function __invoke(User $admin, string $slug, Request $request): IssuedAccessLink
    {
        if (! $admin->is_platform_admin) {
            throw new AuthorizationException;
        }

        $wedding = Wedding::query()->where('slug', $slug)->firstOrFail();

        return ($this->issue)($admin, $wedding, MembershipPreset::Couple, new DateInterval(self::VALIDITY), $request);
    }
}
