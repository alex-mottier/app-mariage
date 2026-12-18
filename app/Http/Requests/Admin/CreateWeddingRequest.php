<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Domains\Core\Public\Data\NewWeddingInput;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Création d'un mariage depuis la console (22b2a). L'accès est refusé avant, par `platform.admin`. Seuls le slug, les
 * prénoms et la date sont lus ; les règles de fond (prénoms, slug réservé ou pris) restent celles de `CreateWedding`.
 */
class CreateWeddingRequest extends FormRequest
{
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
            'slug' => ['required', 'string', 'max:63'],
            'partner_one' => ['required', 'string', 'max:120'],
            'partner_two' => ['required', 'string', 'max:120'],
            'wedding_date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    public function weddingInput(): NewWeddingInput
    {
        $data = $this->safe();

        return new NewWeddingInput(
            $data->string('slug')->toString(),
            $data->string('partner_one')->toString(),
            $data->string('partner_two')->toString(),
            $data->string('wedding_date')->toString() ?: null,
        );
    }
}
