<?php

declare(strict_types=1);

use App\Domains\Access\Internal\InvitationLink;
use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Public\Actions\IssueInvitationLink;
use App\Domains\Access\Public\Actions\RevokeInvitationLink;
use App\Domains\Access\Public\Queries\ListActiveInvitationUrls;
use App\Domains\Access\Public\Queries\RevealInvitationLink;
use App\Domains\Compliance\Internal\AuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Wedding;
use App\Domains\Export\Internal\GenerateQrPdf;
use App\Domains\Export\Internal\QrPdfExport;
use App\Domains\Export\Internal\QrPdfRenderer;
use App\Domains\Export\Public\Actions\DownloadQrPdf;
use App\Domains\Export\Public\Actions\RequestQrPdf;
use App\Domains\Export\Public\Data\QrPdfStatus;
use App\Domains\Export\Public\Exceptions\QrPdfRefused;
use App\Domains\Export\Public\Queries\ShowQrPdf;
use App\Http\Middleware\HandleInertiaRequests;
use App\Support\Tenancy\MissingWeddingContext;
use App\Support\Tenancy\WeddingContext;
use App\Support\Tenancy\WeddingFiles;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Pdf\PdfQrDecoder;
use Tests\Support\S3TestDisk;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 29 : PDF des QR des foyers. Un QR par foyer qui a un lien actif, à l'adresse du site du mariage (décodé en test) ;
 * généré par un job qui porte le mariage (S6) ; stocké sur le disque privé du mariage, téléchargé par une route authentifiée
 * sous `wedding.export`, audité, refusé après 48 h (S16) ; aucun jeton hors du PDF (S2) ; isolation A/B (S5).
 *
 * Écrit sur le vrai S3 local, dans le bucket `-test` seulement (`S3TestDisk`).
 */

function exportUrl(string $slug, string $suffix = ''): string
{
    return 'https://'.config('hosts.app').'/w/'.$slug.'/guests/qr-pdf'.$suffix;
}

/**
 * Les modules d'un QR de l'adresse donnée, tels que n'importe quel téléphone les attend : une chaîne de 0 et 1 par ligne.
 *
 * @return list<string>
 */
function qrGrid(string $url): array
{
    $matrix = Encoder::encode($url, ErrorCorrectionLevel::M(), 'UTF-8')->getMatrix();
    $rows = [];

    for ($y = 0; $y < $matrix->getHeight(); $y++) {
        $rows[] = implode('', array_map(fn (int $x): string => (string) $matrix->get($x, $y), range(0, $matrix->getWidth() - 1)));
    }

    return $rows;
}

beforeEach(function (): void {
    $this->withoutVite();
    $this->s3 = S3TestDisk::config();
    config(['filesystems.wedding_disk' => 's3', 'app.url' => 'https://app.mariage.localhost:8443']);

    $this->ab = TenantAB::fresh();
    $this->ab->seed(fn (string $label) => Household::factory()->create(['name' => $label]));
    $this->ab->actAsA();
    $this->user = Membership::factory()->create()->user;
    $this->martin = Household::factory()->create(['name' => 'Famille Martin']);
    $this->durand = Household::factory()->create(['name' => 'Famille Durand']);
    $this->lonely = Household::factory()->create(['name' => 'Sans lien']);
    app(IssueInvitationLink::class)($this->user, $this->martin->id);
    app(IssueInvitationLink::class)($this->user, $this->durand->id);
    $this->urls = [
        'martin' => app(RevealInvitationLink::class)($this->martin->id),
        'durand' => app(RevealInvitationLink::class)($this->durand->id),
    ];
    $this->raw = Storage::build([...$this->s3, 'throw' => true]);
    $this->weddingIds = array_map(fn (Wedding $wedding): string => $wedding->id, [$this->ab->a, $this->ab->b]);
});

afterEach(function (): void {
    if (isset($this->raw)) {
        foreach ($this->weddingIds as $id) {
            $this->raw->deleteDirectory("weddings/{$id}");
        }
    }
});

