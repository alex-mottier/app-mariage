<?php

declare(strict_types=1);

namespace App\Domains\Guests\Internal;

/**
 * Liste versionnée des robots d'aperçu de liens (S1) reconnus par leur `User-Agent`. Un robot d'aperçu ouvre le lien d'un
 * foyer pour afficher une vignette : ce n'est pas une visite. Les motifs sont des sous-chaînes, sans tenir compte de la
 * casse ; le premier qui correspond donne le nom gardé au journal
 * (Telegram se dit « like TwitterBot » : il passe avant Twitter). iMessage n'a pas d'agent propre : Apple se déclare
 * `facebookexternalhit` / `Twitterbot` (nom `facebook`), ses autres robots sont `Applebot`.
 *
 * Mettre à jour : ajouter un motif ET une chaîne réelle dans `tests/Feature/Domains/Guests/PreviewAgentsTest.php`,
 * puis changer `VERSION`.
 */
final readonly class PreviewAgents
{
    public const string VERSION = '2026-12-09';

    /** @var array<string, string> sous-chaîne en minuscules => nom de l'agent */
    private const array PATTERNS = [
        'whatsapp' => 'whatsapp',
        'facebookexternalhit' => 'facebook',
        'facebot' => 'facebook',
        'slackbot' => 'slack',
        'slack-imgproxy' => 'slack',
        'telegrambot' => 'telegram',
        'twitterbot' => 'twitter',
        'discordbot' => 'discord',
        'linkedinbot' => 'linkedin',
        'skypeuripreview' => 'skype',
        'applebot' => 'apple',
        'viber' => 'viber',
        'googlebot' => 'google',
        'google-inspectiontool' => 'google',
        'bingpreview' => 'bing',
    ];

    /**
     * Nom de l'agent d'aperçu reconnu, ou null (navigateur, `User-Agent` absent ou inconnu).
     */
    public function detect(?string $userAgent): ?string
    {
        if ($userAgent === null || $userAgent === '') {
            return null;
        }

        $haystack = strtolower($userAgent);

        foreach (self::PATTERNS as $needle => $name) {
            if (str_contains($haystack, $needle)) {
                return $name;
            }
        }

        return null;
    }
}
