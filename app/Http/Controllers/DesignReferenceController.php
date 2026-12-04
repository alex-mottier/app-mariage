<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

/**
 * Page de référence visuelle du design system (tâche 12b, `design.md`) : tous les composants dans leurs états, avec les
 * jetons Faire-part. Servie en local seulement : le middleware `local` répond 404 ailleurs (y compris `testing`, sauf test dédié), avant `auth`.
 */
final class DesignReferenceController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('design/reference');
    }
}
