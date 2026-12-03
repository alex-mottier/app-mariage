<?php

declare(strict_types=1);

namespace Tests\Support\Tenancy;

use App\Support\Tenancy\CarriesWeddingId;
use App\Support\Tenancy\WeddingJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Job dont la note vit dans une propriété privée de sa classe parente. */
final class InheritedNoteJob extends BaseNoteJob implements ShouldQueue, WeddingJob
{
    use CarriesWeddingId, Queueable;

    public function __construct(Note $note)
    {
        parent::__construct($note);
        $this->captureWedding();
    }
}
