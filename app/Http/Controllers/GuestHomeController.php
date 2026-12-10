<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Auth\HouseholdGuard;
use App\Domains\Guests\Public\Queries\GreetHousehold;
use App\Http\Data\GuestWeddingData;
use App\Support\Tenancy\WeddingContext;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Accueil du site du mariage (tâches 30 et 31c). Le mariage vient du contexte posé par `wedding.guest`, jamais du
 * paramètre de route (S5). `household` (prénoms du foyer de la session) n'existe que pour un foyer reconnu à cette
 * requête (S3, S8) ; les balises d'aperçu restent génériques (S1, m94) : elles ne lisent jamais la session.
 */
final readonly class GuestHomeController
{
    public function __construct(
        private WeddingContext $context,
        private HouseholdGuard $guard,
        private GreetHousehold $greet,
    ) {}

    public function __invoke(): Response
    {
        $householdId = $this->guard->id();

        return Inertia::render('home', [
            'wedding' => GuestWeddingData::fromWedding($this->context->wedding()),
            'household' => $householdId === null ? null : ($this->greet)($householdId),
        ]);
    }
}
