<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domains\Core\Public\Data\EventInput;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Création ou modification d'un événement (tâche 27a) : nom, lieu, adresse, heures du lieu et réponses ouvertes ou non. L'accès
 * est refusé avant, par la route (`can:events.manage`). Seuls les champs listés sont lus : `wedding_id` ou tout autre champ
 * envoyé par le client est ignoré. Les heures sont au format du champ `datetime-local` ; la fin ne précède pas le début.
 */
final class SaveEventRequest extends FormRequest
{
    private const string WALL_TIME = 'Y-m-d\TH:i';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'venue' => ['nullable', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'starts_at' => ['nullable', 'date_format:'.self::WALL_TIME],
            'ends_at' => ['nullable', 'date_format:'.self::WALL_TIME, 'after_or_equal:starts_at'],
            'rsvp_enabled' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nom',
            'venue' => 'lieu',
            'address' => 'adresse',
            'starts_at' => 'début',
            'ends_at' => 'fin',
            'rsvp_enabled' => 'réponses',
        ];
    }

    public function toInput(): EventInput
    {
        /** @var array{name: string, venue?: string|null, address?: string|null, starts_at?: string|null, ends_at?: string|null, rsvp_enabled: bool} $data */
        $data = $this->validated();

        return new EventInput(
            $data['name'],
            $this->text($data['venue'] ?? null),
            $this->text($data['address'] ?? null),
            $data['starts_at'] ?? null,
            $data['ends_at'] ?? null,
            $data['rsvp_enabled'],
        );
    }

    private function text(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
