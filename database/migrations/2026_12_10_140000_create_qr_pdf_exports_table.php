<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * PDF des QR d'un mariage (tâche 29, S16). Une ligne décrit la demande et son résultat, jamais le contenu : le fichier
     * (qui porte les liens de tous les foyers) vit sur le disque privé `weddings/{id}/exports/qr-pdf-{id}.pdf` et expire
     * 48 h après sa génération (`expires_at`). `requested_by` n'a pas de clé étrangère : l'historique survit au compte.
     */
    public function up(): void
    {
        Schema::create('qr_pdf_exports', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('wedding_id')->constrained('weddings');
            $table->string('requested_by', 36)->nullable();
            $table->string('status', 16);
            $table->unsignedInteger('households')->default(0);
            $table->unsignedInteger('skipped')->default(0);
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->unique(['wedding_id', 'id']);
            $table->index(['wedding_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qr_pdf_exports');
    }
};
