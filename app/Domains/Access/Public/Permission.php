<?php

declare(strict_types=1);

namespace App\Domains\Access\Public;

/**
 * Catalogue des permissions fines (S9, S12), en code : une permission est une valeur de cette enum, jamais une chaîne
 * libre. Le nom est `<module>.<action>` ; `guests.health.view` (santé, S12), `budget.view` (tout montant), `site.publish`,
 * `team.manage` et `wedding.export` sont sensibles : aucun préréglage de co-organisateur ne les porte.
 *
 * Ajouter une permission : un cas ici, puis l'inscrire explicitement dans les préréglages qui la portent. Un préréglage
 * est une liste blanche : une permission nouvelle n'est jamais accordée par défaut (sauf aux Mariés, qui ont tout).
 */
enum Permission: string
{
    case GuestsView = 'guests.view';
    case GuestsEdit = 'guests.edit';
    case GuestsHealthView = 'guests.health.view';
    case RsvpManage = 'rsvp.manage';
    case EventsManage = 'events.manage';
    case SiteEdit = 'site.edit';
    case SitePublish = 'site.publish';
    case MediaManage = 'media.manage';
    case PlanningView = 'planning.view';
    case PlanningEdit = 'planning.edit';
    case BudgetView = 'budget.view';
    case BudgetEdit = 'budget.edit';
    case TeamManage = 'team.manage';
    case WeddingExport = 'wedding.export';
    case WeddingSettings = 'wedding.settings';
}
