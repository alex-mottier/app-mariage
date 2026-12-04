<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * De quoi reconnaître un mariage dans le shell (tâche 18d) : prénoms des deux mariés et date, tous facultatifs (la
     * date peut être « à définir »). La console plateforme les écrit à la création (tâche 22). Colonnes de la table
     * racine `weddings` : pas de `wedding_id`, pas d'index (liste lue par compte, quelques dizaines de lignes).
     */
    public function up(): void
    {
        Schema::table('weddings', function (Blueprint $table): void {
            $table->string('partner_one', 80)->nullable();
            $table->string('partner_two', 80)->nullable();
            $table->date('wedding_date')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('weddings', function (Blueprint $table): void {
            $table->dropColumn(['partner_one', 'partner_two', 'wedding_date']);
        });
    }
};
