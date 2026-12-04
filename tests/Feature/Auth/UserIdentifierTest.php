<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
 * « UUIDv7 partout » (18c) : l'identifiant d'un compte est un UUIDv7, comme toute clé du dépôt, et toute colonne qui
 * désigne un compte (`user_id`, `*_user_id`) a le même type. Une future table (audit, grants, invitations) qui
 * déclarerait `foreignId('user_id')` fait échouer ce test.
 */

it('gives an account a UUIDv7 id, never exposed to the front', function (): void {
    $user = User::factory()->create();

    expect($user->id)->toBeString()
        ->and(Str::isUuid($user->id, 7))->toBeTrue()
        ->and($user->fresh()->id)->toBe($user->id)
        ->and($user->getKeyType())->toBe('string')
        ->and($user->getIncrementing())->toBeFalse();
});

it('creates accounts with distinct, time-ordered ids', function (): void {
    $ids = User::factory()->count(3)->create()->pluck('id')->all();

    $sorted = $ids;
    sort($sorted, SORT_STRING);

    // m27 : l'ordre de création est l'ordre lexicographique des ids (UUIDv7 monotone), pas seulement leur unicité.
    expect(array_unique($ids))->toHaveCount(3)
        ->and($ids)->toBe($sorted);
});

it('has no integer column that points to an account', function (): void {
    $accountColumns = [];

    foreach (Schema::getTables() as $table) {
        $name = $table['name'];
        $columns = Schema::getColumns($name);
        $names = array_column($columns, 'name');

        foreach ($columns as $column) {
            $column = $column['name'];
            $isNamedForAccount = $column === 'user_id' || str_ends_with($column, '_user_id');
            $isUsersKey = $name === 'users' && $column === 'id';
            // Relation polymorphe : `<x>_id` accompagné de `<x>_type` (notifiable, causer, auditable...).
            $isMorphKey = str_ends_with($column, '_id') && in_array(substr($column, 0, -3).'_type', $names, true);

            if ($isNamedForAccount || $isUsersKey || $isMorphKey) {
                $accountColumns["{$name}.{$column}"] = $column;
            }
        }

        // Toute clé étrangère vers `users`, quel que soit le nom de la colonne (`created_by`, `owner_id`...).
        foreach (Schema::getForeignKeys($name) as $foreignKey) {
            if ($foreignKey['foreign_table'] === 'users') {
                foreach ($foreignKey['columns'] as $column) {
                    $accountColumns["{$name}.{$column}"] = $column;
                }
            }
        }
    }

    expect(array_keys($accountColumns))->toContain('users.id', 'sessions.user_id', 'passkeys.user_id', 'memberships.user_id');

    foreach (array_keys($accountColumns) as $qualified) {
        [$table, $column] = explode('.', $qualified);
        $type = collect(Schema::getColumns($table))->firstWhere('name', $column)['type_name'];

        expect(preg_match('/int|serial/i', $type))->toBe(0, "{$qualified} is an integer column ({$type})");
    }
});

it('keeps the account foreign keys enforced (cascade on delete)', function (): void {
    $user = User::factory()->create();
    DB::table('passkeys')->insert([
        'user_id' => $user->id, 'name' => 'key', 'credential_id' => 'cid', 'credential' => '{}',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    // Savepoint : sur Postgres, une erreur SQL avorterait sinon la transaction du test.
    expect(fn () => DB::transaction(fn () => DB::table('passkeys')->insert([
        'user_id' => (string) Str::uuid7(), 'name' => 'orphan', 'credential_id' => 'cid2', 'credential' => '{}',
    ])))->toThrow(QueryException::class);

    $user->delete();

    expect(DB::table('passkeys')->count())->toBe(0);
});
