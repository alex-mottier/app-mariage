<?php

declare(strict_types=1);

namespace App\Support\Blocks;

use LogicException;

final readonly class DataProviders
{
    /** @var array<string, DataProviderInterface> */
    private array $byKey;

    /** @param  iterable<DataProviderInterface>  $providers */
    public function __construct(iterable $providers)
    {
        $byKey = [];

        foreach ($providers as $provider) {
            $byKey[$provider->key()] = $provider;
        }

        $this->byKey = $byKey;
    }

    public function for(string $key): DataProviderInterface
    {
        return $this->byKey[$key] ?? throw new LogicException("No data provider registered for \"{$key}\".");
    }
}
