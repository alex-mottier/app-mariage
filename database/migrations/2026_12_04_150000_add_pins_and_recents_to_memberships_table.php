<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Mariages épinglés et récents **par compte** (tâche 18e), portés par l'appartenance : une ligne par couple
     * (mariage, compte), déjà isolée par le contexte du mariage. Un mariage dont l'appartenance disparaît disparaît avec
     * elle des épinglés et des récents, sans table de plus qui traverse les mariages. `pinned_at` donne l'ordre des
     * épinglés (le plus ancien d'abord) ; `last_opened_at` celui des récents (le plus récent d'abord).
     */
    public function up(): void
    {
        Schema::table('memberships', function (Blueprint $table): void {
            $table->timestamp('pinned_at', 6)->nullable();
            $table->timestamp('last_opened_at', 6)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('memberships', function (Blueprint $table): void {
            $table->dropColumn(['pinned_at', 'last_opened_at']);
        });
    }
};
