<?php

declare(strict_types=1);

use App\Auth\AdminTotp;
use App\Http\Controllers\Admin\AdminTotpController;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Models\AdminTotpCredential;

/*
 * Tâche 23a1 (S11, m251) : le secret TOTP de la console n'est lu ni écrit que par le code de la console, jamais par un
 * parcours de `app.` ni par le back-office.
 */

arch('the console TOTP secret is reached only by the console code')
    ->expect(AdminTotpCredential::class)
    ->toOnlyBeUsedIn([AdminTotp::class, AdminTotpController::class, EnsurePlatformAdmin::class]);

arch('the console TOTP service is used only by the console')
    ->expect(AdminTotp::class)
    ->toOnlyBeUsedIn([AdminTotpController::class, EnsurePlatformAdmin::class]);
