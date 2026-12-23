<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tâche 23c1 (S19) : les appareils déjà vus d'un compte. Un navigateur porte un cookie aléatoire ; seule son empreinte
     * SHA-256 est gardée ici. Une connexion depuis un appareil absent de cette table envoie un e-mail d'alerte. Table de
     * la plateforme, pas d'un mariage (comme `users`) : un compte n'appartient à aucun mariage, donc ni `wedding_id` ni
     * scope.
     */
    public function up(): void
    {
        Schema::create('known_devices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64);
            $table->timestamp('last_seen_at');
            $table->timestamps();
            $table->unique(['user_id', 'token_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('known_devices');
    }
};
