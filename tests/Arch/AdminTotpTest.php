<?php

declare(strict_types=1);

use App\Auth\AdminTotp;
use App\Domains\Access\Public\Actions\CreateWeddingAsPlatformAdmin;
use App\Domains\Compliance\Internal\PlatformAuditEvent;
use App\Domains\Compliance\Internal\PlatformAuditEventBuilder;
use App\Domains\Compliance\Public\Actions\RecordPlatformAuditEvent;
use App\Domains\Compliance\Public\Queries\CountPlatformAuditEvents;
use App\Domains\Core\Public\Actions\CreateWedding;
use App\Http\Controllers\Admin\AdminTotpController;
use App\Http\Controllers\Admin\CreateWeddingController;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Models\AdminTotpCredential;
use Database\Seeders\DatabaseSeeder;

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

/* Tâche 23a3 (S11) : le journal de la plateforme n'est écrit que par l'Action publique, lu que par son Query de comptage. */

arch('the platform audit log is reached only by its Action and the Compliance domain')
    ->expect(PlatformAuditEvent::class)
    ->toOnlyBeUsedIn([RecordPlatformAuditEvent::class, PlatformAuditEventBuilder::class, CountPlatformAuditEvents::class]);

/* Tâche 22b2a (S5, S11, m293) : un mariage ne se crée qu'avec une trace, donc par l'Action de la console. */

arch('CreateWedding is called only by the audited platform Action')
    ->expect(CreateWedding::class)
    ->toOnlyBeUsedIn([CreateWeddingAsPlatformAdmin::class]);

arch('the audited platform Action is called only by the console controllers and the seeder')
    ->expect(CreateWeddingAsPlatformAdmin::class)
    ->toOnlyBeUsedIn([CreateWeddingController::class, DatabaseSeeder::class]);
