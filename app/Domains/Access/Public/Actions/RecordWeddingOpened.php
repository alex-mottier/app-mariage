<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Actions;

use App\Domains\Access\Internal\Membership;
use App\Domains\Core\Internal\Wedding;
use App\Models\User;
use App\Support\Tenancy\WeddingContext;

/**
 * Action : le compte vient d'ouvrir le mariage, ce qui alimente ses « récents » (tâche 18e). N'écrit que la ligne de ce
 * compte dans ce mariage, et au plus une fois par minute (une page du mariage ne coûte pas une écriture à chaque visite).
 * La date de modification de l'appartenance ne bouge pas : ouvrir un mariage ne la modifie pas.
 */
final readonly class RecordWeddingOpened
{
    /** Délai minimal entre deux écritures pour un même compte et un même mariage. */
    public const int MIN_INTERVAL_SECONDS = 60;

    public function __construct(private WeddingContext $context) {}

    public function __invoke(Wedding $wedding, User $user): void
    {
        $this->context->run($wedding, static function () use ($user): void {
            $membership = Membership::query()->where('user_id', $user->getKey())->first();

            if (! $membership instanceof Membership) {
                return;
            }

            $last = $membership->last_opened_at;

            if ($last !== null && $last->greaterThan(now()->subSeconds(self::MIN_INTERVAL_SECONDS))) {
                return;
            }

            $membership->timestamps = false;
            $membership->forceFill(['last_opened_at' => now()])->save();
        });
    }
}
