<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('blocks unverified users from non-auth endpoints', function (string $method, string $uri) {
    $user = User::factory()->unverified()->create();
    test()->actingAs($user, 'api');

    $this->json($method, $uri)->assertForbidden();
})->with([
    ['GET', '/api/v1/projects'],
    ['GET', '/api/v1/members'],
    ['GET', '/api/v1/roles'],
    ['GET', '/api/v1/permissions'],
    ['GET', '/api/v1/activity-logs'],
]);

it('allows unverified users on auth endpoints', function () {
    $user = User::factory()->unverified()->create();
    test()->actingAs($user, 'api');

    $this->getJson('/api/v1/auth/me')->assertOk();
});
