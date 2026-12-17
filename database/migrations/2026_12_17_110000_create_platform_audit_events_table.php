<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tâche 23a3 (S11, m252) : journal d'audit de la plateforme (connexions à la console), distinct de `audit_events` qui
     * reste rangé par mariage. Table globale, ni `wedding_id` ni scope, comme `users`. `user_id` n'est pas une clé
     * étrangère : la ligne survit à la suppression du compte (ajout seul). `context` ne porte que des jetons courts.
     */
    public function up(): void
    {
        Schema::create('platform_audit_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('action', 64);
            $table->uuid('user_id')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 200)->nullable();
            $table->json('context');
            $table->timestamp('created_at');

            $table->index(['action', 'created_at']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_audit_events');
    }
};
