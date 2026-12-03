<?php

declare(strict_types=1);

use App\Domains\Core\Internal\Wedding;
use App\Support\Tenancy\InvalidTemporaryUrl;
use App\Support\Tenancy\InvalidWeddingDisk;
use App\Support\Tenancy\WeddingContext;
use App\Support\Tenancy\WeddingFiles;

/*
 * Garde-fous de `WeddingFiles` qui ne touchent jamais au réseau : le disque est refusé AVANT toute écriture
 * (aucun S3 requis, aucun bucket atteint), et une URL signée est bornée.
 */

beforeEach(function (): void {
    $this->wedding = Wedding::factory()->create();
    $this->context = app(WeddingContext::class);
    $s3 = [
        'driver' => 's3', 'key' => 'k', 'secret' => 's', 'region' => 'us-east-1', 'bucket' => 'some-bucket-test',
        'endpoint' => 'http://127.0.0.1:1', 'use_path_style_endpoint' => true,
    ];
    config(['filesystems.disks.wedding_s3' => $s3, 'filesystems.wedding_disk' => 'wedding_s3']);
    $this->s3 = $s3;
});

it('refuses a disk that is not an S3 disk, before writing anything', function (string $disk): void {
    config(['filesystems.wedding_disk' => $disk]);

    $this->context->run($this->wedding, fn () => expect(fn () => (new WeddingFiles)->put('a.txt', 'x'))
        ->toThrow(InvalidWeddingDisk::class, 'driver is not s3'));
})->with(['public', 'local', 'unknown']);

it('refuses an S3 disk with a public visibility or a public ACL', function (array $override): void {
    config(['filesystems.disks.wedding_s3' => [...$this->s3, ...$override]]);

    $this->context->run($this->wedding, fn () => expect(fn () => (new WeddingFiles)->put('a.txt', 'x'))
        ->toThrow(InvalidWeddingDisk::class, 'public visibility'));
})->with([
    'visibility' => [['visibility' => 'public']],
    'ACL option' => [['options' => ['ACL' => 'public-read']]],
]);

it('refuses a bucket that does not end with -test in the testing environment, so tests never reach the dev bucket', function (): void {
    config(['filesystems.disks.wedding_s3' => [...$this->s3, 'bucket' => 'app-mariage-local']]);

    $this->context->run($this->wedding, fn () => expect(fn () => (new WeddingFiles)->put('a.txt', 'x'))
        ->toThrow(InvalidWeddingDisk::class, 'must end with "-test"'));
});

describe('signed URLs', function (): void {
    it('refuses a lifetime beyond 48 hours, or already over', function (DateTimeInterface $expiration): void {
        $this->context->run($this->wedding, fn () => expect(fn () => (new WeddingFiles)->temporaryUrl('a.txt', $expiration))
            ->toThrow(InvalidTemporaryUrl::class, 'lifetime'));
    })->with([
        'three days' => fn () => now()->addDays(3),
        'a week' => fn () => now()->addWeek(),
        'in the past' => fn () => now()->subMinute(),
    ]);

    it('refuses every option but a download disposition', function (array $options): void {
        $this->context->run($this->wedding, fn () => expect(fn () => (new WeddingFiles)->temporaryUrl('a.txt', now()->addHour(), $options))
            ->toThrow(InvalidTemporaryUrl::class, 'not allowed'));
    })->with([
        'content type' => [['ResponseContentType' => 'text/html']],
        'inline disposition' => [['ResponseContentDisposition' => 'inline']],
        'other option' => [['VersionId' => 'x']],
    ]);

    it('signs a download link within the limits', function (): void {
        $url = $this->context->run($this->wedding, fn () => (new WeddingFiles)->temporaryUrl(
            'a.txt',
            now()->addHours(24),
            ['ResponseContentDisposition' => 'attachment; filename="a.txt"'],
        ));

        expect($url)->toContain("weddings/{$this->wedding->id}/a.txt")->toContain('response-content-disposition=');
    });
});
