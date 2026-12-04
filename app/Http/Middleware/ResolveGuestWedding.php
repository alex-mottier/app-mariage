<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domains\Core\Internal\Wedding;
use App\Support\Tenancy\WeddingContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Site invité : le sous-domaine `{slug}` désigne le mariage courant (ADR 003). Le slug a déjà été filtré par la
 * contrainte de route (`Slug::pattern()`) ; un slug valide sans mariage, ou dont le mariage n'est pas publié, répond 404. Posé par bootstrap/app.php sur
 * tout le groupe invité, donc aucune route invité ne peut oublier de résoudre le contexte (S5).
 *
 * Doit s'exécuter avant `SubstituteBindings` (priorité déclarée dans bootstrap/app.php) : un paramètre de route lié à
 * un modèle `BelongsToWedding` est résolu pendant cette étape et a besoin du contexte.
 */
final readonly class ResolveGuestWedding
{
    public function __construct(private WeddingContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $slug = $request->route('slug');

        $wedding = is_string($slug) ? Wedding::query()->where('slug', $slug)->first() : null;

        // Un mariage non publié répond exactement comme un slug inconnu : même requête, même 404 (S3, pas d'oracle
        // d'existence). Aucune branche ne fait de travail en plus pour l'un ou l'autre cas.
        abort_if($wedding === null || ! $wedding->isPublished(), 404);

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
