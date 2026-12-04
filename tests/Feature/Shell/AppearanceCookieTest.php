<?php

declare(strict_types=1);

it('falls back to system for any appearance cookie outside the allowlist', function (string $value): void {
    $html = (string) $this->withUnencryptedCookie('appearance', $value)->get('https://'.config('hosts.app').'/')->getContent();

    expect($html)->toContain("const appearance = 'system';")
        ->and($html)->not->toContain('alert(1)');
})->with(["';alert(1);//", '</script><script>alert(1)</script>', 'Dark', '', 'neon']);

it('keeps light and dark', function (string $value): void {
    $html = (string) $this->withUnencryptedCookie('appearance', $value)->get('https://'.config('hosts.app').'/')->getContent();

    expect($html)->toContain("const appearance = '{$value}';");
})->with(['light', 'dark']);
