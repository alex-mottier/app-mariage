<?php

declare(strict_types=1);

namespace App\Auth;

use App\Models\AdminTotpCredential;
use App\Models\User;
use BaconQrCode\Renderer\Color\Rgb;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\Fill;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;

/**
 * Code à deux étapes de la console plateforme (tâche 23a1, S11, m251). Le secret vit dans `admin_totp_credentials`,
 * jamais dans les colonnes Fortify partagées avec `app.`. La vérification réutilise le moteur de Fortify (fenêtre de
 * tolérance, refus d'un code déjà utilisé : un même code ne passe pas deux fois).
 */
final readonly class AdminTotp
{
    public function __construct(private TwoFactorAuthenticationProvider $provider) {}

    public function isEnrolled(User $user): bool
    {
        return AdminTotpCredential::query()->where('user_id', $user->id)->whereNotNull('confirmed_at')->exists();
    }

    /**
     * Secret d'une activation en cours, créé au besoin (un seul par compte, jamais confirmé tant que le code n'est pas bon).
     * Sans effet si le compte est déjà activé : le secret confirmé n'est jamais renvoyé.
     *
     * @return array{secret: string, qr: string}|null
     */
    public function pendingEnrollment(User $user): ?array
    {
        // firstOrCreate : deux ouvertures simultanées ne donnent pas de 500 (clé unique), la seconde relit la ligne.
        $credential = AdminTotpCredential::unguarded(fn (): AdminTotpCredential => AdminTotpCredential::query()->firstOrCreate(
            ['user_id' => $user->id],
            ['secret' => $this->provider->generateSecretKey()],
        ));

        if ($credential->confirmed_at !== null) {
            return null;
        }

        return ['secret' => $credential->secret, 'qr' => $this->qrDataUri($user, $credential->secret)];
    }

    /** Un code juste confirme l'activation. */
    public function confirm(User $user, string $code): bool
    {
        $credential = AdminTotpCredential::query()->where('user_id', $user->id)->whereNull('confirmed_at')->first();

        if ($credential === null || ! $this->provider->verify($credential->secret, $code)) {
            return false;
        }

        $credential->forceFill(['confirmed_at' => now()])->save();

        return true;
    }

    /** Défi de connexion : seul un secret confirmé répond. */
    public function verify(User $user, string $code): bool
    {
        $credential = AdminTotpCredential::query()->where('user_id', $user->id)->whereNotNull('confirmed_at')->first();

        return $credential !== null && $this->provider->verify($credential->secret, $code);
    }

    /**
     * Empreinte du mot de passe et de l'état du code à deux étapes (23a2, m250, modèle `AuthenticateSession`) : gardée dans la
     * session à l'ouverture, revérifiée à chaque requête. Un changement de mot de passe, ou un secret remplacé, retiré ou
     * non confirmé, change l'empreinte et ferme la session. HMAC avec la clé de l'application : ni le hash ni le secret
     * ne sont écrits tels quels dans la table `sessions`.
     */
    public function sessionFingerprint(User $user): string
    {
        $credential = AdminTotpCredential::query()->where('user_id', $user->id)->whereNotNull('confirmed_at')->first();

        return hash_hmac('sha256', json_encode([
            $user->getAuthPassword(),
            $credential?->id,
            $credential?->secret,
        ], JSON_THROW_ON_ERROR), config()->string('app.key'));
    }

    /** QR en image SVG (`data:`) : l'interface l'affiche dans une balise `img`, jamais comme du HTML. */
    private function qrDataUri(User $user, string $secret): string
    {
        $url = $this->provider->qrCodeUrl(config()->string('app.name'), $user->email, $secret);

        $svg = (new Writer(new ImageRenderer(
            new RendererStyle(192, 1, null, null, Fill::uniformColor(new Rgb(255, 255, 255), new Rgb(45, 55, 72))),
            new SvgImageBackEnd,
        )))->writeString($url);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
