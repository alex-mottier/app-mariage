<?php

declare(strict_types=1);

namespace App\Http\View;

use App\Support\Tenancy\WeddingContext;
use Illuminate\View\View;

/**
 * Balises d'aperçu (Open Graph) du site du mariage (S1) : génériques, avec les seuls prénoms des mariés. Jamais la date,
 * le lieu, le nom d'un foyer ni une image : un robot de messagerie lit ces balises sans que personne ait cliqué.
 * Le mariage vient du contexte (`wedding.guest`) ; la langue de rendu vient d'une liste fermée, jamais de la requête.
 */
final readonly class GuestHeadComposer
{
    /** Langues du site du mariage (liste fermée, `fr` obligatoire ; même liste que `LOCALES` côté blocs). */
    private const LOCALES = ['fr', 'en', 'de', 'it'];

    private const DEFAULT_LOCALE = 'fr';

    public function __construct(private WeddingContext $context) {}

    public function compose(View $view): void
    {
        $locale = app()->getLocale();
        $names = $this->context->has()
            ? array_filter([$this->context->wedding()->partner_one, $this->context->wedding()->partner_two], fn (?string $name): bool => $name !== null && trim($name) !== '')
            : [];

        $view->with([
            'ogTitle' => $names === [] ? __('guest.preview.title') : implode(' & ', $names),
            'ogDescription' => __('guest.preview.description'),
            'ogLocale' => in_array($locale, self::LOCALES, true) ? $locale : self::DEFAULT_LOCALE,
        ]);
    }
}
