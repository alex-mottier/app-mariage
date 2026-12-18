<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Queries;

use App\Domains\Access\Public\Data\PlatformWeddingData;
use App\Domains\Compliance\Public\Actions\RecordPlatformAuditEvent;
use App\Domains\Compliance\Public\PlatformAuditAction;
use App\Models\User;
use App\Support\Tenancy\PlatformWeddingDirectory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;

/**
 * Query de la console plateforme (S5, S11) : tous les mariages (slug, prénoms, date), triés par date (sans date en dernier)
 * puis par slug. C'est la seule lecture de la liste des mariages : la requête de base de `Wedding` la refuse (`RootQueryBuilder`).
 * `$admin` est revérifié ici (défense en profondeur). La lecture passe par `PlatformWeddingDirectory` et est journalisée **avant** d'avoir lieu (journal de la
 * plateforme) : sans trace écrite, rien n'est lu. Seules quatre colonnes sont lues, jamais le lieu ni une donnée de santé.
 *
 * @throws AuthorizationException
 */
final readonly class ListWeddingsAsPlatformAdmin
{
    public function __construct(private RecordPlatformAuditEvent $audit, private PlatformWeddingDirectory $directory) {}

    /**
     * @return list<PlatformWeddingData>
     */
    public function __invoke(User $admin, ?Request $request = null): array
    {
        if (! $admin->is_platform_admin) {
            throw new AuthorizationException;
        }

        ($this->audit)(PlatformAuditAction::WeddingsListed, $request, $admin);

        $weddings = array_map(
            static fn (array $row): PlatformWeddingData => new PlatformWeddingData($row['slug'], $row['partner_one'], $row['partner_two'], $row['wedding_date']),
            ($this->directory)(),
        );

        // Les dates sont `Y-m-d` : l'ordre des chaînes est l'ordre chronologique ; une date absente passe après.
        usort($weddings, static fn (PlatformWeddingData $a, PlatformWeddingData $b): int => [$a->date ?? '9999-12-31', $a->slug] <=> [$b->date ?? '9999-12-31', $b->slug]);

        return $weddings;
    }
}
