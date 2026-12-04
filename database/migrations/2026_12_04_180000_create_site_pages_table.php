<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pages du site d'un mariage (tâche 36, ADR 005). `draft` est le document de site `{ "fr": DonnéesPuck }` en JSONB,
     * validé par le JSON Schema avant écriture ; `schema_version` est la version du schéma qui l'a validé (migration de
     * contenu à la lecture). Une page = un `slug` par mariage. Les versions publiées (`site_versions`) : tâche 41.
     */
    public function up(): void
    {
        Schema::create('site_pages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('wedding_id')->constrained('weddings');
            $table->string('slug', 64);
            $table->jsonb('draft');
            $table->unsignedSmallInteger('schema_version');
            $table->timestamps();

            $table->unique(['wedding_id', 'slug']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_pages');
    }
};
