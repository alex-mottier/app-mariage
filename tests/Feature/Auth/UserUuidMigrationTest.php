<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
 * Migration 2026_12_04_110000 : conversion d'une base déjà peuplée (ids entiers) vers des UUIDv7. Le test recrée l'état
 * d'avant (tables à clé entière), y met des données, rejoue la migration, puis vérifie le résultat. Les DDL sont dans
 * la transaction du test : tout est annulé à la fin.
 */

function legacyUserTables(): void
{
    foreach (['account_invitations', 'admin_totp_credentials', 'memberships', 'passkeys', 'sessions', 'users'] as $table) {
        Schema::dropIfExists($table);
    }

    Schema::create('users', function (Blueprint $table): void {
        $table->id();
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
        $table->foreignId('user_id')->nullable()->index();
        $table->string('ip_address', 45)->nullable();
        $table->text('user_agent')->nullable();
        $table->longText('payload');
        $table->integer('last_activity')->index();
    });
    Schema::create('passkeys', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('user_id')->constrained()->cascadeOnDelete();
        $table->string('name');
        $table->string('credential_id')->unique();
        $table->json('credential');
        $table->timestamp('last_used_at')->nullable();
        $table->timestamps();
    });
    Schema::create('memberships', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->foreignUuid('wedding_id')->constrained('weddings');
        $table->foreignId('user_id')->constrained()->cascadeOnDelete();
        $table->uuid('person_id')->nullable();
        $table->string('preset', 32);
        $table->timestamps();
        $table->unique(['wedding_id', 'user_id']);
    });
}

function seedLegacyData(): string
{
    $weddingId = (string) Str::uuid7();
    DB::table('weddings')->insert(['id' => $weddingId, 'slug' => 'legacy-'.Str::lower(Str::random(6))]);

    // Ids non contigus, comme sur une base qui a vécu.
    foreach ([3 => 'a', 5 => 'b', 9 => 'c'] as $id => $letter) {
        DB::table('users')->insert([
            'id' => $id, 'name' => $letter, 'email' => "{$letter}@example.com", 'password' => "hash-{$letter}",
            'remember_token' => "remember-{$letter}", 'two_factor_secret' => "secret-{$letter}", 'is_platform_admin' => false,
        ]);
    }
    foreach ([4 => 5, 6 => 9] as $passkeyId => $userId) {
        DB::table('passkeys')->insert(['id' => $passkeyId, 'user_id' => $userId, 'name' => 'k', 'credential_id' => "cid-{$passkeyId}", 'credential' => '{}']);
    }
    DB::table('memberships')->insert(['id' => (string) Str::uuid7(), 'wedding_id' => $weddingId, 'user_id' => 5, 'preset' => 'couple']);
    DB::table('sessions')->insert(['id' => 's1', 'user_id' => 5, 'payload' => 'p', 'last_activity' => 1]);

    return $weddingId;
}

function runUsersUuidMigration(): void
{
    (require base_path('database/migrations/2026_12_04_110000_convert_users_to_uuid.php'))->up();
}

it('converts a populated database without losing a row, and keeps new passkeys insertable', function (): void {
    legacyUserTables();
    $weddingId = seedLegacyData();

    runUsersUuidMigration();

    $users = DB::table('users')->orderBy('email')->get();
    expect($users->pluck('email')->all())->toBe(['a@example.com', 'b@example.com', 'c@example.com'])
        ->and($users->every(fn ($u) => Str::isUuid($u->id, 7)))->toBeTrue()
        ->and($users->pluck('password', 'email')->all())->toBe(['a@example.com' => 'hash-a', 'b@example.com' => 'hash-b', 'c@example.com' => 'hash-c'])
        ->and($users->firstWhere('email', 'b@example.com')->remember_token)->toBe('remember-b')
        ->and($users->firstWhere('email', 'b@example.com')->two_factor_secret)->toBe('secret-b');

    $b = $users->firstWhere('email', 'b@example.com')->id;
    $c = $users->firstWhere('email', 'c@example.com')->id;
    expect(DB::table('memberships')->where('wedding_id', $weddingId)->pluck('user_id')->all())->toBe([$b])
        ->and(DB::table('passkeys')->orderBy('credential_id')->pluck('user_id', 'credential_id')->all())->toBe(['cid-4' => $b, 'cid-6' => $c])
        ->and(DB::table('sessions')->count())->toBe(0);

    // R1 : la séquence de `passkeys.id` ne doit pas être en retard sur les lignes existantes (Postgres).
    foreach (['new-1', 'new-2', 'new-3', 'new-4'] as $credential) {
        DB::table('passkeys')->insert(['user_id' => $b, 'name' => 'n', 'credential_id' => $credential, 'credential' => '{}']);
    }
    expect(DB::table('passkeys')->count())->toBe(6);
});

it('leaves the initial state intact when the conversion fails midway', function (): void {
    legacyUserTables();
    seedLegacyData();

    DB::listen(function ($query): void {
        if (str_contains($query->sql, 'into "memberships"')) {
            throw new RuntimeException('injected failure');
        }
    });

    expect(fn () => runUsersUuidMigration())->toThrow(RuntimeException::class, 'injected failure');

    $type = collect(Schema::getColumns('users'))->firstWhere('name', 'id')['type_name'];
    expect(preg_match('/int/i', $type))->toBe(1)
        ->and(DB::table('users')->count())->toBe(3)
        ->and(DB::table('passkeys')->count())->toBe(2)
        ->and(DB::table('memberships')->count())->toBe(1)
        ->and(DB::table('sessions')->count())->toBe(1);
});

it('ignores an identifier that is not a UUID (old remember cookie, old session) instead of failing', function (): void {
    $user = User::factory()->create(['remember_token' => 'tok']);
    $provider = Auth::createUserProvider('users');

    expect($provider->retrieveById('1'))->toBeNull()
        ->and($provider->retrieveById(1))->toBeNull()
        ->and($provider->retrieveByToken('1', 'tok'))->toBeNull()
        ->and($provider->retrieveById($user->id)?->is($user))->toBeTrue()
        ->and($provider->retrieveByToken($user->id, 'tok')?->is($user))->toBeTrue()
        ->and($provider->retrieveByToken($user->id, 'wrong'))->toBeNull();
});

// m29 : the cookie is encrypted with the app key, as a browser would send it, so it reaches the user provider. The fix of
// 18c answers "unknown" without querying `users`; the stock Eloquent provider would query it (a 500 on Postgres).
it('serves pages to a visitor holding an old integer remember cookie', function (): void {
    $cookie = Auth::guard('web')->getRecallerName();
    $hash = hash_hmac('sha256', 'tok', 'x');
    $userQueries = [];
    DB::listen(function ($query) use (&$userQueries): void {
        if (preg_match('/from\s+"?users"?/i', $query->sql) === 1) {
            $userQueries[] = $query->sql;
        }
    });

    $this->withCookie($cookie, "1|tok|{$hash}")
        ->get(route('login'))
        ->assertOk();

    expect($userQueries)->toBe([]);
    $this->assertGuest();
});
