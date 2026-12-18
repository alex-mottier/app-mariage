<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domains\Access\Public\Queries\ListWeddingsAsPlatformAdmin;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Page « Mariages » de la console (tâche 22b2b, S5, S11) : lecture seule de la liste, journalisée par la Query. Les props sont
 * des DTO (S8) : slug, prénoms, date.
 */
final readonly class AdminWeddingListController
{
    public function __construct(private ListWeddingsAsPlatformAdmin $list) {}

    public function index(Request $request): Response
    {
        Inertia::encryptHistory();

        $admin = Auth::guard('admin')->user();
        assert($admin instanceof User);

        return Inertia::render('weddings', ['weddings' => ($this->list)($admin, $request)]);
    }
}
