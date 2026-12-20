<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Public\Actions;

use App\Domains\Compliance\Internal\ConsentText;
use App\Domains\Compliance\Public\Data\ConsentTextData;
use InvalidArgumentException;

/**
 * Publie le texte d'une finalité (44b). Si la dernière version porte déjà exactement ce texte, elle est renvoyée telle
 * quelle (idempotent) ; sinon une **nouvelle** version est créée, l'ancienne n'est jamais touchée.
 */
final readonly class PublishConsentText
{
    public function __invoke(string $purpose, string $body): ConsentTextData
    {
        if (trim($purpose) === '' || trim($body) === '') {
            throw new InvalidArgumentException('A consent text needs a purpose and a body.');
        }

        $hash = hash('sha256', $body);
        $latest = ConsentText::query()->where('purpose', $purpose)->orderByDesc('version')->first();

        if ($latest !== null && $latest->body_hash === $hash) {
            return $this->data($latest);
        }

        $text = new ConsentText;
        $text->forceFill([
            'purpose' => $purpose,
            'version' => ($latest->version ?? 0) + 1,
            'body' => $body,
            'body_hash' => $hash,
            'published_at' => now(),
        ])->save();

        return $this->data($text);
    }

    private function data(ConsentText $text): ConsentTextData
    {
        return new ConsentTextData($text->id, $text->purpose, $text->version, $text->body, $text->published_at->toIso8601String());
    }
}
