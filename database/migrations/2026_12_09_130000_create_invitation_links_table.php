<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Liens d'invitation d'un foyer (tâche 28a, S2). Le jeton (128 bits) n'est jamais stocké lisible : `token_hash` (SHA-256,
     * recherche par la résolution du jeton) et `token_encrypted` (chiffré, pour que les mariés puissent copier le lien à
     * nouveau). Un lien révoqué ou remplacé garde sa ligne (`revoked_at`) ; au plus un lien actif par foyer (index unique
     * partiel). Clé étrangère composite : le foyer est du même mariage.
     */
    public function up(): void
    {
        Schema::create('invitation_links', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('wedding_id')->constrained('weddings');
            $table->uuid('household_id');
            $table->string('token_hash', 64)->unique();
            $table->text('token_encrypted');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->foreign(['wedding_id', 'household_id'])->references(['wedding_id', 'id'])->on('households')->cascadeOnDelete();
            $table->index(['wedding_id', 'household_id']);
        });

        DB::statement('CREATE UNIQUE INDEX invitation_links_one_active_per_household ON invitation_links (household_id) WHERE revoked_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('invitation_links');
    }
};
