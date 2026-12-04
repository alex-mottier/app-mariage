<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Data\GuestWeddingData;
use App\Support\Tenancy\WeddingContext;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Accueil anonyme du site du mariage (tâche 30). Le mariage vient du contexte posé par `wedding.guest`, jamais du
 * paramètre de route (S5).
 */
final readonly class GuestHomeController
{
    public function __construct(private WeddingContext $context) {}

    public function __invoke(): Response
    {
        return Inertia::render('home', ['wedding' => GuestWeddingData::fromWedding($this->context->wedding())]);
    }
}
