<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tâche 23a1 (S11, m251) : le secret TOTP de la console plateforme, dans sa propre table. Les colonnes Fortify
     * `users.two_factor_*` restent celles du back-office (`app.`), que l'utilisateur peut activer, désactiver ou
     * réinitialiser ; le second facteur de la console ne s'y confond jamais. Table de la plateforme, pas d'un mariage
     * (comme `users`) : ni `wedding_id` ni scope. `secret` est chiffré par le modèle ; `confirmed_at` nul = activation
     * commencée, console encore fermée.
     */
    public function up(): void
    {
        Schema::create('admin_totp_credentials', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('secret');
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_totp_credentials');
    }
};
