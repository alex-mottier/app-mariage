<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Auth\AdminTotp;
use App\Domains\Compliance\Public\Actions\RecordPlatformAuditEvent;
use App\Domains\Compliance\Public\PlatformAuditAction;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Code à deux étapes de la console (tâche 23a1, S11). Obligatoire : après le mot de passe, le compte est « en attente »
 * dans la session de `admin.` ; sans secret confirmé, l'écran propose l'activation (QR et code de confirmation), sinon
 * le défi. Un code juste ouvre le garde `admin` et pose le repère de session que `EnsurePlatformAdmin` exige. Rien ne
 * vient de `app.` : ni session, ni colonnes Fortify, ni code validé là-bas.
 */
final readonly class AdminTotpController
{
    /** Clé de session : compte dont le mot de passe est juste, code à deux étapes à fournir. */
    public const PENDING = 'admin.totp.pending';

    /** Clé de session : code validé dans cette session. */
    public const VERIFIED = 'admin.totp.verified';

    /** Clés de session de la durée et de la liaison (23a2) : empreinte mot de passe + code, ouverture, dernière requête. */
    public const FINGERPRINT = 'admin.session.fingerprint';

    public const OPENED_AT = 'admin.session.opened_at';

    public const LAST_ACTIVITY = 'admin.session.last_activity';

    private const PENDING_TTL_SECONDS = 600;

    private const MAX_ATTEMPTS = 5;

    /** Limite par compte (A1) : indépendante de la session et de l'IP, elle survit à une nouvelle saisie du mot de passe. */
    private const ACCOUNT_MAX_FAILURES = 5;

    private const ACCOUNT_DECAY_SECONDS = 900;

    public function __construct(private AdminTotp $totp, private RecordPlatformAuditEvent $audit) {}

    public function show(Request $request): Response|RedirectResponse
    {
        $user = $this->pendingUser($request);

        if (! $user instanceof User) {
            return redirect()->route('admin.login');
        }

        // Le secret d'activation ne reste pas dans `history.state` : le bouton retour d'un poste partagé ne le réaffiche pas (m281).
        Inertia::encryptHistory();

        $enrollment = $this->totp->pendingEnrollment($user);

        return $enrollment === null
            ? Inertia::render('two-factor-challenge')
            : Inertia::render('two-factor-setup', ['secret' => $enrollment['secret'], 'qr' => $enrollment['qr']]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->pendingUser($request);

        if (! $user instanceof User) {
            return redirect()->route('admin.login');
        }

        $code = $request->validate(['code' => ['required', 'string', 'regex:/^\d{6}$/']])['code'];

        // Compteur atomique (cache) par compte, incrémenté avant la vérification : des requêtes parallèles ne gagnent
        // pas d'essais, et un compte verrouillé refuse même le bon code.
        $key = 'admin-totp|'.$user->id;

        if (RateLimiter::hit($key, self::ACCOUNT_DECAY_SECONDS) > self::ACCOUNT_MAX_FAILURES) {
            $request->session()->forget(self::PENDING);

            throw ValidationException::withMessages(['email' => __('auth.failed')])
                ->redirectTo(route('admin.login'));
        }

        $enrolled = $this->totp->isEnrolled($user);
        $valid = $enrolled ? $this->totp->verify($user, $code) : $this->totp->confirm($user, $code);

        if (! $valid) {
            ($this->audit)(PlatformAuditAction::TotpChallengeFailed, $request, $user);

            $attempts = ($this->pending($request)['attempts'] ?? 0) + 1;

            if ($attempts >= self::MAX_ATTEMPTS) {
                $request->session()->forget(self::PENDING);

                throw ValidationException::withMessages(['email' => __('auth.failed')])
                    ->redirectTo(route('admin.login'));
            }

            $request->session()->put(self::PENDING, [...$this->pending($request) ?? [], 'attempts' => $attempts]);

            throw ValidationException::withMessages(['code' => __('auth.failed')]);
        }

        RateLimiter::clear($key);
        ($this->audit)($enrolled ? PlatformAuditAction::TotpChallengeSucceeded : PlatformAuditAction::TotpEnabled, $request, $user);
        Auth::guard('admin')->login($user);
        $request->session()->forget(self::PENDING);
        $request->session()->regenerate();
        $request->session()->put(self::VERIFIED, true);
        $request->session()->put(self::FINGERPRINT, $this->totp->sessionFingerprint($user));
        $request->session()->put(self::OPENED_AT, now()->getTimestamp());
        $request->session()->put(self::LAST_ACTIVITY, now()->getTimestamp());

        // A1 : la clé de l'historique chiffré de `/two-factor` (secret, QR) ne survit pas au code juste.
        Inertia::clearHistory();

        return redirect()->intended(route('admin.home'));
    }

    private function pendingUser(Request $request): ?User
    {
        $pending = $this->pending($request);

        if ($pending === null || $pending['at'] < time() - self::PENDING_TTL_SECONDS) {
            $request->session()->forget(self::PENDING);

            return null;
        }

        $user = Auth::guard('admin')->getProvider()->retrieveById($pending['user_id']);

        return $user instanceof User && $user->is_platform_admin ? $user : null;
    }

    /**
     * @return array{user_id: string, at: int, attempts: int}|null
     */
    private function pending(Request $request): ?array
    {
        $pending = $request->session()->get(self::PENDING);

        if (! is_array($pending) || ! is_string($pending['user_id'] ?? null) || ! is_int($pending['at'] ?? null) || ! is_int($pending['attempts'] ?? null)) {
            return null;
        }

        return ['user_id' => $pending['user_id'], 'at' => $pending['at'], 'attempts' => $pending['attempts']];
    }
}
