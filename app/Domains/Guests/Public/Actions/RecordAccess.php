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
 * nature réellement notée. Une ouverture ou un aperçu répété dans la fenêtre de `guests.access_log_window_minutes` n'écrit
 * pas de nouvelle ligne (m93). Un foyer inconnu ou d'un autre mariage lève `ModelNotFoundException` (404, S5).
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

        $kind = $agent !== null ? AccessKind::Preview : $kind;

        if ($kind !== AccessKind::Answered && $this->alreadyNoted($household->id, $kind)) {
            return $kind;
        }

        $log = new AccessLog;
        $log->household_id = $household->id;
        $log->kind = $kind;
        $log->agent = $agent;
        $log->save();

        return $log->kind;
    }

    /**
     * Dédoublonnage (m93) : une ouverture ou un aperçu déjà noté pour ce foyer dans la fenêtre de temps
     * (`guests.access_log_window_minutes`) n'écrit pas de seconde ligne. Une réponse est toujours notée. Le test et
     * l'écriture ne sont pas atomiques : deux requêtes simultanées peuvent écrire deux lignes, sans conséquence.
     */
    private function alreadyNoted(string $householdId, AccessKind $kind): bool
    {
        $window = max(0, config()->integer('guests.access_log_window_minutes', 30));

        return $window > 0 && AccessLog::query()
            ->where('household_id', $householdId)
            ->where('kind', $kind->value)
            ->where('created_at', '>=', now()->subMinutes($window))
            ->exists();
    }
}
