<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adresse postale d'un foyer (57a) : texte libre, facultatif, pour les envois papier. Une seule adresse par foyer.
     */
    public function up(): void
    {
        Schema::table('households', function (Blueprint $table): void {
            $table->string('address', 300)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('households', function (Blueprint $table): void {
            $table->dropColumn('address');
        });
    }
};
