<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Un nom de groupe est unique par mariage sans tenir compte de la casse (m65) : `CreateGroup` le contrôle, mais deux
     * requêtes simultanées passaient ensemble. L'index d'expression `(wedding_id, lower(name))` est le dernier filet, sur
     * PostgreSQL comme sur SQLite (tests).
     */
    public function up(): void
    {
        DB::statement('CREATE UNIQUE INDEX groups_wedding_id_lower_name_unique ON groups (wedding_id, lower(name))');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX groups_wedding_id_lower_name_unique');
    }
};
