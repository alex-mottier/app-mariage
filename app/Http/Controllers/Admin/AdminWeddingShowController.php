<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domains\Access\Public\Actions\IssueCoupleLinkAsPlatformAdmin;
use App\Domains\Access\Public\Queries\ShowWeddingAsPlatformAdmin;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Fiche d'un mariage dans la console (22c3, S1, S5, S11) et émission du lien d'accès des mariés. La lecture passe par la Query
 * auditée ; le lien par l'Action de la console, avec la requête (IP et user-agent au journal de la plateforme, m316). Le lien n'existe
 * qu'une fois, dans le message éclair de la réponse suivante (`accessLink`) : il n'est ni dans les props de la page, ni
 * relisible, ni journalisé (S1). Les pages de la console ont l'historique chiffré (`platform.admin`).
 */
final readonly class AdminWeddingShowController
{
    public function __construct(private ShowWeddingAsPlatformAdmin $show, private IssueCoupleLinkAsPlatformAdmin $issue) {}

    public function show(Request $request, string $slug): Response
    {
        $wedding = ($this->show)($this->admin(), $slug, $request);

        abort_if($wedding === null, 404);

        return Inertia::render('wedding', ['wedding' => $wedding]);
    }

    public function issueLink(Request $request, string $slug): RedirectResponse
    {
        $issued = ($this->issue)($this->admin(), $slug, $request);

        Inertia::flash('accessLink', [
            'url' => $this->acceptUrl($issued->token),
            'expiresAt' => Date::instance($issued->expiresAt)->utc()->toIso8601String(),
        ]);

        return redirect()->route('admin.weddings.show', ['slug' => $slug]);
    }

    /** Page d'acceptation sur l'hôte du back-office (22c2) : le jeton est dans le chemin, jamais dans une requête. */
    private function acceptUrl(string $token): string
    {
        $parts = parse_url(config()->string('app.url'));
        $scheme = ($parts['scheme'] ?? 'https') === 'http' ? 'http' : 'https';
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';

        return $scheme.'://'.config()->string('hosts.app').$port.'/invitation/'.$token;
    }

    private function admin(): User
    {
        $admin = Auth::guard('admin')->user();
        assert($admin instanceof User);

        return $admin;
    }
}
