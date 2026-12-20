<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Invitation d'un co-organisateur (55c1, S1, S9, m328, m191). `revoked_at` distingue un lien révoqué d'un lien accepté
     * par un compte effacé (`consumed_by` redevient nul) : l'état d'un lien ne se déduit jamais de `consumed_by`.
     * `person_id` est la personne (avec foyer) que le compte rejoindra, posée à l'invitation et relue à l'acceptation.
     * `expiry_recorded_at` marque l'expiration déjà inscrite au journal d'audit (une seule fois).
     */
    public function up(): void
    {
        Schema::table('account_invitations', function (Blueprint $table): void {
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('expiry_recorded_at')->nullable();
            $table->foreignUuid('person_id')->nullable()->constrained('people')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('account_invitations', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('person_id');
            $table->dropColumn(['revoked_at', 'expiry_recorded_at']);
        });
    }
};
