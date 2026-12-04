<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domains\Core\Internal\Wedding;
use App\Support\Tenancy\WeddingContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Back-office : `/w/{wedding}` désigne le mariage courant par son slug. À placer après `auth` et avant
 * `SubstituteBindings` (priorité déclarée dans bootstrap/app.php).
 *
 * Un slug inconnu et un mariage auquel l'utilisateur n'a pas accès répondent la même chose, 404 : on ne révèle pas
 * l'existence d'un mariage. L'accès passe par l'ability `access-wedding` (AppServiceProvider), accordée par une appartenance du compte
 * au mariage (domaine `Access`) ; les Policies par ressource arrivent avec la tâche 20.
 */
final readonly class ResolveBackOfficeWedding
{
    public function __construct(private WeddingContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $slug = $request->route('wedding');

        $wedding = is_string($slug) ? Wedding::query()->where('slug', $slug)->first() : null;

        abort_if($wedding === null || Gate::denies('access-wedding', $wedding), 404);

        $this->context->set($wedding);

        return $next($request);
    }

    /**
     * Le contexte est lié en `scoped` (Octane le recrée à chaque requête) ; on le vide aussi à la fin de la requête,
     * pour qu'aucun exécuteur qui ne réinitialise pas le conteneur (tests, `serve`) ne le garde.
     */
    public function terminate(Request $request, Response $response): void
    {
        $this->context->clear();
    }
}
