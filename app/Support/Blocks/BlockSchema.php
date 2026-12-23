<?php

declare(strict_types=1);

namespace App\Support\Blocks;

use JsonException;
use RuntimeException;
use stdClass;

/**
 * JSON Schema du document de site, GÉNÉRÉ depuis les définitions Zod (`pnpm blocks:schemas`) et versionné dans
 * `resources/blocks/`. PHP ne l'écrit jamais : il le lit pour valider et pour savoir quel fournisseur de données
 * alimente quel type de bloc (mot-clé `x-block`).
 */
final readonly class BlockSchema
{
    /** Champs stockés qui ne partent jamais au navigateur. */
    private const array PRIVATE_PROPS = ['enabled', 'audience', 'name'];

    public function __construct(private string $path) {}

    public static function default(): self
    {
        return new self(resource_path('blocks/site-document.schema.json'));
    }

    public function document(): stdClass
    {
        $json = file_get_contents($this->path);

        if ($json === false) {
            throw new RuntimeException("Block schema not found: {$this->path}. Run pnpm blocks:schemas.");
        }

        try {
            $schema = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException("Block schema is not valid JSON: {$this->path}", 0, $exception);
        }

        if (! $schema instanceof stdClass) {
            throw new RuntimeException("Block schema must be an object: {$this->path}");
        }

        return $schema;
    }

    public function version(): int
    {
        $version = $this->document()->{'x-schemaVersion'} ?? null;

        return is_int($version) ? $version : throw new RuntimeException('Block schema has no x-schemaVersion.');
    }

    /**
     * Métadonnées de chaque type de bloc connu, d'après `x-block`. Le schéma est un arbre (sections, colonnes, blocs) et
     * ses définitions réutilisées sont des `$ref` : on parcourt tout le document à la recherche de `x-block`.
     *
     * @return array<string, array{version: int, dataProvider: ?string}>
     */
    public function blocks(): array
    {
        $blocks = [];
        $this->collect($this->document(), $blocks);
        ksort($blocks);

        return $blocks;
    }

    /**
     * Réglages publics de chaque type de bloc (S8) : les champs de la définition du bloc (schéma généré) moins ceux qui ne
     * quittent jamais le serveur (`enabled`, `audience`, `name` : libellé interne de l'éditeur) et les colonnes d'un conteneur,
     * rendues à part. Tout autre champ stocké est ignoré à l'envoi.
     *
     * @return array<string, list<string>>
     */
    public function publicProps(): array
    {
        $document = $this->document();
        $public = [];
        $this->collectProps($document, $document, $public);
        ksort($public);

        return $public;
    }

    /**
     * Noms des champs de texte riche (`x-widget: richtext`) de chaque type de bloc, y compris dans les listes d'objets
     * (ex. les éléments du bloc infos). On ne descend pas dans un autre bloc (colonnes d'un conteneur).
     *
     * @return array<string, list<string>>
     */
    public function richTextFields(): array
    {
        $document = $this->document();
        $fields = [];
        $this->collectRichText($document, $document, $fields);

        return $fields;
    }

    /** @param  array<string, list<string>>  $fields */
    private function collectRichText(mixed $node, stdClass $document, array &$fields): void
    {
        if (is_array($node)) {
            foreach ($node as $child) {
                $this->collectRichText($child, $document, $fields);
            }

            return;
        }

        if (! $node instanceof stdClass) {
            return;
        }

        $meta = $node->{'x-block'} ?? null;

        if ($meta instanceof stdClass && is_string($meta->type ?? null)) {
            $names = [];
            $this->richTextNames($this->resolve($node->properties->props ?? null, $document), $document, $names, 0);
            $fields[$meta->type] = array_keys($names);
        }

        foreach (get_object_vars($node) as $child) {
            $this->collectRichText($child, $document, $fields);
        }
    }

    /** @param  array<string, true>  $names */
    private function richTextNames(mixed $node, stdClass $document, array &$names, int $depth): void
    {
        $node = $this->resolve($node, $document);

        if (! $node instanceof stdClass || $depth > 8 || isset($node->{'x-block'}) && $depth > 0) {
            return;
        }

        foreach (get_object_vars($node->properties ?? new stdClass) as $name => $property) {
            $property = $this->resolve($property, $document);

            if ($property instanceof stdClass && ($property->{'x-widget'} ?? null) === 'richtext') {
                $names[(string) $name] = true;
            } elseif ($property instanceof stdClass && ($property->{'x-widget'} ?? null) !== 'slot') {
                $this->richTextNames($property, $document, $names, $depth + 1);
            }
        }

        $this->richTextNames($node->items ?? null, $document, $names, $depth + 1);
    }

    /** @param  array<string, list<string>>  $public */
    private function collectProps(mixed $node, stdClass $document, array &$public): void
    {
        if (is_array($node)) {
            foreach ($node as $child) {
                $this->collectProps($child, $document, $public);
            }

            return;
        }

        if (! $node instanceof stdClass) {
            return;
        }

        $meta = $node->{'x-block'} ?? null;

        if ($meta instanceof stdClass && is_string($meta->type ?? null)) {
            $props = $this->resolve($node->properties->props ?? null, $document);
            $fields = $props instanceof stdClass && $props->properties instanceof stdClass ? array_map(strval(...), array_keys(get_object_vars($props->properties))) : [];
            $public[$meta->type] = array_values(array_diff($fields, self::PRIVATE_PROPS, SiteLayout::COLUMN_KEYS));
        }

        foreach (get_object_vars($node) as $child) {
            $this->collectProps($child, $document, $public);
        }
    }

    private function resolve(mixed $node, stdClass $document): mixed
    {
        if ($node instanceof stdClass && is_string($node->{'$ref'} ?? null) && str_starts_with($node->{'$ref'}, '#/$defs/')) {
            return $document->{'$defs'}->{substr($node->{'$ref'}, 8)} ?? null;
        }

        return $node;
    }

    /** @param  array<string, array{version: int, dataProvider: ?string}>  $blocks */
    private function collect(mixed $node, array &$blocks): void
    {
        if (is_array($node)) {
            foreach ($node as $child) {
                $this->collect($child, $blocks);
            }

            return;
        }

        if (! $node instanceof stdClass) {
            return;
        }

        $meta = $node->{'x-block'} ?? null;

        if ($meta instanceof stdClass && is_string($meta->type ?? null) && is_int($meta->version ?? null)) {
            $blocks[$meta->type] = [
                'version' => $meta->version,
                'dataProvider' => is_string($meta->dataProvider ?? null) ? $meta->dataProvider : null,
            ];
        }

        foreach (get_object_vars($node) as $child) {
            $this->collect($child, $blocks);
        }
    }
}
