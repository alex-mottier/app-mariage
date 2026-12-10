<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Crypto\HealthColumn;
use App\Support\Crypto\HealthEncrypter;
use App\Support\Crypto\HealthKeyException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Rotation de la clé santé (S13). Procédure : mettre la clé actuelle dans `HEALTH_PREVIOUS_KEYS`, la nouvelle dans
 * `HEALTH_KEY`, redémarrer, lancer cette commande, puis retirer l'ancienne clé de `HEALTH_PREVIOUS_KEYS`.
 * Aucune clé en argument : elles ne passent ni par l'historique du shell ni par la liste des processus.
 */
#[Signature('health:reencrypt')]
#[Description('Rewrite health data encrypted with a previous key (HEALTH_PREVIOUS_KEYS) using the current HEALTH_KEY')]
class HealthReencrypt extends Command
{
    public function handle(): int
    {
        try {
            $encrypter = HealthEncrypter::fromConfig();
        } catch (HealthKeyException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $sources = config('health.sources');
        $sources = is_array($sources) ? $sources : [];
        $total = 0;

        foreach ($sources as $class) {
            $source = is_string($class) ? app($class) : null;

            if (! $source instanceof HealthColumn) {
                $this->error('A health source must implement '.HealthColumn::class.'.');

                return self::FAILURE;
            }

            $count = $source->reencrypt($encrypter);
            $total += $count;
            $this->line("{$source->label()}: {$count} value(s) rewritten.");
        }

        if ($sources === []) {
            $this->warn('No health source is declared in config/health.php (sources): nothing was rewritten. Keep the old key in HEALTH_PREVIOUS_KEYS.');

            return self::SUCCESS;
        }

        $this->info("Done: {$total} value(s) rewritten. Remove the old key from HEALTH_PREVIOUS_KEYS.");

        return self::SUCCESS;
    }
}
