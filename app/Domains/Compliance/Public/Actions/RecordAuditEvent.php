<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Public\Actions;

use App\Domains\Compliance\Internal\AuditEvent;
use App\Domains\Compliance\Internal\AuditMetaSanitizer;
use App\Domains\Compliance\Internal\AuditMetaValidator;
use App\Domains\Compliance\Public\AuditAction;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use InvalidArgumentException;

/**
 * Action : écrit un événement dans le journal d'audit du mariage du contexte (S12). Appelée par les Actions sensibles
 * (droits, liens, exports, contournements admin). Le mariage vient du contexte (fail-closed). `meta` doit suivre la liste blanche
 * `AuditAction::metaSchema()` (clé inconnue ou chaîne libre : exception), puis toute clé de santé est retirée. Le sujet est un modèle dont la classe est dans la table de correspondance
 * des morphs, sinon refusé ; il doit aussi appartenir au mariage du contexte (m51), sinon refusé. Ne jamais mettre de donnée de la personne visée ni de texte libre dans `meta`.
 */
final readonly class RecordAuditEvent
{
    public function __construct(private AuditMetaValidator $validator, private AuditMetaSanitizer $sanitizer) {}

    /**
     * @param  array<string, mixed>  $meta
     */
    public function __invoke(AuditAction $action, ?User $actor = null, ?Model $subject = null, array $meta = [], bool $byPlatformAdmin = false): void
    {
        $event = new AuditEvent;
        $event->forceFill([
            'actor_user_id' => $actor === null ? null : $this->keyOf($actor),
            'by_platform_admin' => $byPlatformAdmin,
            'action' => $action,
            'meta' => $this->sanitizer->sanitize($this->validator->validate($action, $meta)),
        ]);

        if ($subject !== null) {
            $alias = array_search($subject::class, Relation::morphMap(), true);

            if (! is_string($alias)) {
                throw new InvalidArgumentException('The subject of an audit event must be a mapped morph type.');
            }

            // m51 : le sujet est une ligne du mariage du contexte, sinon l'événement en désignerait une d'un autre.
            if (! method_exists($subject, 'belongsToContextWedding') || $subject->belongsToContextWedding() !== true) {
                throw new InvalidArgumentException('The subject of an audit event must belong to the wedding of the context.');
            }

            $event->forceFill(['subject_type' => $alias, 'subject_id' => $this->keyOf($subject)]);
        }

        $event->created_at = now();
        $event->save();
    }

    private function keyOf(Model $model): string
    {
        $key = $model->getKey();

        return is_string($key) || is_int($key) ? (string) $key : throw new InvalidArgumentException('Unexpected key type.');
    }
}
