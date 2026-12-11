<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Date limite de réponse du mariage (tâche 32a) : un jour calendaire, dernier jour où un foyer peut répondre ou modifier
     * sa réponse (compris). `null` = pas de date limite, les réponses restent ouvertes. Colonne de la table racine `weddings` ;
     * jamais assignable en masse (posée par l'Action `SetRsvpDeadline`).
     */
    public function up(): void
    {
        Schema::table('weddings', function (Blueprint $table): void {
            $table->date('rsvp_deadline')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('weddings', function (Blueprint $table): void {
            $table->dropColumn('rsvp_deadline');
        });
    }
};
