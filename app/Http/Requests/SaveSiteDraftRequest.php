<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domains\Site\Public\Actions\SaveSiteDraft;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Enregistrement du brouillon d'une page du site (tâche 39a1). Le corps de la requête EST le document de site (JSON brut) : il
 * n'est jamais décodé en tableau (`{}` deviendrait `[]`), l'Action le valide avec le JSON Schema généré. L'accès est refusé avant,
 * par la route (`can:site.edit`) ; ici on borne seulement la taille avant tout décodage et on exige un corps JSON.
 */
final class SaveSiteDraftRequest extends FormRequest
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
        return [];
    }

    /** @return array<int, \Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! $this->isJson()) {
                $validator->errors()->add('document', 'invalid');
            } elseif (strlen($this->getContent()) > SaveSiteDraft::MAX_BYTES) {
                $validator->errors()->add('document', 'too_large');
            }
        }];
    }

    public function document(): string
    {
        return $this->getContent();
    }
}
