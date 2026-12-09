<?php

declare(strict_types=1);

use App\Domains\Guests\Internal\PreviewAgents;

/*
 * Tâche 28b (S1) : liste versionnée des robots d'aperçu, testée sur des chaînes User-Agent réelles.
 */

it('recognises real preview robot user agents', function (string $userAgent, string $name): void {
    expect((new PreviewAgents)->detect($userAgent))->toBe($name);
})->with([
    'whatsapp android' => ['WhatsApp/2.23.20.0 A', 'whatsapp'],
    'whatsapp ios' => ['WhatsApp/2.23.20.76 i', 'whatsapp'],
    'whatsapp web' => ['WhatsApp/2.2412.54 N', 'whatsapp'],
    'facebook' => ['facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)', 'facebook'],
    'imessage (spoofs facebook)' => ['facebookexternalhit/1.1 Facebot Twitterbot/1.0', 'facebook'],
    'applebot' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/13.1.2 Safari/605.1.15 (Applebot/0.1; +http://www.apple.com/go/applebot)', 'apple'],
    'slack link expanding' => ['Slackbot-LinkExpanding 1.0 (+https://api.slack.com/robots)', 'slack'],
    'slack' => ['Slackbot 1.0 (+https://api.slack.com/robots)', 'slack'],
    'telegram' => ['TelegramBot (like TwitterBot)', 'telegram'],
    'twitter' => ['Twitterbot/1.0', 'twitter'],
    'discord' => ['Mozilla/5.0 (compatible; Discordbot/2.0; +https://discordapp.com)', 'discord'],
    'linkedin' => ['LinkedInBot/1.0 (compatible; Mozilla/5.0; Apache-HttpClient +http://www.linkedin.com)', 'linkedin'],
    'skype' => ['Mozilla/5.0 (Windows NT 6.1; WOW64) SkypeUriPreview Preview/0.5 skype-url-preview@microsoft.com', 'skype'],
    'google' => ['Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)', 'google'],
]);

it('does not flag real browsers or missing user agents', function (?string $userAgent): void {
    expect((new PreviewAgents)->detect($userAgent))->toBeNull();
})->with([
    'safari ios' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 17_4 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.4 Mobile/15E148 Safari/604.1'],
    'chrome android' => ['Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Mobile Safari/537.36'],
    'firefox' => ['Mozilla/5.0 (X11; Linux x86_64; rv:125.0) Gecko/20100101 Firefox/125.0'],
    'empty' => [''],
    'null' => [null],
]);

it('exposes a version for the list', function (): void {
    expect(PreviewAgents::VERSION)->toMatch('/^\d{4}-\d{2}-\d{2}$/');
});
