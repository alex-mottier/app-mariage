<?php

declare(strict_types=1);

use Aws\S3\MultipartUploader;
use Aws\S3\S3Client;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\S3TestDisk;

/*
 * Contrat du disque `s3` (ADR 006) : Flysystem + AWS SDK contre le vrai stockage S3 de la pile
 * (SeaweedFS en local), puis un jour contre un bucket Infomaniak jetable.
 *
 * Garde-fous (tests/Support/S3TestDisk.php, partagés avec les tests de WeddingFiles) : sautés si le stockage n'est pas
 * configuré ou pas joignable (Herd, poste sans la pile Docker), SAUF si S3_REQUIRED=true (CI, make test) ; ÉCHEC sans
 * rien écrire si AWS_BUCKET ne finit pas par `-test` (jamais de test dans le bucket de développement).
 * Ils écrivent sous un préfixe unique `contract-tests/<uuid>/` et nettoient après eux ;
 * le test de versioning utilise un bucket temporaire à part.
 * S3_REQUIRE_VERSIONING=true : un versioning impossible est un échec et non un saut (posé par make test).
 */

beforeEach(function (): void {
    // Garde-fous communs à tous les tests qui écrivent sur le S3 local : tests/Support/S3TestDisk.php.
    $config = S3TestDisk::config();

    $this->prefix = 'contract-tests/'.Str::uuid()->toString();
    $this->disk = Storage::build([...$config, 'throw' => true]);
});

afterEach(function (): void {
    if (isset($this->disk)) {
        $this->disk->deleteDirectory($this->prefix);
    }
});

/** Client AWS brut, pour ce que Flysystem n'expose pas (multipart explicite, versioning, buckets). */
function s3Client(): S3Client
{
    return Storage::build([...config('filesystems.disks.s3'), 'throw' => true])->getClient();
}

/** Nombre de parts d'un objet d'après son ETag (`<md5>-N`), 1 pour un envoi simple. */
/** Fichier aléatoire écrit par blocs de 1 Mo : jamais toute la taille en mémoire. */
function writeRandomFile(string $path, int $size): void
{
    $handle = fopen($path, 'wb');
    expect($handle)->toBeResource();
    for ($written = 0; $written < $size; $written += 1024 * 1024) {
        fwrite($handle, random_bytes(min(1024 * 1024, $size - $written)));
    }
    fclose($handle);
}

/** Empreinte SHA-256 d'un objet du disque, lue en flux : jamais le contenu entier en mémoire (fichiers de 12 et 17 Mo). */
function storedSha256(Filesystem $disk, string $key): string
{
    $stream = $disk->readStream($key);
    expect($stream)->toBeResource();
    $context = hash_init('sha256');
    hash_update_stream($context, $stream);
    fclose($stream);

    return hash_final($context);
}

function multipartPartCount(string $key): int
{
    $etag = trim((string) s3Client()->headObject([
        'Bucket' => config('filesystems.disks.s3.bucket'),
        'Key' => $key,
    ])['ETag'], '"');

    return preg_match('/-(\d+)$/', $etag, $matches) === 1 ? (int) $matches[1] : 1;
}

/** En-têtes d'une URL présignée, sans Host (le client HTTP le pose lui-même). */
function withoutHostHeader(array $headers): array
{
    return array_filter($headers, fn (string $name): bool => strtolower($name) !== 'host', ARRAY_FILTER_USE_KEY);
}

it('writes, reads, checks existence, copies and deletes in batch', function (): void {
    /** @var Filesystem $disk */
    $disk = $this->disk;

    $disk->put("{$this->prefix}/a.txt", 'hello');

    expect($disk->exists("{$this->prefix}/a.txt"))->toBeTrue()
        ->and($disk->get("{$this->prefix}/a.txt"))->toBe('hello')
        ->and($disk->size("{$this->prefix}/a.txt"))->toBe(5)
        ->and($disk->exists("{$this->prefix}/missing.txt"))->toBeFalse();

    $disk->copy("{$this->prefix}/a.txt", "{$this->prefix}/b.txt");
    $disk->put("{$this->prefix}/c.txt", 'c');

    expect($disk->get("{$this->prefix}/b.txt"))->toBe('hello')
        ->and($disk->allFiles($this->prefix))->toHaveCount(3);

    // DeleteObjects (lot) : Flysystem l'utilise pour un delete() à plusieurs chemins.
    expect($disk->delete(["{$this->prefix}/a.txt", "{$this->prefix}/b.txt", "{$this->prefix}/c.txt"]))->toBeTrue()
        ->and($disk->allFiles($this->prefix))->toBe([]);
});

it('serves a signed GET URL over real HTTP', function (): void {
    $this->disk->put("{$this->prefix}/signed.txt", 'signed content');

    $url = $this->disk->temporaryUrl("{$this->prefix}/signed.txt", now()->addMinutes(5));
    $response = Http::get($url);

    expect($response->status())->toBe(200)
        ->and($response->body())->toBe('signed content');
});

it('rejects a tampered signed GET URL', function (): void {
    $this->disk->put("{$this->prefix}/signed.txt", 'signed content');

    $url = $this->disk->temporaryUrl("{$this->prefix}/signed.txt", now()->addMinutes(5));
    $tampered = preg_replace('/X-Amz-Signature=[0-9a-f]{8}/', 'X-Amz-Signature=00000000', $url);

    expect($tampered)->not->toBe($url)
        ->and(Http::get($tampered)->status())->toBeIn([401, 403]);
});

