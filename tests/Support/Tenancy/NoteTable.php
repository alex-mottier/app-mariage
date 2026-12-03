<?php

declare(strict_types=1);

namespace Tests\Support\Tenancy;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tables des modèles de test : créées dans la transaction de test (RefreshDatabase), donc retirées avec elle.
 *
 * - `tenancy_test_notes` (`Note`, `SoftNote`) : `unique(wedding_id, id)` est la clé d'`upsert` d'une table scopée.
 * - `tenancy_test_tags` (`Tag`) : seconde table scopée, pour les jointures.
 * - `tenancy_test_labels` : table sans `wedding_id` (jointure permise).
 * - `tenancy_test_note_tag` (pivot de mariage, avec `wedding_id`), `tenancy_test_note_tag_plain` (pivot ordinaire),
 *   `tenancy_test_note_label` (pivot de mariage vers un modèle global).
 */
final class NoteTable
{
    public static function create(): void
    {
        Schema::create('tenancy_test_notes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('wedding_id')->constrained('weddings');
            $table->string('body');
            $table->unsignedInteger('views')->default(0);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['wedding_id', 'id']);
        });

        Schema::create('tenancy_test_tags', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('wedding_id')->constrained('weddings');
            $table->uuid('note_id');
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('tenancy_test_labels', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
        });

        Schema::create('tenancy_test_note_tag', function (Blueprint $table): void {
            $table->foreignUuid('wedding_id')->constrained('weddings');
            $table->uuid('note_id');
            $table->uuid('tag_id');
            $table->unique(['note_id', 'tag_id']);
        });

        Schema::create('tenancy_test_note_tag_plain', function (Blueprint $table): void {
            $table->uuid('note_id');
            $table->uuid('tag_id');
            $table->unique(['note_id', 'tag_id']);
        });

        Schema::create('tenancy_test_note_label', function (Blueprint $table): void {
            $table->foreignUuid('wedding_id')->constrained('weddings');
            $table->uuid('note_id');
            $table->uuid('label_id');
            $table->unique(['note_id', 'label_id']);
        });
    }
}
