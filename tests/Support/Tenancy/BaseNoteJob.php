<?php

declare(strict_types=1);

namespace Tests\Support\Tenancy;

/** Parent d'un job : sa propriété **privée** n'est pas visible par la réflexion de la classe fille. */
abstract class BaseNoteJob
{
    public function __construct(private readonly Note $hidden) {}

    public function readHidden(): string
    {
        return $this->hidden->body;
    }
}
