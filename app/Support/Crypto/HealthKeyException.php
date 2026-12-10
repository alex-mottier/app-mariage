<?php

declare(strict_types=1);

namespace App\Support\Crypto;

use RuntimeException;

/**
 * Clé santé absente, mal formée ou confondue avec APP_KEY (S13). Le message ne contient jamais la valeur d'une clé.
 */
final class HealthKeyException extends RuntimeException {}
