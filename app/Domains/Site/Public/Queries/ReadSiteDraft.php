<?php

declare(strict_types=1);

namespace App\Domains\Site\Public\Queries;

use App\Domains\Site\Internal\SitePage;
use App\Support\Blocks\BlockValidator;
use App\Support\Blocks\ContentMigrator;
use App\Support\Blocks\InvalidSiteDocument;
use App\Support\Blocks\UnsupportedSchemaVersion;
use JsonException;
use stdClass;

/**
 * Lit le brouillon d'une page du site du mariage COURANT, monté à la version courante du schéma puis re-validé : on ne
 * rend jamais un contenu qui ne passerait plus le schéma. Rend des OBJETS (`json_decode(..., false)`), jamais un tableau.
 */
final readonly class ReadSiteDraft
{
    public function __construct(private ContentMigrator $migrator, private BlockValidator $validator) {}

    /**
     * @throws InvalidSiteDocument
     * @throws UnsupportedSchemaVersion
     */
    public function __invoke(string $pageSlug): ?stdClass
    {
        $page = SitePage::query()->where('slug', $pageSlug)->first();

        if ($page === null) {
            return null;
        }

        try {
            $stored = json_decode($page->draft, false, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidSiteDocument(['/: stored draft is not valid JSON']);
        }

        if (! $stored instanceof stdClass) {
            throw new InvalidSiteDocument(['/: stored draft is not an object']);
        }

        $document = $this->migrator->upgrade($stored, $page->schema_version);
        $this->validator->assertValid($document);

        return $document;
    }
}
