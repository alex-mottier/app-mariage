<?php

declare(strict_types=1);

namespace App\Domains\Home\Public\Queries;

use App\Domains\Access\Public\Queries\CountWeddingMembers;
use App\Domains\Home\Public\Data\NextActionKey;
use App\Domains\Home\Public\Data\WeddingHomeData;
use App\Support\Tenancy\WeddingContext;

/**
 * Query : l'Accueil du mariage du contexte (fail-closed sans contexte). Les prochaines actions ne viennent que de
 * faits déjà en base : prénoms manquants, date « à définir », mariage porté par un seul compte. Aucune horloge ici :
 * « le mariage a eu lieu » se juge côté interface, avec l'heure de la personne. L'invitation d'un co-organisateur n'est
 * proposée qu'à qui détient `team.manage` (m36) : l'appelant (contrôleur) passe le droit, la Query ne connaît pas l'utilisateur.
 */
final readonly class GetWeddingHome
{
    public function __construct(
        private WeddingContext $context,
        private CountWeddingMembers $countMembers,
    ) {}

    public function __invoke(bool $canManageTeam): WeddingHomeData
    {
        $wedding = $this->context->wedding();
        $partnerOne = $this->filled($wedding->partner_one);
        $partnerTwo = $this->filled($wedding->partner_two);

        $actions = [];

        if ($partnerOne === null || $partnerTwo === null) {
            $actions[] = NextActionKey::PartnerNames;
        }

        if ($wedding->wedding_date === null) {
            $actions[] = NextActionKey::WeddingDate;
        }

        if ($canManageTeam && ($this->countMembers)() === 1) {
            $actions[] = NextActionKey::InviteCoOrganizer;
        }

        return new WeddingHomeData(
            $partnerOne,
            $partnerTwo,
            $wedding->wedding_date?->format('Y-m-d'),
            $wedding->created_at?->format('Y-m-d'),
            $this->filled($wedding->venue),
            $actions,
        );
    }

    private function filled(?string $name): ?string
    {
        $name = $name === null ? '' : trim($name);

        return $name === '' ? null : $name;
    }
}
