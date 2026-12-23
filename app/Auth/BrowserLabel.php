<?php

declare(strict_types=1);

namespace App\Auth;

/**
 * Libellé approximatif d'un navigateur (« Firefox sur macOS »), pour l'e-mail de nouvelle connexion (23c1). On ne
 * recopie jamais l'en-tête `User-Agent` brut : il est long, contrôlé par le client et inutile au titulaire du compte.
 */
final class BrowserLabel
{
    /** Ordre significatif : Edge et Opera se déclarent aussi Chrome, Chrome se déclare aussi Safari. */
    private const array BROWSERS = ['Edg/' => 'Edge', 'OPR/' => 'Opera', 'Firefox/' => 'Firefox', 'FxiOS/' => 'Firefox', 'CriOS/' => 'Chrome', 'Chrome/' => 'Chrome', 'Safari/' => 'Safari'];

    /** Ordre significatif : Android se déclare aussi Linux, iOS se déclare aussi « like Mac OS X ». */
    private const array SYSTEMS = ['Android' => 'Android', 'iPhone' => 'iOS', 'iPad' => 'iPadOS', 'Windows' => 'Windows', 'Mac OS X' => 'macOS', 'CrOS' => 'ChromeOS', 'Linux' => 'Linux'];

    public static function describe(?string $userAgent): string
    {
        $browser = self::first(self::BROWSERS, $userAgent ?? '');
        if ($browser === null) {
            return __('login_alert.unknown_browser');
        }

        $system = self::first(self::SYSTEMS, $userAgent ?? '');

        return $system === null ? $browser : __('login_alert.browser_on', ['browser' => $browser, 'system' => $system]);
    }

    /**
     * @param  array<string, string>  $needles
     */
    private static function first(array $needles, string $haystack): ?string
    {
        foreach ($needles as $needle => $label) {
            if (str_contains($haystack, $needle)) {
                return $label;
            }
        }

        return null;
    }
}
