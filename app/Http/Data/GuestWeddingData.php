<?php

declare(strict_types=1);

namespace App\Http\Data;

use App\Domains\Core\Internal\Wedding;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Ce que le site du mariage dit du mariage à un visiteur anonyme (S1, S8) : les prénoms des mariés, rien d'autre. Ni
 * date, ni lieu, ni slug (déjà dans l'URL).
 */
#[TypeScript]
final class GuestWeddingData extends Data
{
    public function __construct(
        public ?string $partnerOne,
        public ?string $partnerTwo,
    ) {}

    public static function fromWedding(Wedding $wedding): self
    {
        return new self($wedding->partner_one, $wedding->partner_two);
    }
}