describe('generation', function (): void {
    it('queues a job that carries the wedding and no link', function (): void {
        Queue::fake();

        $data = app(RequestQrPdf::class)($this->user);

        expect($data->status)->toBe(QrPdfStatus::Queued);
        Queue::assertPushed(GenerateQrPdf::class, function (GenerateQrPdf $job): bool {
            $payload = serialize($job);

            return $job->exportId !== ''
                && ! str_contains($payload, 'invitation')
                && ! str_contains($payload, '/i/');
        });
    });

    it('does not queue a second job while a request is in progress', function (): void {
        Queue::fake();

        $first = app(RequestQrPdf::class)($this->user);
        $second = app(RequestQrPdf::class)($this->user);

        expect($second->id)->toBe($first->id);
        Queue::assertPushed(GenerateQrPdf::class, 1);
    });

    it('writes one QR per household with an active link, decoding to the guest site address', function (): void {
        app(RequestQrPdf::class)($this->user);

        $state = app(ShowQrPdf::class)();
        $export = QrPdfExport::query()->findOrFail($state?->id);
        $pdf = app(WeddingFiles::class)->get($export->relativePath());

        expect($state?->status)->toBe(QrPdfStatus::Ready)
            ->and($state?->households)->toBe(2)
            ->and($state?->skipped)->toBe(2) // « Sans lien » et le foyer semé par TenantAB
            ->and($pdf)->toStartWith('%PDF-')
            ->and(PdfQrDecoder::moduleGrids((string) $pdf))->toBe([qrGrid($this->urls['durand']), qrGrid($this->urls['martin'])])
            ->and($this->urls['martin'])->toStartWith('https://alpha.'.config('hosts.guest_domain').':8443/i/')
            ->and($this->raw->exists("weddings/{$this->ab->a->id}/{$export->relativePath()}"))->toBeTrue();
    });

    it('paginates past twelve cards and keeps every QR readable', function (): void {
        foreach (range(1, 13) as $number) {
            $household = Household::factory()->create(['name' => sprintf('Foyer %02d', $number)]);
            app(IssueInvitationLink::class)($this->user, $household->id);
        }

        app(RequestQrPdf::class)($this->user);
        $export = QrPdfExport::query()->findOrFail(app(ShowQrPdf::class)()?->id);
        $grids = PdfQrDecoder::moduleGrids((string) app(WeddingFiles::class)->get($export->relativePath()));
        $expected = array_map(fn ($link): array => qrGrid($link->url), app(ListActiveInvitationUrls::class)());

        expect($grids)->toHaveCount(15)
            ->and(count(array_unique(array_map('implode', $grids))))->toBe(15)
            ->and(array_map('implode', $grids))->toEqualCanonicalizing(array_map('implode', $expected));
    });

    it('never creates a link for a household that has none', function (): void {
        app(RequestQrPdf::class)($this->user);

        expect(InvitationLink::query()->where('household_id', $this->lonely->id)->exists())->toBeFalse()
            ->and(InvitationLink::query()->count())->toBe(2);
    });

    it('leaves a revoked household out of the PDF', function (): void {
        app(RevokeInvitationLink::class)($this->user, $this->martin->id);

        app(RequestQrPdf::class)($this->user);
        $export = QrPdfExport::query()->findOrFail(app(ShowQrPdf::class)()?->id);

        expect(PdfQrDecoder::moduleGrids((string) app(WeddingFiles::class)->get($export->relativePath())))->toBe([qrGrid($this->urls['durand'])]);
    });

    it('refuses a request when no household has an active link, and queues nothing', function (): void {
        Queue::fake();
        app(RevokeInvitationLink::class)($this->user, $this->martin->id);
        app(RevokeInvitationLink::class)($this->user, $this->durand->id);

        expect(fn () => app(RequestQrPdf::class)($this->user))->toThrow(QrPdfRefused::class)
            ->and(QrPdfExport::query()->count())->toBe(0);
        Queue::assertNothingPushed();
    });

    it('removes the previous PDF when a new one is requested', function (): void {
        app(RequestQrPdf::class)($this->user);
        $first = QrPdfExport::query()->findOrFail(app(ShowQrPdf::class)()?->id);
        $path = "weddings/{$this->ab->a->id}/{$first->relativePath()}";

        $this->travel(1)->minutes();
        app(RequestQrPdf::class)($this->user);

        expect($this->raw->exists($path))->toBeFalse()
            ->and(QrPdfExport::query()->count())->toBe(2)
            ->and(app(ShowQrPdf::class)()?->id)->not->toBe($first->id);
    });

    /**
     * @return list<string> les chemins des PDF porteurs de liens du mariage A encore présents dans le stockage
     */
    function qrPdfFilesOfA(): array
    {
        return array_values(array_filter(
            test()->raw->files('weddings/'.test()->ab->a->id.'/exports'),
            fn (string $path): bool => str_ends_with($path, '.pdf'),
        ));
    }

    function readyQrPdfs(): int
    {
        return QrPdfExport::query()->get()->filter(fn (QrPdfExport $export): bool => $export->visibleStatus() === QrPdfStatus::Ready)->count();
    }

    it('fails a request stuck in the queue for over 10 minutes before queuing a new one, and keeps one ready PDF', function (): void {
        Queue::fake();
        $stuck = app(RequestQrPdf::class)($this->user);

        $this->travel(11)->minutes();
        $fresh = app(RequestQrPdf::class)($this->user);

        expect($fresh->id)->not->toBe($stuck->id)
            ->and(QrPdfExport::query()->findOrFail($stuck->id)->status)->toBe(QrPdfStatus::Failed);

        // Le worker revient : les deux jobs partent, dans l'ordre de la file.
        app()->call([new GenerateQrPdf($stuck->id), 'handle']);
        app()->call([new GenerateQrPdf($fresh->id), 'handle']);

        expect(readyQrPdfs())->toBe(1)
            ->and(app(ShowQrPdf::class)()?->id)->toBe($fresh->id)
            ->and(qrPdfFilesOfA())->toBe(["weddings/{$this->ab->a->id}/exports/qr-pdf-{$fresh->id}.pdf"]);
    });

    it('leaves one ready PDF and one file when two requests were created at once', function (): void {
        Queue::fake();
        $ids = [];

        foreach ([1, 2] as $_) {
            $export = new QrPdfExport;
            $export->forceFill(['requested_by' => $this->user->id, 'status' => QrPdfStatus::Queued, 'households' => 0, 'skipped' => 0])->save();
            $ids[] = $export->id;
        }

        foreach ($ids as $id) {
            app()->call([new GenerateQrPdf($id), 'handle']);
        }

        expect(readyQrPdfs())->toBe(1)
            ->and(qrPdfFilesOfA())->toHaveCount(1);
    });

    it('writes nothing when its request was failed as stale while the job was running', function (): void {
        Queue::fake();
        $data = app(RequestQrPdf::class)($this->user);
        QrPdfExport::query()->whereKey($data->id)->update(['status' => QrPdfStatus::Failed->value]);

        app()->call([new GenerateQrPdf($data->id), 'handle']);

        expect(readyQrPdfs())->toBe(0)
            ->and(qrPdfFilesOfA())->toBe([]);
    });

    it('deletes the written file when the job fails', function (): void {
        Queue::fake();
        $data = app(RequestQrPdf::class)($this->user);
        $export = QrPdfExport::query()->findOrFail($data->id);
        $this->raw->put("weddings/{$this->ab->a->id}/{$export->relativePath()}", '%PDF-leftover');

        (new GenerateQrPdf($data->id))->failed(new RuntimeException('boom'));

        expect(qrPdfFilesOfA())->toBe([])
            ->and(QrPdfExport::query()->findOrFail($data->id)->status)->toBe(QrPdfStatus::Failed);
    });

    it('marks the request failed when the job fails', function (): void {
        Queue::fake();
        $data = app(RequestQrPdf::class)($this->user);

        (new GenerateQrPdf($data->id))->failed(new RuntimeException('boom'));

        expect(app(ShowQrPdf::class)()?->status)->toBe(QrPdfStatus::Failed);
    });

    it('refuses a job without a wedding', function (): void {
        $context = app(WeddingContext::class);
        $context->clear();

        expect(fn () => new GenerateQrPdf('any'))->toThrow(MissingWeddingContext::class);
    });
});

