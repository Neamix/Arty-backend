<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Modules\UserManagement\Models\Otp;

uses(RefreshDatabase::class);

it('resets password only with the verified otp', function () {
    $user = User::factory()->create(['email' => 'reset@example.com']);

    $this->postJson('/api/v1/auth/password/forgot', ['email' => $user->email])
        ->assertOk()
        ->assertJson(['status' => true]);

    $code = Otp::where('email', $user->email)->latest('id')->value('otp');

    $this->postJson('/api/v1/auth/password/verify', ['email' => $user->email, 'otp' => $code])
        ->assertOk();

    // wrong otp must not reset
    $this->postJson('/api/v1/auth/password/reset', [
        'email' => $user->email,
        'otp' => '000000',
        'password' => 'NewPass123',
        'password_confirmation' => 'NewPass123',
    ])->assertStatus(422);

    $this->postJson('/api/v1/auth/password/reset', [
        'email' => $user->email,
        'otp' => $code,
        'password' => 'NewPass123',
        'password_confirmation' => 'NewPass123',
    ])->assertOk()->assertJson(['status' => true]);

    expect(Hash::check('NewPass123', $user->fresh()->password))->toBeTrue()
        ->and(Otp::where('email', $user->email)->count())->toBe(0);
});
