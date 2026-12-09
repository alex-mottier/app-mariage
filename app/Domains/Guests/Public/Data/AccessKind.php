<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

/**
 * Nature d'une entrée du journal des accès d'un foyer (tâche 28b) : vraie visite (`Opened`), aperçu fabriqué par le
 * robot d'une messagerie (`Preview`, ne compte pas comme une visite, S1) ou réponse envoyée (`Answered`).
 */
enum AccessKind: string
{
    case Opened = 'opened';
    case Preview = 'preview';
    case Answered = 'answered';
}
