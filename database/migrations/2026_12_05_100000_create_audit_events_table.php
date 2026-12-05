<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Journal d'audit d'un mariage (S12, tâche 21) : qui a fait quelle action sensible, sur quel sujet. Ajout seul
     * (pas de `updated_at`). `subject_type` est un alias de la table de correspondance des morphs (jamais un nom de
     * classe) ; `meta` ne porte jamais de donnée de santé (retirée avant l'écriture, `AuditMetaSanitizer`).
     * `actor_user_id` n'a pas de clé étrangère : le journal survit à la suppression du compte.
     */
    public function up(): void
    {
        Schema::create('audit_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('wedding_id')->constrained('weddings');
            $table->string('actor_user_id', 36)->nullable();
            $table->boolean('by_platform_admin')->default(false);
            $table->string('action', 64);
            $table->string('subject_type', 32)->nullable();
            $table->uuid('subject_id')->nullable();
            $table->text('meta');
            $table->timestamp('created_at', 6);

            $table->index(['wedding_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_events');
    }
};
