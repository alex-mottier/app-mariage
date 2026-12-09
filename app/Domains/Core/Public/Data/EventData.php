<?php

declare(strict_types=1);

namespace App\Domains\Core\Public\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Un événement du mariage (S8 : liste blanche de champs). `startsAt` et `endsAt` : heure du lieu, `Y-m-d\TH:i`, ou `null` ;
 * `mapUrl` : lien OpenStreetMap construit depuis l'adresse (jamais un appel à un service tiers), ou `null` sans lieu.
 */
#[TypeScript]
final class EventData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        public ?string $venue,
        public ?string $address,
        public ?string $startsAt,
        public ?string $endsAt,
        public bool $rsvpEnabled,
        public ?string $mapUrl,
    ) {}
}
