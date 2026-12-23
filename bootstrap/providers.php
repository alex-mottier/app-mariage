<?php

declare(strict_types=1);

use App\Providers\AccessLinkRateLimitServiceProvider;
use App\Providers\AdminLoginRateLimitServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\BlocksServiceProvider;
use App\Providers\FortifyServiceProvider;
use App\Providers\GuestSiteRateLimitServiceProvider;
use App\Providers\GuestWriteRateLimitServiceProvider;
use App\Providers\PasswordResetRateLimitServiceProvider;
use App\Providers\TeamWriteRateLimitServiceProvider;
use App\Providers\TypeScriptTransformerServiceProvider;

return [
    AccessLinkRateLimitServiceProvider::class,
    AdminLoginRateLimitServiceProvider::class,
    AppServiceProvider::class,
    BlocksServiceProvider::class,
    FortifyServiceProvider::class,
    GuestSiteRateLimitServiceProvider::class,
    GuestWriteRateLimitServiceProvider::class,
    PasswordResetRateLimitServiceProvider::class,
    TeamWriteRateLimitServiceProvider::class,
    TypeScriptTransformerServiceProvider::class,
];
