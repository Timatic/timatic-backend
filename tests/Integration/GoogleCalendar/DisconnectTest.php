<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Tests\Concerns\LoginUser;
use Timatic\GoogleCalendar\Models\GoogleCalendarConnection;
use Timatic\GoogleCalendar\Models\GoogleMeetConnection;
use Timatic\GoogleCalendar\OAuthService;
use Timatic\GoogleCalendar\Requests\RevokeTokenRequest;

uses(LoginUser::class);

uses(RefreshDatabase::class);

afterEach(function () {
    MockClient::destroyGlobal();
});

it('revokes the grant at google and forgets the tokens', function () {
    $connection = GoogleCalendarConnection::factory()->create(['refresh_token' => 'test-refresh-token']);

    $mock = MockClient::global([
        RevokeTokenRequest::class => MockResponse::make([], 200),
    ]);

    app(OAuthService::class)->disconnect($connection);

    $mock->assertSent(function (RevokeTokenRequest $request): bool {
        return $request->body()->all() === ['token' => 'test-refresh-token'];
    });

    expect(GoogleCalendarConnection::count())->toBe(0);
});

it('forgets the tokens even when google refuses the revocation', function () {
    $connection = GoogleCalendarConnection::factory()->create(['refresh_token' => 'test-refresh-token']);

    MockClient::global([
        RevokeTokenRequest::class => MockResponse::make(['error' => 'invalid_token'], 400),
    ]);

    app(OAuthService::class)->disconnect($connection);

    expect(GoogleCalendarConnection::count())->toBe(0);
});

it('leaves the grant at google standing while the user still has another google connection', function () {
    $connection = GoogleMeetConnection::factory()->create();
    GoogleCalendarConnection::factory()->create(['user_id' => $connection->user_id]);

    $mock = MockClient::global([
        RevokeTokenRequest::class => MockResponse::make([], 200),
    ]);

    app(OAuthService::class)->disconnect($connection);

    $mock->assertNotSent(RevokeTokenRequest::class);

    expect(GoogleMeetConnection::count())->toBe(0)
        ->and(GoogleCalendarConnection::count())->toBe(1);
});

it('disconnects google calendar and google meet of a user who is deleted', function () {
    $this->loginUser(permissions: ['users.delete']);
    $connection = GoogleCalendarConnection::factory()->create(['refresh_token' => 'test-refresh-token']);
    GoogleMeetConnection::factory()->create(['user_id' => $connection->user_id, 'refresh_token' => 'test-refresh-token']);

    $mock = MockClient::global([
        RevokeTokenRequest::class => MockResponse::make([], 200),
    ]);

    $this->deleteJson("users/{$connection->user_id}")->assertNoContent();

    $mock->assertSent(function (RevokeTokenRequest $request): bool {
        return $request->body()->all() === ['token' => 'test-refresh-token'];
    });

    expect(GoogleCalendarConnection::count())->toBe(0)
        ->and(GoogleMeetConnection::count())->toBe(0);
});
