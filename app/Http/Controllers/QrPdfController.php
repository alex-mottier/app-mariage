<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Core\Internal\Wedding;
use App\Domains\Export\Public\Actions\DownloadQrPdf;
use App\Domains\Export\Public\Actions\RequestQrPdf;
use App\Domains\Export\Public\Exceptions\QrPdfRefused;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * PDF des QR des foyers (tâche 29, S16) : demander la génération (le travail se fait dans un job) puis télécharger. Les deux
 * routes exigent `wedding.export` (permission sensible : le PDF porte le lien de tous les foyers) et la limite `guests-write` ;
 * le contrôleur délègue aux Actions, qui cherchent dans le mariage du contexte (demande inconnue ou d'un autre mariage : 404).
 * Le PDF est servi par cette route authentifiée, jamais par une URL publique du stockage : en pièce jointe, `no-store, private`
 * (`NoStoreResponses`), `nosniff`. Après 48 h : 410.
 */
final class QrPdfController extends Controller
{
    public function store(Request $request, Wedding $wedding, RequestQrPdf $generate): RedirectResponse
    {
        try {
            $generate($this->actor($request));
        } catch (QrPdfRefused $refused) {
            throw ValidationException::withMessages(['qrPdf' => __('export.qr_pdf.'.$refused->reason)]);
        }

        return to_route('wedding.guests', ['wedding' => $wedding], 303);
    }

    public function download(Request $request, Wedding $wedding, string $export, DownloadQrPdf $download): Response
    {
        try {
            $bytes = $download($this->actor($request), $export, $request->isMethod('GET'));
        } catch (ModelNotFoundException) {
            abort(404);
        } catch (QrPdfRefused $refused) {
            abort($refused->reason === 'expired' ? 410 : 404);
        }

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="qr-invitations.pdf"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private function actor(Request $request): User
    {
        return $request->user() instanceof User ? $request->user() : abort(401);
    }
}
