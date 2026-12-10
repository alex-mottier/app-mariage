<?php

declare(strict_types=1);

namespace App\Support\Crypto;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Encryption\Encrypter;

/**
 * Chiffreur des données de santé (S12, S13) : une clé dédiée (`HEALTH_KEY`), jamais celle de l'application.
 *
 * Chiffre toujours avec la clé courante ; déchiffre avec la clé courante puis avec `HEALTH_PREVIOUS_KEYS` (rotation).
 * Sans état de requête : reconstruit depuis la configuration, sûr en mode worker.
 */
final readonly class HealthEncrypter
{
    private Encrypter $current;

    private Encrypter $withPrevious;

    /**
     * @param  list<string>  $previousKeys
     */
    public function __construct(
        #[\SensitiveParameter] string $key,
        #[\SensitiveParameter] array $previousKeys,
        string $cipher,
        #[\SensitiveParameter] string $appKey,
    ) {
        $raw = self::parse($key, $cipher, 'HEALTH_KEY');

        if ($appKey !== '' && hash_equals(self::decodeKey($appKey), $raw)) {
            throw new HealthKeyException('HEALTH_KEY must differ from APP_KEY (S13).');
        }

        $previous = array_map(fn (#[\SensitiveParameter] string $old): string => self::parse($old, $cipher, 'HEALTH_PREVIOUS_KEYS'), $previousKeys);

        $this->current = new Encrypter($raw, $cipher);
        $this->withPrevious = (new Encrypter($raw, $cipher))->previousKeys($previous);
    }

    public static function fromConfig(): self
    {
        $key = config('health.key');

        if (! is_string($key) || $key === '') {
            throw new HealthKeyException('HEALTH_KEY is not set: the health data key is required and distinct from APP_KEY.');
        }

        $previous = config('health.previous_keys');
        $cipher = config('health.cipher');
        $appKey = config('app.key');

        return new self(
            $key,
            is_array($previous) ? array_values(array_filter($previous, is_string(...))) : [],
            is_string($cipher) ? $cipher : 'AES-256-CBC',
            is_string($appKey) ? $appKey : '',
        );
    }

    public function encrypt(#[\SensitiveParameter] string $value): string
    {
        return $this->current->encryptString($value);
    }

    /**
     * @throws DecryptException si ni la clé courante ni une ancienne clé ne déchiffrent.
     */
    public function decrypt(#[\SensitiveParameter] string $payload): string
    {
        return $this->withPrevious->decryptString($payload);
    }

    /**
     * Vrai si la valeur ne se déchiffre pas avec la clé courante (elle dépend d'une ancienne clé).
     */
    public function usesPreviousKey(#[\SensitiveParameter] string $payload): bool
    {
        try {
            $this->current->decryptString($payload);

            return false;
        } catch (DecryptException) {
            return true;
        }
    }

    /**
     * Réécrit la valeur avec la clé courante.
     */
    public function reencrypt(#[\SensitiveParameter] string $payload): string
    {
        return $this->encrypt($this->decrypt($payload));
    }

    private static function parse(#[\SensitiveParameter] string $key, string $cipher, string $name): string
    {
        $raw = self::decodeKey($key);

        if (! Encrypter::supported($raw, $cipher)) {
            throw new HealthKeyException("{$name} is not a valid key for {$cipher}: expected 'base64:' followed by 32 random bytes.");
        }

        return $raw;
    }

    private static function decodeKey(#[\SensitiveParameter] string $key): string
    {
        return str_starts_with($key, 'base64:') ? (string) base64_decode(substr($key, 7), true) : $key;
    }
}
