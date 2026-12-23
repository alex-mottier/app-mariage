<?php

declare(strict_types=1);

namespace App\Support\Blocks;

use JsonException;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Errors\ValidationError;
use Opis\JsonSchema\Validator;
use stdClass;

/**
 * Valide un document de site `{ "fr": DonnéesPuck }` avec le JSON Schema généré (opis/json-schema), puis contrôle
 * ce que le schéma ne dit pas : identifiants de blocs uniques dans l'arbre, colonnes inutilisées vides, profondeur, nombre total de blocs.
 *
 * Entrée : un document décodé avec `json_decode($json, false)` (objets), pas un tableau associatif. Raison : en
 * tableau PHP, `{}` et `[]` se confondent (`zones: {}` deviendrait `[]` et serait refusé). Colonne JSONB : lire avec
 * `json_decode(..., false)`, ne pas passer par un cast `array`.
 */
final readonly class BlockValidator
{
    private const MAX_ERRORS = 10;

    /** Plafond du nombre total de blocs (sections, sous-sections et contenu) d'une page dans une langue : le schéma borne chaque liste, pas leur somme. */
    public const MAX_BLOCKS_PER_PAGE = 300;

    public function __construct(private BlockSchema $schema) {}

    /** @throws InvalidSiteDocument */
    public function assertValid(mixed $document): void
    {
        ['errors' => $errors, 'tooLong' => $tooLong] = $this->check($document);

        if ($errors !== []) {
            throw new InvalidSiteDocument($errors, $tooLong);
        }
    }

    /** @throws InvalidSiteDocument */
    public function assertValidJson(string $json): stdClass
    {
        try {
            $document = json_decode($json, false, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidSiteDocument(['/: not valid JSON']);
        }

        $this->assertValid($document);

        return $document instanceof stdClass ? $document : throw new InvalidSiteDocument(['/: not an object']);
    }

    /** @return list<string> chemin et règle de chaque erreur, jamais la valeur reçue */
    public function errors(mixed $document): array
    {
        return $this->check($document)['errors'];
    }

    /**
     * Erreurs et, à part, le chemin de chaque texte plus long que son plafond (mot-clé `maxLength`) : le contrôleur
     * désigne ces champs sans relire le texte des erreurs (m472).
     *
     * @return array{errors: list<string>, tooLong: list<string>}
     */
    public function check(mixed $document): array
    {
        $validator = new Validator;
        $validator->setMaxErrors(self::MAX_ERRORS);
        $result = $validator->validate($this->withVisibleRichText($document), $this->schema->document());

        $error = $result->error();

        if ($error !== null) {
            $tooLong = [];
            // Chemin de la donnée + mot-clé refusé ; jamais le message d'opis, qui peut citer la valeur reçue.
            $errors = (new ErrorFormatter)->formatFlat(
                $error,
                static function (ValidationError $error) use (&$tooLong): string {
                    $path = '/'.implode('/', $error->data()->fullPath());

                    if ($error->keyword() === 'maxLength') {
                        $tooLong[] = $path;
                    }

                    return $path.': '.$error->keyword();
                },
            );

            return [
                'errors' => $errors === [] ? ['/: invalid'] : array_values(array_unique($errors)),
                'tooLong' => array_values(array_unique($tooLong)),
            ];
        }

        return ['errors' => [...$this->nullByteErrors($document, ''), ...$this->structureErrors($document)], 'tooLong' => []];
    }

    /**
     * Copie du document où chaque champ de texte riche est remplacé par son texte visible : le `maxLength` du schéma
     * compte alors ce que les mariés voient (`&amp;` = 1 caractère), avant comme après assainissement (m398).
     */
    private function withVisibleRichText(mixed $document): mixed
    {
        if (! $document instanceof stdClass) {
            return $document;
        }

        $copy = unserialize(serialize($document));

        if (! $copy instanceof stdClass) {
            return $document;
        }

        $fields = $this->schema->richTextFields();

        foreach (get_object_vars($copy) as $puckData) {
            if ($puckData instanceof stdClass && is_array($puckData->content ?? null)) {
                $this->visibleWalk($puckData->content, $fields);
            }
        }

        return $copy;
    }

    /**
     * @param  array<mixed>  $blocks
     * @param  array<string, list<string>>  $fields
     */
    private function visibleWalk(array $blocks, array $fields): void
    {
        foreach ($blocks as $block) {
            if (! $block instanceof stdClass || ! ($block->props ?? null) instanceof stdClass) {
                continue;
            }

            $type = $block->type ?? null;
            $keys = is_string($type) ? ($fields[$type] ?? []) : [];

            foreach (get_object_vars($block->props) as $name => $value) {
                if (in_array($name, SiteLayout::COLUMN_KEYS, true) && is_array($value)) {
                    $this->visibleWalk($value, $fields);
                } elseif ($keys !== []) {
                    $block->props->{$name} = $this->visible($value, $keys, $name);
                }
            }
        }
    }

    /** @param  list<string>  $keys */
    private function visible(mixed $value, array $keys, string|int $name): mixed
    {
        if (is_string($value)) {
            return in_array($name, $keys, true) ? RichTextLength::visible($value) : $value;
        }

        if (is_array($value)) {
            foreach ($value as $index => $child) {
                $value[$index] = $this->visible($child, $keys, $index);
            }
        } elseif ($value instanceof stdClass) {
            foreach (get_object_vars($value) as $key => $child) {
                $value->{$key} = $this->visible($child, $keys, $key);
            }
        }

        return $value;
    }

    /**
     * `\u0000` dans un texte ou une clé : PostgreSQL le refuse en JSONB, il faut donc un 422 et non un 500.
     *
     * @return list<string>
     */
    private function nullByteErrors(mixed $node, string $path): array
    {
        if (is_string($node)) {
            return str_contains($node, "\0") ? ["{$path}: null byte"] : [];
        }

        $errors = [];

        if (is_array($node) || $node instanceof stdClass) {
            foreach ((array) $node as $key => $child) {
                $childPath = "{$path}/{$key}";

                if (str_contains((string) $key, "\0")) {
                    $errors[] = "{$path}: null byte in key";
                }

                $errors = [...$errors, ...$this->nullByteErrors($child, $childPath)];
            }
        }

        return $errors;
    }

    /**
     * Ce que le schéma ne dit pas : identifiants uniques dans toute l'arborescence d'une langue, contenu seulement dans
     * les colonnes utilisées par la répartition, et profondeur maximale (défense en profondeur : le schéma l'interdit déjà).
     *
     * @return list<string>
     */
    private function structureErrors(mixed $document): array
    {
        $errors = [];

        foreach ((array) $document as $locale => $puckData) {
            $seen = [];
            $content = is_object($puckData) && is_array($puckData->content ?? null) ? $puckData->content : [];

            $this->walk($content, "/{$locale}/content", 0, $seen, $errors);

            if (count($seen) > self::MAX_BLOCKS_PER_PAGE) {
                $errors[] = "/{$locale}/content: too many blocks";
            }
        }

        return $errors;
    }

    /**
     * @param  array<mixed>  $items
     * @param  array<string, true>  $seen
     * @param  list<string>  $errors
     */
    private function walk(array $items, string $path, int $depth, array &$seen, array &$errors): void
    {
        foreach ($items as $index => $block) {
            $props = $block instanceof stdClass && ($block->props ?? null) instanceof stdClass ? $block->props : null;

            if ($props === null) {
                continue;
            }

            $id = $props->id ?? null;

            if (is_string($id) && isset($seen[$id])) {
                $errors[] = "{$path}/{$index}/props/id: duplicate block id";
            }

            $seen[(string) $id] = true;

            if (! SiteLayout::isContainer($props)) {
                continue;
            }

            if ($depth >= SiteLayout::MAX_CONTAINER_DEPTH) {
                $errors[] = "{$path}/{$index}: nesting too deep";

                continue;
            }

            $used = SiteLayout::usedColumns($props);

            foreach (SiteLayout::COLUMN_KEYS as $position => $key) {
                $column = $props->{$key} ?? [];

                if (! is_array($column)) {
                    continue;
                }

                if ($position >= $used && $column !== []) {
                    $errors[] = "{$path}/{$index}/props/{$key}: column not used by the layout";

                    continue;
                }

                $this->walk($column, "{$path}/{$index}/props/{$key}", $depth + 1, $seen, $errors);
            }
        }
    }
}
