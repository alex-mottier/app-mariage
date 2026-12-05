<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Internal;

use App\Domains\Compliance\Public\AuditAction;
use App\Support\Tenancy\BelongsToWedding;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/**
 * Événement du journal d'audit d'un mariage (S12). Table de mariage ordinaire (trait, scope, contexte). **Ajout seul** :
 * une ligne écrite ne se modifie ni ne se supprime, ni par le modèle ni par une requête de masse (`AuditEventBuilder`). Aucun attribut assignable en masse : seule l'Action
 * `RecordAuditEvent` écrit, après avoir retiré toute donnée de santé de `meta`. Le sujet est un `morphTo` dont le type est un
 * alias de la table de correspondance (`Relation::enforceMorphMap`, jamais un nom de classe).
 *
 * @property string $id UUIDv7
 * @property string $wedding_id
 * @property string|null $actor_user_id
 * @property bool $by_platform_admin
 * @property AuditAction $action
 * @property string|null $subject_type
 * @property string|null $subject_id
 * @property array<string, mixed> $meta
 * @property CarbonInterface $created_at
 */
#[UseEloquentBuilder(AuditEventBuilder::class)]
final class AuditEvent extends Model
{
    use BelongsToWedding, HasUuids;

    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        // m53 : la liste blanche et le filtre santé valent pour toute création, pas seulement via RecordAuditEvent
        // (forceFill()->save(), replicate()->save()).
        self::creating(static function (self $event): void {
            $event->meta = app(AuditMetaSanitizer::class)->sanitize(app(AuditMetaValidator::class)->validate($event->action, $event->meta));
        });

        self::updating(static function (): never {
            throw new LogicException('The audit log is append-only.');
        });

        self::deleting(static function (): never {
            throw new LogicException('The audit log is append-only.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action' => AuditAction::class,
            'by_platform_admin' => 'boolean',
            'meta' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