describe('scan', function (): void {
    it('lays out QR codes that a scanner decodes to the exact address', function (): void {
        $urls = [
            'https://alpha.invites.localhost:8443/i/AAAAAAAAAAAAAAAAAAAAAA',
            'https://alpha.invites.localhost:8443/i/QUJDREVGR0hJSktMTU5PUA',
            'https://alpha.invites.localhost:8443/i/zzzzzzzzzzzzzzzzzzzzzz',
        ];
        $pdf = (new QrPdfRenderer)(array_map(fn (string $url): array => ['label' => 'Foyer', 'url' => $url], $urls), 'Scannez');

        expect(PdfQrDecoder::decode($pdf))->toBe($urls);
    });
});

describe('secrets', function (): void {
    it('writes no token in the database rows, the audit journal or the log', function (): void {
        app(RequestQrPdf::class)($this->user);
        $export = QrPdfExport::query()->findOrFail(app(ShowQrPdf::class)()?->id);
        $this->actingAs($this->user)->get(exportUrl('alpha', '/'.$export->id))->assertOk();

        $tokens = array_map(fn (string $url): string => basename($url), $this->urls);
        $dump = json_encode([
            DB::table('qr_pdf_exports')->get(),
            DB::table('audit_events')->get(),
            DB::table('jobs')->get(),
            DB::table('failed_jobs')->get(),
        ], JSON_THROW_ON_ERROR);
        $log = is_file(storage_path('logs/laravel.log')) ? (string) file_get_contents(storage_path('logs/laravel.log')) : '';

        foreach ($tokens as $token) {
            expect($dump)->not->toContain($token)
                ->and($log)->not->toContain($token);
        }
    });
});

