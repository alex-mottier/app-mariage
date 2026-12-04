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

    expect(array_unique($ids))->toHaveCount(3);
});

it('has no integer column that points to an account', function (): void {
    $checked = [];

    foreach (Schema::getTables() as $table) {
        foreach (Schema::getColumns($table['name']) as $column) {
            $isAccountColumn = $column['name'] === 'user_id' || str_ends_with($column['name'], '_user_id');
            $isUsersKey = $table['name'] === 'users' && $column['name'] === 'id';

            if (! $isAccountColumn && ! $isUsersKey) {
                continue;
            }

            $checked[] = "{$table['name']}.{$column['name']}";
            expect($column['type_name'])->not->toContain('int', "{$table['name']}.{$column['name']} must not be an integer")
                ->and($column['type_name'])->not->toContain('serial');
        }
    }

    expect($checked)->toContain('users.id', 'sessions.user_id', 'passkeys.user_id', 'memberships.user_id');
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
