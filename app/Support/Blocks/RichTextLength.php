<?php

declare(strict_types=1);

namespace App\Support\Blocks;

/**
 * Longueur d'un texte riche telle que les mariés la voient. Une seule règle, la même que `visibleLength` côté front
 * (`resources/js/blocks/decode-entities.ts`, cas communs dans `tests/Fixtures/blocks/rich-text-length.json`) :
 *
 * 1. une balise est `<` suivi d'une lettre ou de `/` puis d'une lettre, jusqu'au premier `>` ; elle est retirée.
 *    Tout autre `<` ou `>` (`a < b > c`, `x<y`) est du texte ;
 * 2. les entités `&amp; &lt; &gt; &quot; &apos;` et les références numériques valides sont décodées, en une seule passe
 *    (`&amp;lt;` donne `&lt;`) ; toute autre entité (`&nbsp;`) reste telle quelle, comme dans le texte assaini ;
 * 3. la longueur se compte en points de code.
 *
 * Appliquée au texte reçu et au texte assaini : l'échappement fait par l'assainissement ne doit jamais faire dépasser
 * un plafond. Le plafond lui-même reste celui du schéma (`maxLength`).
 */
final class RichTextLength
{
    private const TAG = '/<\/?[A-Za-z][^>]*>/';

    private const ENTITY = '/&(?:#(\d{1,6})|#x([0-9a-fA-F]{1,6})|(amp|lt|gt|quot|apos));/';

    private const NAMED = ['amp' => '&', 'lt' => '<', 'gt' => '>', 'quot' => '"', 'apos' => "'"];

    public static function visible(string $html): string
    {
        $text = preg_replace(self::TAG, '', $html) ?? $html;

        return preg_replace_callback(self::ENTITY, static function (array $m): string {
            [$entity, $decimal, $hex, $named] = $m;

            if ($named !== null) {
                return self::NAMED[$named];
            }

            $code = $decimal !== null ? (int) $decimal : (int) hexdec((string) $hex);

            return $code > 0 && $code <= 0x10FFFF && ! ($code >= 0xD800 && $code <= 0xDFFF)
                ? (mb_chr($code, 'UTF-8') ?: $entity)
                : $entity;
        }, $text, -1, $count, PREG_UNMATCHED_AS_NULL) ?? $text;
    }

    public static function length(string $html): int
    {
        return mb_strlen(self::visible($html), 'UTF-8');
    }
}
