<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domains\Site\Public\Actions\SaveSiteDraft;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Enregistrement du brouillon d'une page du site (tâche 39a1). Le corps de la requête EST le document de site (JSON brut) : l'Action
 * valide le texte brut avec le JSON Schema généré, jamais le tableau décodé (`{}` deviendrait `[]`). Les middlewares globaux de Laravel
 * (`TrimStrings`, `ConvertEmptyStringsToNull`) ont déjà décodé ce corps avant d'arriver ici (m463) : la borne de taille ci-dessous protège
 * l'Action, pas la mémoire du processus (limite de corps devant PHP : m464). L'accès est refusé avant, par la route (`can:site.edit`).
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
