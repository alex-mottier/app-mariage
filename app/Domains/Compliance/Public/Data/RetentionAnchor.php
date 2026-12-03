<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Public\Data;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Point de départ du délai de conservation.
 */
#[TypeScript]
enum RetentionAnchor: string
{
    case WeddingDate = 'wedding_date';
    case CreatedAt = 'created_at';
    case DeletedAt = 'deleted_at';
}
