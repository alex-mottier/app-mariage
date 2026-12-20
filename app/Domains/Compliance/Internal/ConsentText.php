<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Internal;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Une version exacte d'un texte de consentement (44b, C2). Table globale de la plateforme (aucun `wedding_id`, voir la
 * migration). **Publiée dès sa création, jamais modifiée ni supprimée** : ni par le modèle (`updating`, `deleting`) ni
 * par une requête de masse (`ConsentTextBuilder`). Aucun attribut assignable en masse : seule l'Action
 * `PublishConsentText` écrit.
 *
 * @property string $id UUIDv7
 * @property string $purpose
 * @property int $version
 * @property string $body
 * @property string $body_hash
 * @property CarbonInterface $published_at
 */
#[UseEloquentBuilder(ConsentTextBuilder::class)]
final class ConsentText extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $guarded = ['*'];

    protected static function booted(): void
    {
        self::updating(static function (): never {
            throw new LogicException('A published consent text is never modified or deleted.');
        });

        self::deleting(static function (): never {
            throw new LogicException('A published consent text is never modified or deleted.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'published_at' => 'datetime',
        ];
    }
}
