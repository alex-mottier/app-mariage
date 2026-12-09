<?php

declare(strict_types=1);

namespace App\Domains\Core\Public\Data;

/**
 * Demande de création ou de modification d'un événement. Valeurs déjà validées par la FormRequest ; les heures sont celles du
 * lieu, au format `Y-m-d\TH:i` (champ `datetime-local`), ou `null` tant qu'elles ne sont pas précisées.
 */
final readonly class EventInput
{
    public function __construct(
        public string $name,
        public ?string $venue = null,
        public ?string $address = null,
        public ?string $startsAt = null,
        public ?string $endsAt = null,
        public bool $rsvpEnabled = true,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toAttributes(): array
    {
        return [
            'name' => $this->name,
            'venue' => $this->venue,
            'address' => $this->address,
            'starts_at' => $this->startsAt,
            'ends_at' => $this->endsAt,
            'rsvp_enabled' => $this->rsvpEnabled,
        ];
    }
}
