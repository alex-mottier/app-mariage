<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Internal;

use BackedEnum;

/**
 * Retire de `meta` toute donnée de santé avant l'écriture (S12). Liste de clés interdites, comparée sur la clé
 * **normalisée** (minuscules, sans accent, sans séparateur) et par fragment : `Allergies`, `dietary_restrictions`,
 * `régime` ou `healthNotes` sont tous retirés, à toute profondeur. Seuls les scalaires et tableaux sont gardés ; la
 * taille est bornée. Un contenu de santé donné sous une clé anodine n'est pas détectable : l'appelant ne met jamais
 * de texte libre dans `meta`.
 */
final class AuditMetaSanitizer
{
    /** Fragments de clé normalisée (voir la classe). */
    public const array FORBIDDEN_FRAGMENTS = [
        'allerg', 'diet', 'regime', 'health', 'sante', 'medic', 'intoler', 'celiac', 'coeliac', 'gluten', 'vegan', 'vegetar',
        'halal', 'casher', 'kosher', 'pathologi', 'disease', 'maladie', 'handicap', 'disabilit',
    ];

    public const int MAX_BYTES = 4096;

    private const int MAX_DEPTH = 4;

    /**
     * @param  array<string, mixed>  $meta
     * @return array<array-key, mixed>
     */
    public function sanitize(array $meta): array
    {
        $clean = $this->clean($meta, 0);

        // Trop gros : on garde une trace de l'événement, pas du contenu.
        return strlen(json_encode($clean, JSON_THROW_ON_ERROR)) > self::MAX_BYTES ? ['truncated' => true] : $clean;
    }

    public static function isForbidden(string $key): bool
    {
        $converted = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $key);
        $normalized = strtolower((string) preg_replace('/[^a-z0-9]/i', '', $converted === false ? $key : $converted));

        foreach (self::FORBIDDEN_FRAGMENTS as $fragment) {
            if (str_contains($normalized, $fragment)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    private function clean(array $data, int $depth): array
    {
        if ($depth >= self::MAX_DEPTH) {
            return [];
        }

        $clean = [];

        foreach ($data as $key => $value) {
            if (is_string($key) && self::isForbidden($key)) {
                continue;
            }

            if (is_array($value)) {
                $clean[$key] = $this->clean($value, $depth + 1);
            } elseif (is_scalar($value) || $value === null) {
                $clean[$key] = $value;
            } elseif ($value instanceof BackedEnum) {
                $clean[$key] = $value->value;
            }
        }

        return $clean;
    }
}
