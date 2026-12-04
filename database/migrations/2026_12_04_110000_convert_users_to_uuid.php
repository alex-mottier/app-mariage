<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * `users.id` passe d'un entier à un UUIDv7 (règle « UUIDv7 partout »), avec toutes les clés qui y pointent :
     * `memberships.user_id` et `passkeys.user_id` (clés étrangères), `sessions.user_id` (index seul).
     *
     * Conversion réelle, sans perte, sur une base déjà migrée : les comptes, les passkeys et les appartenances sont
     * lus, les tables sont recréées avec la clé en `uuid`, puis les lignes sont réinsérées avec le nouvel identifiant
     * (correspondance ancien id vers UUIDv7, dans l'ordre des anciens ids). Les sessions sont vidées : leur charge
     * utile contient l'ancien identifiant, chaque compte se reconnecte une fois. `password_reset_tokens` est indexée
     * par e-mail et `jobs`/`cache` ne portent aucun compte : rien à convertir. Pas de table `notifications` ni
     * `personal_access_tokens` à cette date.
     *
     * `passkeys.id` n'est pas réinsérée : la base génère les nouveaux (aucune table ne le référence) ; sinon la séquence
     * Postgres repartirait de 1 et la prochaine passkey échouerait sur une clé en double.
     *
     * Les lectures et écritures passent par `DB::table` : ce sont des tables sans portée mariage (`users`, `passkeys`) ou
     * des lignes à restituer à l'identique (`memberships`, hors modèles pour ne pas déclencher leurs gardes d'écriture).
     */
    public function up(): void
    {
        // SQLite n'enveloppe pas le DDL d'une migration dans une transaction : sans ceci, un échec en cours de route
        // laisserait des tables recréées et vides. Sur Postgres, la transaction du migrateur est déjà là (point de reprise).
        DB::transaction(function (): void {
            $users = DB::table('users')->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all();
            $passkeys = DB::table('passkeys')->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all();
            $memberships = DB::table('memberships')->get()->map(fn (object $row): array => (array) $row)->all();

            /** @var array<int|string, string> $uuids ancien id => UUIDv7 */
            $uuids = [];
            foreach ($users as $user) {
                $uuids[$user['id']] = (string) Str::uuid7();
            }

            Schema::dropIfExists('memberships');
            Schema::dropIfExists('passkeys');
            Schema::dropIfExists('sessions');
            Schema::dropIfExists('users');

            Schema::create('users', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->string('name');
                $table->string('email')->unique();
                $table->timestamp('email_verified_at')->nullable();
                $table->string('password');
                $table->text('two_factor_secret')->nullable();
                $table->text('two_factor_recovery_codes')->nullable();
                $table->timestamp('two_factor_confirmed_at')->nullable();
                $table->rememberToken();
                $table->timestamps();
                $table->boolean('is_platform_admin')->default(false);
            });

            Schema::create('sessions', function (Blueprint $table): void {
                $table->string('id')->primary();
                $table->foreignUuid('user_id')->nullable()->index();
                $table->string('ip_address', 45)->nullable();
                $table->text('user_agent')->nullable();
                $table->longText('payload');
                $table->integer('last_activity')->index();
            });

            Schema::create('passkeys', function (Blueprint $table): void {
                $table->id();
                $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
                $table->string('name');
                $table->string('credential_id')->unique();
                $table->json('credential');
                $table->timestamp('last_used_at')->nullable();
                $table->timestamps();

                $table->index('user_id');
            });

            Schema::create('memberships', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->foreignUuid('wedding_id')->constrained('weddings');
                $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
                $table->uuid('person_id')->nullable();
                $table->string('preset', 32);
                $table->timestamps();

                $table->unique(['wedding_id', 'user_id']);
                $table->unique(['wedding_id', 'person_id']);
                $table->index('user_id');
                $table->foreign(['wedding_id', 'person_id'])->references(['wedding_id', 'id'])->on('people');
            });

            foreach ($users as $user) {
                DB::table('users')->insert([...$user, 'id' => $uuids[$user['id']]]);
            }

            foreach ($passkeys as $passkey) {
                DB::table('passkeys')->insert([...Arr::except($passkey, 'id'), 'user_id' => $uuids[$passkey['user_id']]]);
            }

            foreach ($memberships as $membership) {
                DB::table('memberships')->insert([...$membership, 'user_id' => $uuids[$membership['user_id']]]);
            }
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Les identifiants UUIDv7 des comptes ne se reconvertissent pas en entiers : restaurer une sauvegarde.');
    }
};
