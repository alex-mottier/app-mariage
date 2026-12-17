<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Internal;

use App\Domains\Compliance\Public\PlatformAuditAction;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Événement du journal d'audit de la **plateforme** (S11) : connexions à la console, hors de tout mariage. Table globale
 * comme `users` : ni `wedding_id`, ni `BelongsToWedding`, et c'est voulu, ce journal n'appartient à aucun couple (il est
 * distinct de `audit_events`, rangé par mariage). Aucune route ni requête de `app.` ne le lit. **Ajout seul** : une ligne
 * écrite ne se modifie ni ne se supprime, ni par le modèle ni par une requête de masse. Seule l'Action
 * `RecordPlatformAuditEvent` écrit.
 *
 * @property string $id UUIDv7
 * @property PlatformAuditAction $action
 * @property string|null $user_id
 * @property string|null $ip
 * @property string|null $user_agent
 * @property array<string, string> $context
 * @property CarbonInterface $created_at
 */
#[UseEloquentBuilder(PlatformAuditEventBuilder::class)]
final class PlatformAuditEvent extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    protected static function booted(): void
    {
        self::updating(static function (): never {
            throw new LogicException('The platform audit log is append-only.');
        });

        self::deleting(static function (): never {
            throw new LogicException('The platform audit log is append-only.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action' => PlatformAuditAction::class,
            'context' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
