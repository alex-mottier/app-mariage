<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Épingler ou désépingler le mariage de l'URL (`/w/{wedding}`, déjà réservé aux membres par `wedding.context`). Aucune
 * donnée n'est lue : le compte est celui de la session, le mariage celui du contexte. Un champ envoyé par le client
 * n'est jamais utilisé (`validated()` est vide).
 */
final class WeddingPinRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() instanceof User;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [];
    }
}
