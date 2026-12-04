<?php

declare(strict_types=1);

namespace App\Domains\Home\Public\Data;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Les « prochaines actions » que l'Accueil sait déduire de ce qui existe déjà, dans l'ordre où elles sont proposées.
 * Le texte (titre, « pourquoi maintenant ») vit côté interface (i18n) ; la clé est la seule chose qui voyage. Chaque
 * module qui arrive ajoute ses clés ici (tâche 66 : paiement en retard, tâche échue, date limite des réponses).
 */
#[TypeScript]
enum NextActionKey: string
{
    case PartnerNames = 'partnerNames';
    case WeddingDate = 'weddingDate';
    case InviteCoOrganizer = 'inviteCoOrganizer';
}
