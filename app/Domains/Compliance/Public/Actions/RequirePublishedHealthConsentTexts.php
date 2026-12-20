<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Public\Actions;

use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Compliance\Public\Exceptions\ConsentTextUnpublished;
use App\Domains\Compliance\Public\Queries\ShowConsentText;
use App\Models\User;

/**
 * Garde partagée (34a, S12) : refuse d'enregistrer de la santé tant qu'aucune version de `health_allergies` ni de
 * `health_on_behalf` n'est publiée. Le refus lève `ConsentTextUnpublished` et laisse une entrée de journal
 * (`ConsentTextUnpublished`, finalité en `meta`). Sans appelant avant 34b, qui l'appelle avant toute écriture de santé.
 *
 * Le mariage vient du contexte. Si l'appelant est dans une transaction qu'il annule sur l'exception, il journalise après
 * l'annulation (voir `UpdateHousehold`) : ici l'entrée est écrite avant de lever.
 *
 * @throws ConsentTextUnpublished
 */
final readonly class RequirePublishedHealthConsentTexts
{
    /** Finalités dont le texte doit être publié avant toute donnée de santé. */
    public const array PURPOSES = ['health_allergies', 'health_on_behalf'];

    public function __construct(private ShowConsentText $show, private RecordAuditEvent $audit) {}

    public function __invoke(?User $actor = null): void
    {
        foreach (self::PURPOSES as $purpose) {
            if (($this->show)($purpose) === null) {
                ($this->audit)(AuditAction::ConsentTextUnpublished, $actor, meta: ['purpose' => $purpose]);

                throw new ConsentTextUnpublished($purpose);
            }
        }
    }
}
