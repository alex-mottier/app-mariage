<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Queries;

use App\Domains\Access\Public\Data\PlatformWeddingDetailData;
use App\Domains\Compliance\Public\Actions\RecordPlatformAuditEvent;
use App\Domains\Compliance\Public\PlatformAuditAction;
use App\Models\User;
use App\Support\Hosts\GuestSiteUrl;
use App\Support\Tenancy\PlatformWeddingDirectory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;

/**
 * Query de la console plateforme (S5, S11) : la fiche d'un mariage désigné par son slug (prénoms, date, adresse du site), ou
 * null s'il n'existe pas. Lecture hors scope par la même porte que la liste (`PlatformWeddingDirectory`), journalisée au
 * journal de la plateforme (le mariage pour sujet, avec l'IP et le user-agent de `$request`) avant de rendre quoi que ce soit.
 * `$admin` est revérifié ici (défense en profondeur).
 *
 * @throws AuthorizationException
 */
final readonly class ShowWeddingAsPlatformAdmin
{
    public function __construct(private RecordPlatformAuditEvent $audit, private PlatformWeddingDirectory $directory) {}

    public function __invoke(User $admin, string $slug, Request $request): ?PlatformWeddingDetailData
    {
        if (! $admin->is_platform_admin) {
            throw new AuthorizationException;
        }

        $row = $this->directory->find($slug);

        if ($row === null) {
            return null;
        }

        ($this->audit)(PlatformAuditAction::WeddingViewed, $request, $admin, ['wedding' => $row['id']]);

        return new PlatformWeddingDetailData($row['slug'], $row['partner_one'], $row['partner_two'], $row['wedding_date'], GuestSiteUrl::for($row['slug'], '/'));
    }
}
