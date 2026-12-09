<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Actions;

use App\Domains\Core\Internal\Household;
use App\Domains\Guests\Internal\AccessLog;
use App\Domains\Guests\Internal\PreviewAgents;
use App\Domains\Guests\Public\Data\AccessKind;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Str;

/**
 * Action : note un accès au site du mariage pour un foyer du mariage du contexte (appelée par l'échange du jeton et la
 * réponse RSVP). Une « ouverture » dont le `User-Agent` est un robot d'aperçu connu devient un « aperçu » (S1) ; un
 * `User-Agent` n'est jamais gardé, seulement le nom de l'agent reconnu. Elle ne reçoit ni jeton ni adresse IP. Rend la
 * nature réellement notée. Un foyer inconnu ou d'un autre mariage lève `ModelNotFoundException` (404, S5).
 *
 * @throws ModelNotFoundException
 */
final readonly class RecordAccess
{
    public function __construct(private PreviewAgents $agents) {}

    public function __invoke(string $householdId, AccessKind $kind, ?string $userAgent = null): AccessKind
    {
        if (! Str::isUuid($householdId)) {
            throw (new ModelNotFoundException)->setModel(Household::class);
        }

        $household = Household::query()->findOrFail($householdId);

        $agent = $kind === AccessKind::Opened ? $this->agents->detect($userAgent) : null;

        $log = new AccessLog;
        $log->household_id = $household->id;
        $log->kind = $agent !== null ? AccessKind::Preview : $kind;
        $log->agent = $agent;
        $log->save();

        return $log->kind;
    }
}
