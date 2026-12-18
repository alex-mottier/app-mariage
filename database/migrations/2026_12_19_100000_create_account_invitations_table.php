<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Liens d'accès à usage unique (22c1, S1, S11) : un compte connecté qui ouvre le lien rejoint le mariage avec le
     * préréglage du lien. Le jeton (128 bits) n'est jamais stocké ni relisible : seule son empreinte SHA-256
     * (`token_hash`, unique) sert à le retrouver. Un lien consommé ou expiré garde sa ligne (trace de qui a rejoint).
     */
    public function up(): void
    {
        Schema::create('account_invitations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('wedding_id')->constrained('weddings');
            $table->string('token_hash', 64)->unique();
            $table->string('preset', 32);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->foreignUuid('consumed_by')->nullable()->constrained('users');
            $table->foreignUuid('created_by')->constrained('users');
            $table->timestamps();

            $table->index(['wedding_id', 'consumed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_invitations');
    }
};