describe('download', function (): void {
    beforeEach(function (): void {
        app(RequestQrPdf::class)($this->user);
        $this->export = QrPdfExport::query()->findOrFail(app(ShowQrPdf::class)()?->id);
    });

    it('serves the PDF to a member who may export, as a private attachment, and audits it', function (): void {
        $response = $this->actingAs($this->user)->get(exportUrl('alpha', '/'.$this->export->id));

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'no-store, private');
        expect($response->headers->get('Content-Disposition'))->toStartWith('attachment')
            ->and($response->getContent())->toStartWith('%PDF-');

        $this->ab->actAsA();
        $audit = AuditEvent::query()->where('action', AuditAction::QrPdfDownloaded->value)->get();

        expect($audit)->toHaveCount(1)
            ->and($audit[0]->actor_user_id)->toBe((string) $this->user->getKey())
            ->and($audit[0]->subject_id)->toBe($this->export->id)
            ->and($audit[0]->meta)->toBe([]);
    });

    it('audits a download only for a GET, not for a HEAD', function (): void {
        $this->actingAs($this->user)->head(exportUrl('alpha', '/'.$this->export->id))->assertOk();

        $this->ab->actAsA();
        expect(AuditEvent::query()->where('action', AuditAction::QrPdfDownloaded->value)->count())->toBe(0);
    });

    it('audits the request with the number of households and no link', function (): void {
        $event = AuditEvent::query()->where('action', AuditAction::QrPdfRequested->value)->firstOrFail();

        expect($event->meta)->toBe(['households' => 2]);
    });

    it('refuses a co-organizer, who does not hold wedding.export', function (): void {
        $coOrganizer = Membership::factory()->coOrganizer()->create()->user;

        $this->actingAs($coOrganizer)->get(exportUrl('alpha', '/'.$this->export->id))->assertForbidden();
        $this->actingAs($coOrganizer)->post(exportUrl('alpha'))->assertForbidden();
    });

    it('requires a signed in account', function (): void {
        $this->get(exportUrl('alpha', '/'.$this->export->id))->assertRedirect();
    });

    it('is served until 48 hours after generation, then refused with the file deleted', function (): void {
        $path = "weddings/{$this->ab->a->id}/{$this->export->relativePath()}";
        $this->actingAs($this->user);

        $this->travel(47)->hours();
        $this->get(exportUrl('alpha', '/'.$this->export->id))->assertOk();
        $this->travel(61)->minutes();

        $this->get(exportUrl('alpha', '/'.$this->export->id))->assertStatus(410);
        $this->ab->actAsA();

        expect($this->raw->exists($path))->toBeFalse()
            ->and(app(ShowQrPdf::class)()?->status)->toBe(QrPdfStatus::Expired)
            ->and(AuditEvent::query()->where('action', AuditAction::QrPdfDownloaded->value)->count())->toBe(1);
    });

    it('refuses an export that is not ready', function (): void {
        $this->export->forceFill(['status' => QrPdfStatus::Queued])->save();

        expect(fn () => app(DownloadQrPdf::class)($this->user, $this->export->id))->toThrow(QrPdfRefused::class);
    });

    it('does not serve an export of another wedding, nor reveal that it exists', function (): void {
        $other = $this->ab->inB(fn () => tap(new QrPdfExport, function (QrPdfExport $export): void {
            $export->forceFill(['status' => QrPdfStatus::Ready, 'expires_at' => now()->addHour()])->save();
        }));

        $this->actingAs($this->user)->get(exportUrl('alpha', '/'.$other->id))->assertNotFound();
        $this->ab->actAsA();

        expect(fn () => app(DownloadQrPdf::class)($this->user, $other->id))->toThrow(ModelNotFoundException::class);
    });
});

