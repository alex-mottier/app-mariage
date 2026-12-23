<?php

declare(strict_types=1);

namespace App\Support\Blocks;

use stdClass;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Assainit côté serveur, avant l'enregistrement, les champs de texte riche d'un document de site (S4). Les champs sont
 * ceux que le schéma généré marque `x-widget: richtext` ; la liste blanche de balises est fermée et sans attribut, sauf
 * `href` (https ou mailto) sur les liens. Tout le reste (script, style, iframe, gestionnaires `on*`, `javascript:`,
 * commentaires, balises inconnues) est retiré ; le texte reste, échappé.
 */
final readonly class RichTextSanitizer
{
    private HtmlSanitizer $sanitizer;

    /** Balises retirées mais dont le texte est gardé (toute autre balise hors liste blanche disparaît avec son contenu). */
    private const array UNWRAPPED = ['span', 'b', 'i', 'u', 'div', 'font', 'small', 'sub', 'sup', 'code', 'pre', 'blockquote', 'section', 'article', 'center', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6'];

    public function __construct(private BlockSchema $schema)
    {
        $config = (new HtmlSanitizerConfig)
            ->allowElement('p')
            ->allowElement('br')
            ->allowElement('strong')
            ->allowElement('em')
            ->allowElement('ul')
            ->allowElement('ol')
            ->allowElement('li')
            ->allowElement('a', ['href'])
            ->allowLinkSchemes(['https', 'mailto'])
            ->forceHttpsUrls(false)
            ->allowRelativeLinks(false)
            ->allowRelativeMedias(false)
            ->withMaxInputLength(100_000);

        foreach (self::UNWRAPPED as $element) {
            $config = $config->blockElement($element);
        }

        $this->sanitizer = new HtmlSanitizer($config);
    }

    /** Assainit `$html` : jamais de balise ni d'attribut hors liste blanche. */
    public function sanitize(string $html): string
    {
        return $this->sanitizer->sanitizeFor('div', $html);
    }

    /** Remplace, dans le document décodé (objets), chaque champ de texte riche par sa version assainie. */
    public function sanitizeDocument(stdClass $document): void
    {
        $fields = $this->schema->richTextFields();

        foreach (get_object_vars($document) as $puckData) {
            if ($puckData instanceof stdClass && is_array($puckData->content ?? null)) {
                $this->walk($puckData->content, $fields);
            }
        }
    }

    /**
     * @param  array<mixed>  $blocks
     * @param  array<string, list<string>>  $fields
     */
    private function walk(array $blocks, array $fields): void
    {
        foreach ($blocks as $block) {
            if (! $block instanceof stdClass || ! ($block->props ?? null) instanceof stdClass) {
                continue;
            }

            $type = $block->type ?? null;
            $keys = is_string($type) ? ($fields[$type] ?? []) : [];

            foreach (get_object_vars($block->props) as $name => $value) {
                if (in_array($name, SiteLayout::COLUMN_KEYS, true) && is_array($value)) {
                    $this->walk($value, $fields);
                } elseif ($keys !== []) {
                    $block->props->{$name} = $this->clean($value, $keys, $name);
                }
            }
        }
    }

    /**
     * @param  list<string>  $keys
     */
    private function clean(mixed $value, array $keys, string|int $name): mixed
    {
        if (is_string($value)) {
            return in_array($name, $keys, true) ? $this->sanitize($value) : $value;
        }

        if (is_array($value)) {
            foreach ($value as $index => $child) {
                $value[$index] = $this->clean($child, $keys, $index);
            }
        } elseif ($value instanceof stdClass) {
            foreach (get_object_vars($value) as $key => $child) {
                $value->{$key} = $this->clean($child, $keys, $key);
            }
        }

        return $value;
    }
}
