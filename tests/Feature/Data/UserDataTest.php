<?php

declare(strict_types=1);

use App\Http\Data\UserData;
use App\Models\User;

it('exposes only the whitelisted user fields', function () {
    $user = User::factory()->unverified()->create();

    $data = UserData::fromModel($user)->toArray();

    expect($data)->toBe([
        'id' => $user->id,
        'name' => $user->name,
        'email' => $user->email,
        'emailVerified' => false,
    ]);
});
