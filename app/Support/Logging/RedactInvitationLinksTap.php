<?php

declare(strict_types=1);

namespace App\Support\Logging;

use Illuminate\Log\Logger;
use Monolog\Logger as MonologLogger;

/**
 * Option `tap` des canaux de `config/logging.php` (tâche 31b, S2) : ajoute `RedactInvitationLinks` au canal.
 */
final readonly class RedactInvitationLinksTap
{
    public function __invoke(Logger $logger): void
    {
        $monolog = $logger->getLogger();

        if ($monolog instanceof MonologLogger) {
            $monolog->pushProcessor(new RedactInvitationLinks);
        }
    }
}
