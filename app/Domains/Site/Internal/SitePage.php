<?php

declare(strict_types=1);

namespace App\Domains\Site\Internal;

use App\Support\Tenancy\BelongsToWedding;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Une page du site d'un mariage : son brouillon (document de site) et la version du schéma qui l'a validé. Table de
 * mariage ordinaire (`BelongsToWedding`). `draft` est lu en TEXTE JSON, sans cast `array` : `{}` et `[]` s'y confondraient
 * (voir `BlockValidator`). L'écriture passe par `SaveSiteDraft`, jamais directement.
 *
 * @property string $id UUIDv7
 * @property string $wedding_id
 * @property string $slug
 * @property string $draft Document de site, JSON
 * @property int $schema_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['slug', 'draft', 'schema_version'])]
#[UseFactory(SitePageFactory::class)]
final class SitePage extends Model
{
    /** @use HasFactory<SitePageFactory> */
    use BelongsToWedding, HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['schema_version' => 'integer'];
    }
}
