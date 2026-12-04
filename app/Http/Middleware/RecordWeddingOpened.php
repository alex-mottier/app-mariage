<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domains\Access\Public\Actions\RecordWeddingOpened as RecordWeddingOpenedAction;
use App\Models\User;
use App\Support\Tenancy\WeddingContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Retient l'ouverture d'un mariage par le compte (ses « récents », tâche 18e). À placer **après** `wedding.context` :
 * le mariage est celui du contexte, et l'accès est déjà vérifié. N'écrit que pour la visite d'une page qui a abouti
 * (GET, 2xx), pas pour un survol (`Purpose: prefetch`) ni un rechargement partiel d'Inertia. Écrit une préférence
 * personnelle de l'appelant, jamais une donnée du mariage ; l'Action borne les écritures à une par minute.
 */
final readonly class RecordWeddingOpened
{
    public function __construct(private WeddingContext $context, private RecordWeddingOpenedAction $record) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $user = $request->user();

        if (
            $user instanceof User
            && $request->isMethod('GET')
            && $response->isSuccessful()
            && $request->headers->get('Purpose') !== 'prefetch'
            && ! $request->headers->has('X-Inertia-Partial-Data')
            && $this->context->has()
        ) {
            ($this->record)($this->context->wedding(), $user);
        }

        return $response;
    }
}
