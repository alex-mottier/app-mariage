<?php

declare(strict_types=1);

namespace Tests\Support\Tenancy;

use Closure;

/**
 * Travail exécuté par `dispatch(...)->afterResponse()`. Un objet (et non une closure) : une closure confiée à
 * `dispatch()` est sérialisée, ce qui n'a pas de sens ici.
 */
final readonly class CallbackJob
{
    public function __construct(private Closure $work) {}

    public function handle(): void
    {
        ($this->work)();
    }
}
