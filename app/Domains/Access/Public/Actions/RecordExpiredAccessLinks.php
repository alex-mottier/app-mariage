<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Actions;

use App\Domains\Access\Internal\AccountInvitation;
use App\Domains\Compliance\Public\Actions\RecordAuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Core\Internal\Wedding;
use App\Support\Database\Atomically;
use App\Support\Tenancy\WeddingContext;
use Illuminate\Support\Facades\Date;

/**
 * Action : inscrit au journal d'audit, une seule fois chacun, les liens d'accès du mariage arrivés à expiration sans avoir
 * été acceptés ni révoqués (55c1, S1). Sans acteur (l'expiration est un événement du temps) ; le lien est le sujet, le
 * préréglage la seule donnée, jamais le jeton. `expiry_recorded_at` garantit l'unicité même si deux appels se croisent
 * (`UPDATE … WHERE expiry_recorded_at IS NULL` : une seule ligne gagnante). Appelée à chaque refus d'acceptation d'un lien
 * connu ; un balayage planifié ou l'écran Équipe (55c2) peuvent l'appeler aussi.
 */
final readonly class RecordExpiredAccessLinks
{
    /** Au plus ce nombre de liens par appel : le reste sera inscrit à l'appel suivant. */
    private const int BATCH = 100;

    public function __construct(private WeddingContext $context, private RecordAuditEvent $audit, private Atomically $atomically) {}

    /** Renvoie le nombre d'expirations inscrites. */
    public function __invoke(Wedding $wedding): int
    {
        return $this->context->run($wedding, fn (): int => ($this->atomically)(function (): int {
            $now = Date::now();
            $recorded = 0;

            $due = AccountInvitation::query()
                ->whereNull('consumed_at')
                ->whereNull('revoked_at')
                ->whereNull('expiry_recorded_at')
                ->where('expires_at', '<=', $now)
                ->orderBy('expires_at')
                ->limit(self::BATCH)
                ->get();

            foreach ($due as $invitation) {
                $won = AccountInvitation::query()->whereKey($invitation->id)->whereNull('expiry_recorded_at')->update(['expiry_recorded_at' => $now]);

                if ($won === 1) {
                    ($this->audit)(AuditAction::AccessLinkExpired, null, $invitation, ['preset' => $invitation->preset]);
                    $recorded++;
                }
            }

            return $recorded;
        }));
    }
}
