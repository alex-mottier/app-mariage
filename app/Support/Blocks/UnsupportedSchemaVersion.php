<?php

declare(strict_types=1);

namespace App\Support\Blocks;

use RuntimeException;

/** Document stocké dans une version de schéma que ce code ne sait ni lire ni migrer (plus récente, invalide ou étape manquante). */
final class UnsupportedSchemaVersion extends RuntimeException {}
