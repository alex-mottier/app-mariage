<?php

declare(strict_types=1);

use App\Domains\Core\Internal\Wedding;
use App\Support\Tenancy\InvalidWeddingPath;
use App\Support\Tenancy\MissingWeddingContext;
use App\Support\Tenancy\WeddingContext;
use App\Support\Tenancy\WeddingFiles;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\UnableToWriteFile;
use Tests\Support\S3TestDisk;

/*
 * Fichiers par mariage (S5, S14) : tout chemin est `weddings/{id}/{relatif}` sur le disque S3 (SeaweedFS en local,
 * ADR 006), l'id vient du contexte, sans contexte rien n'est lu ni écrit.
 *
 * Écrit sur le vrai S3 local, **dans le bucket `-test` seulement** (garde-fou de `S3TestDisk` : jamais
 * `app-mariage-local`). Saut sans S3, échec si `S3_REQUIRED=true`. Chaque test nettoie `weddings/{id}/` des mariages
 * qu'il a créés (ids aléatoires).
 */

beforeEach(function (): void {
    $this->s3 = S3TestDisk::config();
    config(['filesystems.wedding_disk' => 's3']);

    $this->a = Wedding::factory()->create();
    $this->b = Wedding::factory()->create();
    $this->context = app(WeddingContext::class);
    $this->files = new WeddingFiles;
    $this->raw = Storage::build([...$this->s3, 'throw' => true]);
});

afterEach(function (): void {
    if (isset($this->raw)) {
        foreach ([$this->a, $this->b] as $wedding) {
            $this->raw->deleteDirectory("weddings/{$wedding->id}");
        }
    }
});

it('stores a file under weddings/{id}/ and reads it back', function (): void {
    $this->context->run($this->a, function (): void {
        expect($this->files->path('invitations/qr.pdf'))->toBe("weddings/{$this->a->id}/invitations/qr.pdf");

        $this->files->put('invitations/qr.pdf', 'pdf bytes');

        expect($this->files->exists('invitations/qr.pdf'))->toBeTrue()
            ->and($this->files->get('invitations/qr.pdf'))->toBe('pdf bytes');
    });

    expect($this->raw->get("weddings/{$this->a->id}/invitations/qr.pdf"))->toBe('pdf bytes');
});

it('keeps two weddings apart under the same relative path', function (): void {
    $this->context->run($this->a, fn () => $this->files->put('logo.png', 'A'));
    $this->context->run($this->b, fn () => $this->files->put('logo.png', 'B'));

    expect($this->context->run($this->a, fn () => $this->files->get('logo.png')))->toBe('A')
        ->and($this->context->run($this->b, fn () => $this->files->get('logo.png')))->toBe('B');

    $this->context->run($this->a, fn () => $this->files->delete('logo.png'));

    expect($this->context->run($this->a, fn () => $this->files->exists('logo.png')))->toBeFalse()
        ->and($this->context->run($this->b, fn () => $this->files->exists('logo.png')))->toBeTrue();
});

it('does not find a file of another wedding, whatever the path says', function (): void {
    $this->context->run($this->b, fn () => $this->files->put('secret.txt', 'B only'));

    $this->context->run($this->a, function (): void {
        // Remonter d'un dossier est refusé ; viser le chemin complet de l'autre mariage ne trouve rien (préfixe ajouté).
        expect(fn () => $this->files->get("../{$this->b->id}/secret.txt"))->toThrow(InvalidWeddingPath::class)
            ->and(fn () => $this->files->exists("../{$this->b->id}/secret.txt"))->toThrow(InvalidWeddingPath::class)
            ->and($this->files->exists("weddings/{$this->b->id}/secret.txt"))->toBeFalse();
    });
});

it('rejects a path that is empty, absolute or climbs out of the wedding folder', function (string $path): void {
    $this->context->run($this->a, fn () => expect(fn () => $this->files->path($path))->toThrow(InvalidWeddingPath::class));
})->with(['', '/etc/passwd', '../x', 'a/../x', 'a/./x', 'a//x', 'a/', "a\0b", 'a\\b', '..']);

it('fails closed without a wedding context, for every operation', function (string $operation): void {
    $files = $this->files;

    expect(fn () => match ($operation) {
        'path' => $files->path('a.txt'),
        'put' => $files->put('a.txt', 'x'),
        'get' => $files->get('a.txt'),
        'exists' => $files->exists('a.txt'),
        'delete' => $files->delete('a.txt'),
        'temporaryUrl' => $files->temporaryUrl('a.txt', now()->addMinute()),
    })->toThrow(MissingWeddingContext::class);
})->with(['path', 'put', 'get', 'exists', 'delete', 'temporaryUrl']);

it('hands out a signed URL for a private file, valid for that file only', function (): void {
    $url = $this->context->run($this->a, function (): string {
        $this->files->put('guests.csv', 'a,b');

        return $this->files->temporaryUrl('guests.csv', now()->addMinute());
    });

    expect($url)->toContain("weddings/{$this->a->id}/guests.csv")->toContain('X-Amz-Signature=');

    $this->assertSame('a,b', Http::get($url)->body());

    // Sans la signature, le bucket privé refuse.
    expect(Http::get(strtok($url, '?'))->status())->toBeIn([401, 403]);
});

it('reports a failed write instead of losing a file silently', function (): void {
    // Mauvaise clé secrète (et non un bucket inconnu : SeaweedFS crée le bucket à la volée).
    config(['filesystems.disks.s3_broken' => [...$this->s3, 'secret' => 'wrong-secret']]);
    config(['filesystems.wedding_disk' => 's3_broken']);

    $this->context->run($this->a, fn () => expect(fn () => (new WeddingFiles)->put('a.txt', 'x'))->toThrow(UnableToWriteFile::class));
});
