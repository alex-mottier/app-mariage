<?php

declare(strict_types=1);

namespace Tests\Support\Tenancy;

use App\Support\Tenancy\CarriesWeddingId;
use App\Support\Tenancy\WeddingContext;
use App\Support\Tenancy\WeddingJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;

/** Mailable en file d'un mariage : son objet dit le mariage du contexte au moment de l'envoi. */
final class WeddingMail extends Mailable implements ShouldQueue, WeddingJob
{
    use CarriesWeddingId;

    public function __construct()
    {
        $this->captureWedding();
    }

    public function build(): self
    {
        $context = app(WeddingContext::class);

        return $this->subject($context->has() ? 'context:'.$context->wedding()->slug : 'context:none')->html('<p>hi</p>');
    }
}
