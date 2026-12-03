<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use DateTimeInterface;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * Fichiers d'un mariage (S5, S14, S16). Seule porte vers le stockage pour les domaines (`Storage::`, `File::` et
 * `storage_path()` sont interdits dans `app/Domains`, test d'architecture) : tout chemin devient
 * `weddings/{wedding_id}/{chemin relatif}` sur le disque `filesystems.wedding_disk` (`s3` : SeaweedFS en local,
 * ADR 006), l'id vient **du contexte** et jamais d'un argument, et sans contexte chaque méthode lève
 * `MissingWeddingContext` (fail-closed).
 *
 * Le chemin relatif ne peut pas sortir du dossier du mariage (`InvalidWeddingPath`). Le disque est ouvert avec
 * `throw => true` : une écriture ratée lève une exception au lieu de renvoyer `false` et de perdre le fichier en
 * silence. Les fichiers restent privés : on ne sert que des URL signées à durée courte (`temporaryUrl`).
 *
 * L'instance ne retient que le disque, jamais le mariage : voir `WeddingCache`.
 */
final class WeddingFiles
{
    /** Durée de vie maximale d'une URL signée, en secondes (S16 : 24 à 48 h pour les exports). */
    public const int MAX_URL_LIFETIME = 172_800;

    private ?Filesystem $disk = null;

    /** Chemin complet sur le disque : `weddings/{id}/{relatif}`. */
    public function path(string $relative): string
    {
        $segments = explode('/', $relative);

        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..' || str_contains($segment, '\\') || str_contains($segment, "\0")) {
                throw InvalidWeddingPath::for($relative);
            }
        }

        return 'weddings/'.app(WeddingContext::class)->id().'/'.$relative;
    }

    /**
     * @param  string|resource  $contents
     */
    public function put(string $relative, mixed $contents): void
    {
        $this->disk()->put($this->path($relative), $contents);
    }

    public function get(string $relative): ?string
    {
        return $this->disk()->get($this->path($relative));
    }

    public function exists(string $relative): bool
    {
        return $this->disk()->exists($this->path($relative));
    }

    public function delete(string $relative): void
    {
        $this->disk()->delete($this->path($relative));
    }

    /**
     * URL signée d'un fichier privé, à durée courte : 48 h au plus (S16). Seule option permise :
     * `ResponseContentDisposition` en `attachment` (téléchargement) ; un `ResponseContentType: text/html` servirait du
     * HTML depuis l'origine du stockage.
     *
     * @param  array<string, mixed>  $options
     */
    public function temporaryUrl(string $relative, DateTimeInterface $expiration, array $options = []): string
    {
        $path = $this->path($relative);
        $lifetime = $expiration->getTimestamp() - time();

        if ($lifetime < 1 || $lifetime > self::MAX_URL_LIFETIME) {
            throw InvalidTemporaryUrl::lifetime($lifetime);
        }

        foreach ($options as $name => $value) {
            if ($name !== 'ResponseContentDisposition' || ! is_string($value) || ! str_starts_with(strtolower($value), 'attachment')) {
                throw InvalidTemporaryUrl::option((string) $name);
            }
        }

        return $this->disk()->temporaryUrl($path, $expiration, $options);
    }

    private function disk(): Filesystem
    {
        if ($this->disk === null) {
            $name = config()->string('filesystems.wedding_disk');
            $config = config("filesystems.disks.{$name}");

            if (! is_array($config) || ($config['driver'] ?? null) !== 's3') {
                throw InvalidWeddingDisk::notPrivateS3($name, 'its driver is not s3');
            }

            if (($config['visibility'] ?? 'private') !== 'private' || str_contains(strtolower(json_encode($config['options'] ?? []) ?: ''), 'public')) {
                throw InvalidWeddingDisk::notPrivateS3($name, 'it is configured with a public visibility');
            }

            // Un test qui écrit par ce helper ne doit jamais atteindre le bucket de développement.
            $bucket = is_string($config['bucket'] ?? null) ? $config['bucket'] : '';

            if (app()->environment('testing') && ! str_ends_with($bucket, '-test')) {
                throw InvalidWeddingDisk::notTestBucket($bucket);
            }

            $this->disk = Storage::build([...$config, 'throw' => true]);
        }

        return $this->disk;
    }
}
