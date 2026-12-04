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
 * ce que le schéma ne dit pas : langue par défaut présente (dans le schéma), identifiants de blocs uniques.
 *
 * Entrée : un document décodé avec `json_decode($json, false)` (objets), pas un tableau associatif. Raison : en
 * tableau PHP, `{}` et `[]` se confondent (`zones: {}` deviendrait `[]` et serait refusé). Colonne JSONB : lire avec
 * `json_decode(..., false)`, ne pas passer par un cast `array`.
 */
final readonly class BlockValidator
{
    private const MAX_ERRORS = 10;

    public function __construct(private BlockSchema $schema) {}

    /** @throws InvalidSiteDocument */
    public function assertValid(mixed $document): void
    {
        $errors = $this->errors($document);

        if ($errors !== []) {
            throw new InvalidSiteDocument($errors);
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
        $validator = new Validator;
        $validator->setMaxErrors(self::MAX_ERRORS);
        $result = $validator->validate($document, $this->schema->document());

        $error = $result->error();

        if ($error !== null) {
            // Chemin de la donnée + mot-clé refusé ; jamais le message d'opis, qui peut citer la valeur reçue.
            $errors = (new ErrorFormatter)->formatFlat(
                $error,
                static fn (ValidationError $error): string => '/'.implode('/', $error->data()->fullPath()).': '.$error->keyword(),
            );

            return $errors === [] ? ['/: invalid'] : array_values(array_unique($errors));
        }

        return $this->duplicateIds($document);
    }

    /** @return list<string> */
    private function duplicateIds(mixed $document): array
    {
        $errors = [];

        foreach ((array) $document as $locale => $puckData) {
            $seen = [];
            $content = is_object($puckData) && is_array($puckData->content ?? null) ? $puckData->content : [];

            foreach ($content as $index => $block) {
                $id = is_object($block) && is_object($block->props ?? null) ? ($block->props->id ?? null) : null;

                if (is_string($id) && isset($seen[$id])) {
                    $errors[] = "/{$locale}/content/{$index}/props/id: duplicate block id";
                }

                $seen[(string) $id] = true;
            }
        }

        return $errors;
    }
}
