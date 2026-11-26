<?php

use App\Models\User;

test('there is no open sign-up: accounts are created by staff or by paying', function () {
    $this->postJson('/register', [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertNotFound();

    expect(User::query()->count())->toBe(0);
});
