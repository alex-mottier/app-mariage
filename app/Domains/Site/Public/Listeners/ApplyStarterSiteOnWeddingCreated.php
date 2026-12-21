<?php

declare(strict_types=1);

namespace App\Domains\Site\Public\Listeners;

use App\Domains\Core\Public\Events\WeddingCreated;
use App\Domains\Site\Public\Actions\ApplyStarterSite;
use App\Support\Tenancy\WeddingContext;

/** Écouteur de `WeddingCreated` (39a3) : établit le contexte du mariage créé, puis applique le site de départ. */
final readonly class ApplyStarterSiteOnWeddingCreated
{
    public function __construct(private WeddingContext $context, private ApplyStarterSite $apply) {}

    public function handle(WeddingCreated $event): void
    {
        $this->context->run($event->wedding, fn (): bool => ($this->apply)());
    }
}