describe('isolation', function (): void {
    beforeEach(function (): void {
        $this->second = $this->ab->inB(function () {
            $user = Membership::factory()->create()->user;
            app(IssueInvitationLink::class)($user, Household::factory()->create(['name' => 'Famille B'])->id);

            return $user;
        });
    });

    it('keeps the state and the files of two weddings apart', function (): void {
        app(RequestQrPdf::class)($this->user);

        $inB = $this->ab->inB(function () {
            $before = app(ShowQrPdf::class)();
            app(RequestQrPdf::class)($this->second);
            $export = QrPdfExport::query()->findOrFail(app(ShowQrPdf::class)()?->id);

            $urls = app(ListActiveInvitationUrls::class)();

            return [$before, PdfQrDecoder::moduleGrids((string) app(WeddingFiles::class)->get($export->relativePath())), QrPdfExport::query()->count(), $urls];
        });

        expect($inB[0])->toBeNull()
            ->and($inB[3])->toHaveCount(1)
            ->and($inB[3][0]->url)->toStartWith('https://bravo.')
            ->and($inB[1])->toBe([qrGrid($inB[3][0]->url)])
            ->and($inB[2])->toBe(1)
            ->and(QrPdfExport::query()->count())->toBe(1);
    });

    it('does not let wedding A download wedding B export over HTTP', function (): void {
        $exportB = $this->ab->inB(function () {
            app(RequestQrPdf::class)($this->second);

            return app(ShowQrPdf::class)();
        });

        $this->actingAs($this->user)->get(exportUrl('bravo', '/'.$exportB?->id))->assertNotFound();
        $this->actingAs($this->user)->get(exportUrl('alpha', '/'.$exportB?->id))->assertNotFound();

        $this->ab->assertBIntact();
        expect($this->raw->exists("weddings/{$this->ab->b->id}/exports/qr-pdf-{$exportB?->id}.pdf"))->toBeTrue();
    });
});

describe('guest list page', function (): void {
    function qrProps(string $slug): array
    {
        return test()
            ->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(Request::create('/'))])
            ->get('https://'.config('hosts.app').'/w/'.$slug.'/guests')->assertOk()->json('props');
    }

    it('exposes the PDF state to who may export, and nothing to others', function (): void {
        $this->actingAs($this->user);
        expect(qrProps('alpha')['canExport'])->toBeTrue()
            ->and(qrProps('alpha')['qrPdf'])->toBeNull();
        $this->ab->actAsA();

        app(RequestQrPdf::class)($this->user);
        $props = qrProps('alpha');
        $this->ab->actAsA();

        expect($props['qrPdf']['status'])->toBe('ready')
            ->and($props['qrPdf']['households'])->toBe(2)
            ->and(json_encode($props))->not->toContain('/i/');

        $coOrganizer = Membership::factory()->coOrganizer()->create()->user;
        $this->actingAs($coOrganizer);
        $others = qrProps('alpha');

        expect($others['canExport'])->toBeFalse()
            ->and($others['qrPdf'])->toBeNull();
    });

    it('computes only the PDF state on the partial reload used by the polling', function (): void {
        $this->actingAs($this->user);
        app(RequestQrPdf::class)($this->user);
        $this->ab->actAsA();

        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $props = $this
            ->withHeaders([
                'X-Inertia' => 'true',
                'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(Request::create('/')),
                'X-Inertia-Partial-Component' => 'wedding/guests',
                'X-Inertia-Partial-Data' => 'qrPdf',
            ])
            ->get('https://'.config('hosts.app').'/w/alpha/guests')->assertOk()->json('props');

        expect($props)->toHaveKey('qrPdf')
            ->and($props)->not->toHaveKey('guests')
            ->and(array_filter($queries, fn (string $sql): bool => str_contains($sql, 'households')))->toBe([]);
    });

    it('asks for links first when no household has one', function (): void {
        app(RevokeInvitationLink::class)($this->user, $this->martin->id);
        app(RevokeInvitationLink::class)($this->user, $this->durand->id);

        $this->actingAs($this->user)->post(exportUrl('alpha'))->assertSessionHasErrors('qrPdf');
        $this->ab->actAsA();

        expect(QrPdfExport::query()->count())->toBe(0);
    });
});
