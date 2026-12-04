<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Data\SpikeEditorData;
use App\Support\Blocks\BlockValidator;
use App\Support\Blocks\InvalidSiteDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * JETABLE (spike tâche 17, ADR 005) : éditeur Puck en mode simple, réservé à `local` et `testing` (404 ailleurs). Le document est
 * gardé dans la SESSION de l'utilisateur (aucune table avant la tâche 36) ; l'enregistrement passe par `BlockValidator`,
 * le même JSON Schema que celui qui sert le site invité.
 */
final class BlocksSpikeController extends Controller
{
    private const SESSION_KEY = 'spike.site-document';

    public function show(Request $request, BlockValidator $validator): Response
    {
        $this->ensureLocal();

        $stored = $request->session()->get(self::SESSION_KEY);
        $json = is_string($stored) ? $stored : (string) file_get_contents(resource_path('blocks/fixtures/demo-site.json'));

        // Jamais d'écriture sans validation, ni de lecture d'un contenu qui ne passerait plus le schéma.
        $validator->assertValidJson($json);

        return Inertia::render('blocks/spike-editor', ['editor' => new SpikeEditorData($json, 'fr', route('spike.editor.store'))]);
    }

    public function store(Request $request, BlockValidator $validator): RedirectResponse
    {
        $this->ensureLocal();

        $json = $request->validate(['document' => ['required', 'string', 'max:200000']])['document'];

        try {
            $validator->assertValidJson($json);
        } catch (InvalidSiteDocument $exception) {
            throw ValidationException::withMessages(['document' => $exception->errors]);
        }

        $request->session()->put(self::SESSION_KEY, $json);

        return back();
    }

    private function ensureLocal(): void
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
    }
}
