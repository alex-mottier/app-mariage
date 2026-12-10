<?php

declare(strict_types=1);

namespace App\Console\Local;

use App\Domains\Access\Public\Actions\IssueInvitationLink;
use App\Domains\Access\Public\Queries\RevealInvitationLink;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Wedding;
use App\Models\User;
use App\Support\Tenancy\WeddingContext;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Outil de développement : affiche l'adresse d'invitation d'un foyer de démonstration (`make seed`), pour ouvrir à la main
 * l'accueil personnalisé du site du mariage (tâche 31c). Le jeton est une donnée sensible (S2) : la commande n'est
 * enregistrée qu'en environnement `local` (AppServiceProvider), se refuse ailleurs, et ne touche qu'un foyer du mariage
 * donné par son slug. Le lien est créé s'il manque (idempotent).
 */
#[Signature('demo:invitation {slug=demo : slug du mariage de démonstration} {--household=Famille Martin : nom du foyer}')]
final class DemoInvitationUrl extends Command
{
    protected $description = 'Affiche l’adresse d’invitation d’un foyer de démonstration (local uniquement)';

    public function handle(WeddingContext $context, IssueInvitationLink $issue, RevealInvitationLink $reveal): int
    {
        if (! app()->environment('local')) {
            $this->components->error('Commande réservée à l’environnement local : aucun jeton n’est affiché ailleurs.');

            return self::FAILURE;
        }

        $slug = (string) $this->argument('slug');
        $wedding = Wedding::query()->where('slug', $slug)->first();
        $actor = User::query()->where('email', 'test@example.com')->first();

        if ($wedding === null || $actor === null) {
            $this->components->error('Mariage ou compte de démonstration introuvable : lancer make seed.');

            return self::FAILURE;
        }

        $url = $context->run($wedding, function () use ($issue, $reveal, $actor): ?string {
            $household = Household::query()->where('name', (string) $this->option('household'))->first();

            if ($household === null) {
                return null;
            }

            $issue($actor, $household->id);

            return $reveal($household->id);
        });

        if ($url === null) {
            $this->components->error('Foyer de démonstration introuvable : lancer make seed, ou donner --household.');

            return self::FAILURE;
        }

        $this->line($url);

        return self::SUCCESS;
    }
}
