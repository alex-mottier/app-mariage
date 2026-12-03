<?php

declare(strict_types=1);

namespace Tests\Support\Tenancy;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table du modèle de test : créée dans la transaction de test (RefreshDatabase), donc retirée avec elle.
 */
final class NoteTable
{
    public static function create(): void
    {
        Schema::create('tenancy_test_notes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('wedding_id')->constrained('weddings');
            $table->string('body');
            $table->timestamps();
        });
    }
}
