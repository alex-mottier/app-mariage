<?php

declare(strict_types=1);

arch('app code declares strict types')
    ->expect('App')
    ->toUseStrictTypes();

arch('no debugging helpers are left in the code')
    ->expect(['dd', 'dump', 'ray', 'var_dump'])
    ->not->toBeUsed();
