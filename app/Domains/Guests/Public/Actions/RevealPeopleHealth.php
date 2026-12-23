<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Actions;

use App\Domains\Compliance\Public\Actions\RecordAuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Guests\Internal\PersonHealth;
use App\Domains\Guests\Public\Data\PersonHealthData;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Log;

/**
 * Action (35c, S12, m119, m389) : lit les allergies déclarées des personnes données, déchiffrées pour l'affichage seulement, dans
 * le mariage du contexte (une personne d'un autre mariage n'y a aucune ligne). L'appelant a déjà vérifié `guests.health.view`.
 *
 * - Chaque lecture est inscrite au journal d'audit : l'action, la personne et l'acteur, jamais la valeur (m389).
 * - Une valeur indéchiffrable devient « illisible » sur sa ligne et est signalée au journal d'application sans la valeur : elle ne
 *   fait jamais échouer la liste (m119). Une clé santé absente ou invalide, elle, lève l'erreur : c'est une panne de
 *   configuration, qui ne doit pas se faire passer pour une valeur illisible.
 * - Seules les personnes qui ont une valeur sortent : le simple fait d'être listé révèle une allergie.
 *
 * @return list<PersonHealthData>
 */
final readonly class RevealPeopleHealth
{
    public function __construct(private RecordAuditEvent $audit) {}

    /**
     * @param  list<string>  $personIds
     * @return list<PersonHealthData>
     */
    public function __invoke(array $personIds, User $actor): array
    {
        if ($personIds === []) {
            return [];
        }

        $rows = [];

        foreach (PersonHealth::query()->whereIn('person_id', $personIds)->whereNotNull('allergies')->orderBy('person_id')->get() as $health) {
            try {
                $rows[] = new PersonHealthData($health->person_id, $health->allergies, true);
            } catch (DecryptException) {
                Log::warning('A health value cannot be decrypted.', ['person_id' => $health->person_id]);
                $rows[] = new PersonHealthData($health->person_id, null, false);
            }

            ($this->audit)(AuditAction::PersonHealthRead, $actor, null, ['person_id' => $health->person_id]);
        }

        return $rows;
    }
}
