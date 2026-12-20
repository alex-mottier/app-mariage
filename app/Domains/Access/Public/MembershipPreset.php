<?php

declare(strict_types=1);

namespace App\Domains\Access\Public;

/**
 * Préréglage de départ d'une appartenance : l'ensemble de permissions que ce rôle porte, **en code** (S9). Les `grants`
 * d'une personne ou d'un groupe s'ajoutent à ce socle, ils ne le retirent jamais.
 *
 * - `Couple` (« Mariés ») : toutes les permissions du catalogue.
 * - `CoOrganizer` : liste blanche explicite, sans `site.publish` ni `guests.health.view`, ni aucun montant, ni la gestion
 *   de l'équipe, l'export ou les réglages du mariage.
 * - `CoOrganizerWithBudget` : le co-organisateur, plus `budget.view` et `budget.edit`.
 */
enum MembershipPreset: string
{
    case Couple = 'couple';
    case CoOrganizer = 'co_organizer';
    case CoOrganizerWithBudget = 'co_organizer_budget';

    /**
     * Les seuls préréglages qu'une invitation peut accorder (m270) : jamais `Couple`.
     *
     * @return list<self>
     */
    public static function invitable(): array
    {
        return [self::CoOrganizer, self::CoOrganizerWithBudget];
    }

    /**
     * @return list<Permission>
     */
    public function permissions(): array
    {
        $coOrganizer = [
            Permission::GuestsView,
            Permission::GuestsEdit,
            Permission::RsvpManage,
            Permission::EventsManage,
            Permission::SiteEdit,
            Permission::MediaManage,
            Permission::PlanningView,
            Permission::PlanningEdit,
        ];

        return match ($this) {
            self::Couple => Permission::cases(),
            self::CoOrganizer => $coOrganizer,
            self::CoOrganizerWithBudget => [...$coOrganizer, Permission::BudgetView, Permission::BudgetEdit],
        };
    }
}
