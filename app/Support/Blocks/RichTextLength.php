<?php

declare(strict_types=1);

namespace App\Support\Blocks;

/**
 * Longueur d'un texte riche telle que les mariés la voient : balises retirées, entités décodées (`&amp;` compte 1, `&lt;3`
 * compte 2). Une seule règle, appliquée au texte reçu et au texte assaini : l'échappement fait par l'assainissement
 * ne doit jamais faire dépasser un plafond. Le plafond lui-même reste celui du schéma (`maxLength`).
 */
final class RichTextLength
{
    /** Texte visible : balises retirées d'abord, entités décodées ensuite (un `&lt;b&gt;` écrit par un marié reste du texte). */
    public static function visible(string $html): string
    {
        return html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    public static function length(string $html): int
    {
        return mb_strlen(self::visible($html));
    }
}
