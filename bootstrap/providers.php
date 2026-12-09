<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use App\Providers\BlocksServiceProvider;
use App\Providers\FortifyServiceProvider;
use App\Providers\GuestWriteRateLimitServiceProvider;
use App\Providers\TypeScriptTransformerServiceProvider;

return [
    AppServiceProvider::class,
    BlocksServiceProvider::class,
    FortifyServiceProvider::class,
    GuestWriteRateLimitServiceProvider::class,
    TypeScriptTransformerServiceProvider::class,
];
