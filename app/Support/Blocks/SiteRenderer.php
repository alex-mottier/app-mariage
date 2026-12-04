<?php

declare(strict_types=1);

namespace App\Support\Blocks;

use App\Http\Data\GuestBlockData;
use stdClass;

/**
 * Du document de site aux blocs envoyés au navigateur. Ordre fixe : valider, retirer ce que le visiteur ne doit pas
 * voir (bloc désactivé, audience), puis seulement alors appeler les fournisseurs de données et construire les props.
 * Un bloc retiré n'est ni calculé ni sérialisé : rien à fuir.
 */
final readonly class SiteRenderer
{
    public const DEFAULT_LOCALE = 'fr';

    public function __construct(
        private BlockValidator $validator,
        private BlockSchema $schema,
        private AudienceFilter $audience,
        private DataProviders $providers,
    ) {}

    /**
     * @return list<GuestBlockData>
     *
     * @throws InvalidSiteDocument
     */
    public function render(stdClass $document, ?GuestViewer $viewer, string $locale = self::DEFAULT_LOCALE): array
    {
        $this->validator->assertValid($document);

        $puckData = $document->{$locale} ?? $document->{self::DEFAULT_LOCALE};
        $known = $this->schema->blocks();
        $blocks = [];

        foreach ($puckData->content as $block) {
            /** @var array<string, mixed> $props */
            $props = json_decode((string) json_encode($block->props), true, 64, JSON_THROW_ON_ERROR);
            $audience = is_array($props['audience'] ?? null) ? $props['audience'] : [];

            if (($props['enabled'] ?? false) !== true || ! $this->audience->allows($audience, $viewer)) {
                continue;
            }

            unset($props['enabled'], $props['audience']);

            $provider = $known[$block->type]['dataProvider'] ?? null;
            $data = $provider === null ? null : $this->providers->for($provider)->provide($viewer, $props);

            $id = $props['id'] ?? null;

            if (! is_string($id)) {
                throw new InvalidSiteDocument(['/content/props/id: missing']);
            }

            $blocks[] = new GuestBlockData($id, $block->type, $props, $data);
        }

        return $blocks;
    }
}
