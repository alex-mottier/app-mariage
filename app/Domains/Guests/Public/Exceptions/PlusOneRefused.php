<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Exceptions;

use RuntimeException;

/**
 * Accord d'un +1 refusé, rien n'a été écrit. `reason` : `has_plus_one` (on ne retire pas l'accord d'une personne dont le +1
 * existe : il faut d'abord retirer le +1) `is_plus_one` (un +1 ne peut pas amener un autre +1) ou `brings_plus_one` (on ne retire pas du foyer une personne dont le +1 reste : m169).
 */
final class PlusOneRefused extends RuntimeException
{
    private function __construct(private readonly string $reason, string $message)
    {
        parent::__construct($message);
    }

    public static function hasPlusOne(): self
    {
        return new self('has_plus_one', 'The allowance cannot be withdrawn while the plus-one exists.');
    }

    public static function isPlusOne(): self
    {
        return new self('is_plus_one', 'A plus-one cannot bring a plus-one.');
    }

    public static function bringsPlusOne(): self
    {
        return new self('brings_plus_one', 'A person who brings a plus-one cannot be removed from the household while the plus-one stays.');
    }

    public static function staysWithGuest(): self
    {
        return new self('stays_with_guest', 'A plus-one stays in the household of the guest who brings it.');
    }

    public function reason(): string
    {
        return $this->reason;
    }
}
