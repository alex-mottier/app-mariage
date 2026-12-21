<?php

declare(strict_types=1);

namespace App\Domains\Site\Public\Actions;

use App\Domains\Site\Internal\SitePage;
use App\Support\Blocks\BlockSchema;
use App\Support\Blocks\BlockValidator;
use App\Support\Blocks\InvalidSiteDocument;
use App\Support\Blocks\RichTextSanitizer;
use InvalidArgumentException;

/**
 * Enregistre le brouillon d'une page du site du mariage COURANT (contexte). Le document est validé par le JSON Schema
 * généré, ses champs de texte riche sont assainis (S4), puis il est revalidé avant toute écriture ; la version du schéma est stockée avec lui. Rien n'est écrit si le document est refusé.
 */
final readonly class SaveSiteDraft
{
    /** Taille maximale du document, en octets : une borne avant le décodage JSON (le schéma borne le reste). */
    public const MAX_BYTES = 500_000;

    public function __construct(private BlockValidator $validator, private BlockSchema $schema, private RichTextSanitizer $sanitizer) {}

    /**
     * @throws InvalidSiteDocument
     * @throws InvalidArgumentException
     */
    public function __invoke(string $pageSlug, string $documentJson): void
    {
        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $pageSlug) !== 1 || strlen($pageSlug) > 64) {
            throw new InvalidArgumentException('Invalid page slug.');
        }

        if (strlen($documentJson) > self::MAX_BYTES) {
            throw new InvalidSiteDocument(['/: document too large']);
        }

        $document = $this->validator->assertValidJson($documentJson);

        // S4 : texte riche assaini avant l'écriture, puis revalidé (l'assainissement peut allonger le texte).
        $this->sanitizer->sanitizeDocument($document);
        $this->validator->assertValid($document);

        SitePage::query()->updateOrCreate(
            ['slug' => $pageSlug],
            ['draft' => json_encode($document, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'schema_version' => $this->schema->version()],
        );
    }
}