it('rejects an expired signed GET URL', function (): void {
    $this->disk->put("{$this->prefix}/expiring.txt", 'short lived');

    $url = $this->disk->temporaryUrl("{$this->prefix}/expiring.txt", now()->addSeconds(3));

    // Marge de 3 s : un runner CI lent dépassait la validité d'une seconde avant le premier GET.
    expect(Http::get($url)->status())->toBe(200);

    sleep(5);

    expect(Http::get($url)->status())->toBeIn([401, 403]);
});

it('accepts a signed PUT URL over real HTTP', function (): void {
    ['url' => $url, 'headers' => $headers] = $this->disk->temporaryUploadUrl("{$this->prefix}/uploaded.txt", now()->addMinutes(5));

    $response = Http::withHeaders(withoutHostHeader($headers))->withBody('uploaded by curl', 'text/plain')->put($url);

    expect($response->successful())->toBeTrue()
        ->and($this->disk->get("{$this->prefix}/uploaded.txt"))->toBe('uploaded by curl');
});

it('assembles a multipart upload larger than 5 MB', function (): void {
    $size = 12 * 1024 * 1024;
    $source = tempnam(sys_get_temp_dir(), 's3mp');
    writeRandomFile($source, $size);

    try {
        $key = "{$this->prefix}/multipart.bin";
        $uploader = new MultipartUploader(s3Client(), $source, [
            'bucket' => config('filesystems.disks.s3.bucket'),
            'key' => $key,
            'part_size' => 5 * 1024 * 1024, // 3 parts : 5 + 5 + 2 Mo
        ]);
        $uploader->upload();

        expect($this->disk->size($key))->toBe($size)
            ->and(multipartPartCount($key))->toBeGreaterThanOrEqual(2)
            ->and(storedSha256($this->disk, $key))->toBe(hash_file('sha256', $source));
    } finally {
        @unlink($source);
    }
});

it('streams a file above the Flysystem multipart threshold', function (): void {
    $size = 17 * 1024 * 1024;
    $source = tempnam(sys_get_temp_dir(), 's3big');
    writeRandomFile($source, $size);

    try {
        $stream = fopen($source, 'rb');
        $this->disk->writeStream("{$this->prefix}/big.bin", $stream);
        fclose($stream);

        expect($this->disk->size("{$this->prefix}/big.bin"))->toBe($size)
            ->and(multipartPartCount("{$this->prefix}/big.bin"))->toBeGreaterThanOrEqual(2)
            ->and(storedSha256($this->disk, "{$this->prefix}/big.bin"))->toBe(hash_file('sha256', $source));
    } finally {
        @unlink($source);
    }
});

it('keeps the bucket private for anonymous requests', function (): void {
    $this->disk->put("{$this->prefix}/private.txt", 'secret');

    $endpoint = rtrim((string) config('filesystems.disks.s3.endpoint'), '/');
    $bucket = config('filesystems.disks.s3.bucket');

    expect(Http::get("{$endpoint}/{$bucket}/{$this->prefix}/private.txt")->status())->toBeIn([401, 403])
        ->and(Http::get("{$endpoint}/{$bucket}?list-type=2")->status())->toBeIn([401, 403]);
});

it('answers a CORS preflight for direct browser uploads', function (): void {
    ['url' => $url] = $this->disk->temporaryUploadUrl("{$this->prefix}/cors.txt", now()->addMinutes(5));

    $response = Http::withHeaders([
        'Origin' => 'https://app.mariage.localhost:8443',
        'Access-Control-Request-Method' => 'PUT',
        'Access-Control-Request-Headers' => 'content-type',
    ])->send('OPTIONS', $url);

    expect($response->successful())->toBeTrue()
        ->and($response->header('Access-Control-Allow-Origin'))->not->toBe('');
});

it('versions objects on a temporary bucket when versioning can be enabled', function (): void {
    $client = s3Client();
    $bucket = config('filesystems.disks.s3.bucket').'-ver-'.Str::lower(Str::random(6));

    $client->createBucket(['Bucket' => $bucket]);

    try {
        try {
            $client->putBucketVersioning(['Bucket' => $bucket, 'VersioningConfiguration' => ['Status' => 'Enabled']]);
        } catch (Throwable $exception) {
            $message = 'Versioning cannot be enabled on this storage: '.$exception->getMessage();

            if (filter_var(env('S3_REQUIRE_VERSIONING', false), FILTER_VALIDATE_BOOLEAN)) {
                $this->fail($message);
            }

            $this->markTestSkipped($message);
        }

        $client->putObject(['Bucket' => $bucket, 'Key' => 'v.txt', 'Body' => 'one']);
        $client->putObject(['Bucket' => $bucket, 'Key' => 'v.txt', 'Body' => 'two']);

        $versions = $client->listObjectVersions(['Bucket' => $bucket, 'Prefix' => 'v.txt'])['Versions'] ?? [];
        expect($versions)->toHaveCount(2);

        $client->deleteObject(['Bucket' => $bucket, 'Key' => 'v.txt']); // pose un marqueur de suppression
        $listing = $client->listObjectVersions(['Bucket' => $bucket, 'Prefix' => 'v.txt']);
        expect($listing['DeleteMarkers'] ?? [])->toHaveCount(1);
    } finally {
        $listing = $client->listObjectVersions(['Bucket' => $bucket]);
        $objects = array_map(
            fn (array $item): array => ['Key' => $item['Key'], 'VersionId' => $item['VersionId']],
            [...($listing['Versions'] ?? []), ...($listing['DeleteMarkers'] ?? [])],
        );

        if ($objects !== []) {
            $client->deleteObjects(['Bucket' => $bucket, 'Delete' => ['Objects' => $objects]]);
        }

        $client->deleteBucket(['Bucket' => $bucket]);
    }
});
