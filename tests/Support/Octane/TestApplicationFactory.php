<?php

declare(strict_types=1);

namespace Tests\Support\Octane;

use App\Domains\Core\Internal\Wedding;
use App\Support\Tenancy\WeddingContext;
use Illuminate\Contracts\Auth\Access\Gate as GateContract;
use Illuminate\Foundation\Application;
use Illuminate\Routing\Router;
use Laravel\Octane\ApplicationFactory;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\Support\Tenancy\Note;

/**
 * Fabrique d'application du **vrai** worker Octane de test (OctaneServer). Elle crée l'application comme le fait
 * Octane, puis ajoute ce qu'aucune route réelle ne fournit encore (la tâche 20 apporte les memberships, la tâche 30
 * le site invité) :
 *
 * - l'ability `access-wedding` accordée au seul mariage `demo` (`autre` existe mais reste interdit : refus 404) ;
 * - des routes d'observation sous `/w/{wedding}` (back-office) et sur le sous-domaine invité, avec les mêmes
 *   middlewares que les groupes réels (`wedding.context`, `wedding.guest`), et une route sans mariage.
 *
 * Chaque réponse porte un numéro de série et le pid du worker : deux requêtes avec le même pid et des séries qui se
 * suivent ont été servies par le même worker. Ce compteur est un état statique, **voulu**, côté test seulement
 * (la règle « pas de static » vise `app/`).
 */
final class TestApplicationFactory extends ApplicationFactory
{
    private static int $served = 0;

    public function createApplication(array $initialInstances = []): Application
    {
        $app = parent::createApplication($initialInstances);

        $app->make(GateContract::class)->define('access-wedding', fn (mixed $user, Wedding $wedding): bool => $wedding->slug === 'demo');

        /** @var Router $router */
        $router = $app->make('router');
        $observe = $this->observe(...);

        $router->middleware(['web', 'wedding.context'])
            ->domain(config()->string('hosts.app'))
            ->prefix('w/{wedding}')
            ->group(function () use ($router, $observe): void {
                $router->get('_test/which', fn (Wedding $wedding) => response()->json($observe($wedding)));
                $router->get('_test/stream', fn (Wedding $wedding) => $this->stream());
            });

        // Sans middleware de mariage : ce que voit une route qui n'en pose pas, juste après une autre requête.
        $router->middleware('web')
            ->domain(config()->string('hosts.app'))
            ->get('_test/state', fn () => response()->json($observe(null)));

        $router->middleware(['web', 'wedding.guest'])
            ->domain('{slug}.'.config()->string('hosts.guest_domain'))
            ->where(['slug' => config()->string('hosts.slug_pattern')])
            ->get('_test/which', fn (string $slug) => response()->json($observe(null) + ['host_slug' => $slug]));

        return $app;
    }

    /**
     * @return array<string, mixed>
     */
    private function observe(?Wedding $bound): array
    {
        $context = app(WeddingContext::class);

        return [
            'serial' => ++self::$served,
            'pid' => getmypid(),
            'bound' => $bound?->slug,
            'has_context' => $context->has(),
            'context' => $context->has() ? $context->wedding()->slug : null,
            // Données scopées : celles du mariage du contexte, jamais celles de l'autre.
            'notes' => $context->has() ? Note::query()->orderBy('body')->pluck('body')->all() : null,
        ];
    }

    /**
     * Trois morceaux envoyés à 100 ms d'écart ; chacun relit le mariage du contexte : il doit rester posé pendant
     * tout l'envoi (le `terminate` qui le vide passe après).
     */
    private function stream(): StreamedResponse
    {
        return response()->stream(function (): void {
            foreach (['one', 'two', 'three'] as $part) {
                echo json_encode(['part' => $part, 'context' => app(WeddingContext::class)->wedding()->slug, 'notes' => Note::query()->count()])."\n";
                ob_flush();
                flush();
                usleep(100_000);
            }
        }, 200, ['Content-Type' => 'application/x-ndjson', 'X-Accel-Buffering' => 'no']);
    }
}
