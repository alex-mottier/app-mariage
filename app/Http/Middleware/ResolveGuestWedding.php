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
 * contrainte de route (`Slug::pattern()`) ; un slug valide sans mariage répond 404. Posé par bootstrap/app.php sur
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

        abort_if($wedding === null, 404);

        $this->context->set($wedding);

        return $next($request);
    }
}
