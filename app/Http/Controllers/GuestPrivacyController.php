<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Compliance\Public\Queries\ShowConsentText;
use App\Http\Data\GuestConsentTextData;
use App\Http\Data\GuestPrivacyData;
use App\Http\Data\GuestWeddingData;
use App\Support\Tenancy\WeddingContext;
use Carbon\CarbonImmutable;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Page de confidentialité du site du mariage (44b, C3). Publique, GET sans effet de bord, identique pour tous : elle ne
 * lit ni la session ni le foyer (aucune donnée personnelle), seulement le mariage courant (nom des mariés, responsables du
 * traitement) et les versions en vigueur des textes de consentement.
 */
final readonly class GuestPrivacyController
{
    /** Finalités affichées, dans l'ordre. */
    private const PURPOSES = ['health_allergies', 'health_on_behalf'];

    public function __construct(private WeddingContext $context, private ShowConsentText $show) {}

    public function __invoke(): Response
    {
        $wedding = $this->context->wedding();
        $consents = [];

        foreach (self::PURPOSES as $purpose) {
            $text = ($this->show)($purpose);

            if ($text !== null) {
                $consents[] = new GuestConsentTextData($text->purpose, $text->version, $text->body, CarbonImmutable::parse($text->publishedAt)->toDateString());
            }
        }

        return Inertia::render('privacy', [
            'wedding' => GuestWeddingData::fromWedding($wedding),
            'privacy' => new GuestPrivacyData($consents, route('guest.home', ['slug' => $wedding->slug], false)),
        ]);
    }
}
