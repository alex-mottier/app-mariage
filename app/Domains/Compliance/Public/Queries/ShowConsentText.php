<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Public\Queries;

use App\Domains\Compliance\Internal\ConsentText;
use App\Domains\Compliance\Public\Data\ConsentTextData;

/**
 * Query : la version en vigueur (la plus récente) du texte d'une finalité, ou une version précise (preuve : ce qu'une
 * personne a accepté). `null` si elle n'existe pas.
 */
final readonly class ShowConsentText
{
    public function __invoke(string $purpose, ?int $version = null): ?ConsentTextData
    {
        $query = ConsentText::query()->where('purpose', $purpose);
        $text = $version === null ? $query->orderByDesc('version')->first() : $query->where('version', $version)->first();

        return $text === null ? null : new ConsentTextData($text->id, $text->purpose, $text->version, $text->body, $text->published_at->toIso8601String());
    }
}
