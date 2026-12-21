<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public;

use App\Domains\Guests\Internal\PersonHealth;
use App\Support\Crypto\HealthColumn;
use App\Support\Crypto\HealthEncrypter;
use App\Support\Crypto\ReencryptTableColumn;

/**
 * Source de rechiffrement des allergies (`health:reencrypt`, S13), tous mariages confondus par `ReencryptTableColumn`.
 */
final class PersonHealthColumn implements HealthColumn
{
    public function label(): string
    {
        return 'person_health.allergies';
    }

    public function columns(): array
    {
        return [PersonHealth::class => ['allergies']];
    }

    public function reencrypt(HealthEncrypter $encrypter): int
    {
        return (new ReencryptTableColumn)($encrypter, 'person_health', 'allergies');
    }
}
