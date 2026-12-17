<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Actions;

use App\Domains\Compliance\Public\Actions\RecordAuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Core\Internal\Wedding;
use App\Domains\Core\Public\Actions\CreateWedding;
use App\Domains\Core\Public\Data\NewWeddingInput;
use App\Models\User;
use App\Support\Database\Atomically;
use App\Support\Tenancy\WeddingContext;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Action de la console plateforme (S5, S11) : crée un mariage pour un compte de l'équipe, et note ce contournement du scope
 * dans le journal d'audit du mariage créé (`WeddingCreatedByAdmin`, le mariage pour sujet, aucune donnée du couple), dans la même
 * transaction que la création : pas de mariage sans trace. `$admin` est le compte que le garde de la console a authentifié
 * (`platform.admin`) ; il est revérifié ici (défense en profondeur) et c'est lui, jamais un paramètre, qui fait écrire
 * `by_platform_admin` (m51). Le mariage est créé et écrit par `CreateWedding` ; l'audit s'écrit dans son contexte.
 *
 * @throws AuthorizationException
 */
final readonly class CreateWeddingAsPlatformAdmin
{
    public function __construct(
        private Atomically $atomically,
        private CreateWedding $create,
        private WeddingContext $context,
        private RecordAuditEvent $audit,
    ) {}

    public function __invoke(User $admin, NewWeddingInput $input): Wedding
    {
        if (! $admin->is_platform_admin) {
            throw new AuthorizationException;
        }

        return ($this->atomically)(function () use ($admin, $input): Wedding {
            $wedding = ($this->create)($input);

            $this->context->run($wedding, fn () => ($this->audit)(AuditAction::WeddingCreatedByAdmin, $admin, $wedding, byPlatformAdmin: true));

            return $wedding;
        });
    }
}
