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
