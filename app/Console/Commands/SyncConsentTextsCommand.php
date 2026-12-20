<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Compliance\Public\Actions\SyncConsentTexts;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('compliance:sync-consent-texts')]
#[Description('Publish a new version of each consent text that changed in config/compliance.php')]
final class SyncConsentTextsCommand extends Command
{
    public function handle(SyncConsentTexts $sync): int
    {
        $this->info("Consent texts in sync ({$sync()} configured).");

        return self::SUCCESS;
    }
}
