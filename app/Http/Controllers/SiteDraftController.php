<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Core\Internal\Wedding;
use App\Domains\Site\Public\Actions\SaveSiteDraft;
use App\Http\Requests\SaveSiteDraftRequest;
use App\Support\Blocks\InvalidSiteDocument;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * Brouillon du site (tâche 39a1) : un seul point d'écriture, `PUT /w/{wedding}/site/pages/{page}`. La route exige `site.edit`
 * (`can`) et la limite d'écriture ; le contrôleur délègue à `SaveSiteDraft`, qui écrit dans le mariage du contexte (jamais un
 * autre : S5). Un document refusé répond 422 avec le chemin et la règle de chaque erreur, jamais la valeur reçue.
 *
 * Aucune ligne d'audit : un brouillon n'est visible de personne et s'enregistre souvent (enregistrement automatique) ; la
 * publication (`site.publish`, tâche suivante) sera, elle, auditée.
 */
final class SiteDraftController extends Controller
{
    /** `$wedding` (modèle lié) doit précéder `$page` : Laravel passe les paramètres de route restants dans l'ordre. */
    public function update(SaveSiteDraftRequest $request, Wedding $wedding, string $page, SaveSiteDraft $save): Response
    {
        // Une colonne `slug` fait 64 caractères : au-delà, la page ne peut pas exister (404, et non 500 sous Postgres : m462).
        abort_if(strlen($page) > 64, 404);

        try {
            $save($page, $request->document());
        } catch (InvalidSiteDocument $e) {
            $messages = ['document' => $e->errors];

            // Champ en cause désigné par son chemin, en français (m398) ; jamais la valeur reçue.
            if ($e->tooLongFields() !== []) {
                $messages['document_fields'] = array_map(
                    static fn (string $path): string => __('site.draft.too_long', ['path' => $path]),
                    $e->tooLongFields(),
                );
            }

            throw ValidationException::withMessages($messages);
        }

        return response()->noContent();
    }
}
