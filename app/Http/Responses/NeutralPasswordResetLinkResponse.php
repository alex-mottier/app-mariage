<?php

declare(strict_types=1);

namespace App\Http\Responses;

use Illuminate\Support\Facades\Password;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Http\Responses\SuccessfulPasswordResetLinkRequestResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * « Mot de passe oublié » (S19, anti-énumération) : le broker ne refuse un envoi que pour une adresse sans compte
 * (`passwords.user`) ou pour un compte déjà servi il y a moins d'une minute (`passwords.throttled`, qui ne vaut que pour
 * un compte existant). Les deux refus révéleraient qui est inscrit : ils reçoivent la réponse d'un envoi réussi, même
 * message neutre et même statut HTTP.
 */
final readonly class NeutralPasswordResetLinkResponse implements FailedPasswordResetLinkRequestResponse
{
    public function __construct(public string $status = '') {}

    public function toResponse($request): Response
    {
        return (new SuccessfulPasswordResetLinkRequestResponse(Password::RESET_LINK_SENT))->toResponse($request);
    }
}
