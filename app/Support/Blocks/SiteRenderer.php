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
    public function render(stdClass $document, ?GuestViewer $viewer, SiteLocale $locale = SiteLocale::DEFAULT): array
    {
        $this->validator->assertValid($document);

        $puckData = $document->{$locale->value} ?? $document->{SiteLocale::DEFAULT->value};

        return $this->renderList($puckData->content, $viewer, $this->schema->blocks(), $this->schema->publicProps(), 0);
    }

    /**
     * @param  array<mixed>  $items
     * @param  array<string, array{version: int, dataProvider: ?string}>  $known
     * @param  array<string, list<string>>  $public
     * @return list<GuestBlockData>
     */
    private function renderList(array $items, ?GuestViewer $viewer, array $known, array $public, int $depth): array
    {
        $blocks = [];

        foreach ($items as $block) {
            $rendered = $block instanceof stdClass ? $this->renderBlock($block, $viewer, $known, $public, $depth) : null;

            if ($rendered !== null) {
                $blocks[] = $rendered;
            }
        }

        return $blocks;
    }

    /**
     * Un bloc, ou un conteneur avec ses colonnes. Le filtre (désactivé, audience) passe AVANT tout : un conteneur retiré
     * n'est ni décodé ni parcouru, donc ses enfants ne sont jamais calculés ni sérialisés.
     *
     * @param  array<string, array{version: int, dataProvider: ?string}>  $known
     * @param  array<string, list<string>>  $public
     */
    private function renderBlock(stdClass $block, ?GuestViewer $viewer, array $known, array $public, int $depth): ?GuestBlockData
    {
        /** @var stdClass $raw */
        $raw = $block->props;
        $audience = json_decode((string) json_encode($raw->audience ?? null), true, 64, JSON_THROW_ON_ERROR);

        if (($raw->enabled ?? false) !== true || ! $this->audience->allows(is_array($audience) ? $audience : [], $viewer)) {
            return null;
        }

        $isContainer = SiteLayout::isContainer($raw);

        if ($isContainer && $depth >= SiteLayout::MAX_CONTAINER_DEPTH) {
            throw new InvalidSiteDocument(['/content: nesting too deep']);
        }

        // Les colonnes sont rendues à part ; elles ne font pas partie des props du conteneur.
        $shell = clone $raw;

        foreach (SiteLayout::COLUMN_KEYS as $key) {
            unset($shell->{$key});
        }

        // `name` est un libellé interne de l'éditeur : aucune vue ne le lit, il ne part pas au navigateur (S8).
        unset($shell->enabled, $shell->audience);

        if ($isContainer) {
            unset($shell->name);
        }

        // Liste blanche (S8) : seuls les réglages publics de la définition du bloc partent au navigateur, jamais « tout ce qui est stocké ».
        $allowed = $public[$block->type] ?? throw new InvalidSiteDocument(['/content/type: no public props for "'.$block->type.'"']);

        /** @var array<string, mixed> $stored */
        $stored = json_decode((string) json_encode($shell), true, 64, JSON_THROW_ON_ERROR);
        $props = array_intersect_key($stored, array_flip($allowed));

        $id = $props['id'] ?? null;

        if (! is_string($id)) {
            throw new InvalidSiteDocument(['/content/props/id: missing']);
        }

        $columns = null;

        if ($isContainer) {
            $columns = [];

            for ($position = 0; $position < SiteLayout::usedColumns($raw); $position++) {
                $column = $raw->{SiteLayout::COLUMN_KEYS[$position]} ?? [];
                $columns[] = $this->renderList(is_array($column) ? $column : [], $viewer, $known, $public, $depth + 1);
            }

            return new GuestBlockData($id, $block->type, $props, null, $columns);
        }

        $provider = $known[$block->type]['dataProvider'] ?? null;
        $data = $provider === null ? null : $this->providers->for($provider)->provide($viewer, $props);

        return new GuestBlockData($id, $block->type, $props, $data);
    }
}
