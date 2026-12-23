<?php

use App\Models\ApiToken;
use App\Models\Integration;
use Tests\Concerns\LoginUser;
use Timatic\GoogleCalendar\Models\GoogleCalendarConnection;
use Timatic\GoogleCalendar\Models\GoogleMeetConnection;

uses(LoginUser::class);

it('lists a company managed integration as active once an admin set it up', function () {
    $this->loginUser();

    Integration::factory()->create([
        'type' => 'jira',
        'config' => ['access_token' => 'an-access-token', 'cloud_id' => 'a-cloud-id'],
    ]);

    $response = $this->getJson(route('suggestion-integrations.index'))->assertOk();

    $jira = collect($response->json('data'))->firstWhere('id', 'jira');

    expect($jira['attributes']['label'])->toEqual('Jira');
    expect($jira['attributes']['iconUrl'])->toEndWith('/icons/jira.svg');
    expect($jira['attributes']['isCompanyManaged'])->toBeTrue();
    expect($jira['attributes']['isActive'])->toBeTrue();
    expect($jira['attributes']['connectUrl'])->toBeNull();
});

it('lists a company managed integration as inactive until an admin finished its setup', function () {
    $this->loginUser();

    Integration::factory()->create([
        'type' => 'bitbucket',
        'config' => ['access_token' => 'an-access-token', 'workspace' => 'a-workspace'],
    ]);

    $response = $this->getJson(route('suggestion-integrations.index'))->assertOk();

    expect(collect($response->json('data'))->firstWhere('id', 'bitbucket')['attributes']['isActive'])->toBeFalse();
});

it('keeps bitbucket active while its webhook is installed and the tokens are gone', function () {
    $this->loginUser();

    Integration::factory()->create([
        'type' => 'bitbucket',
        'config' => ['workspace' => 'a-workspace', 'webhook_uuid' => '{uuid}', 'webhook_secret' => 'a-webhook-secret'],
    ]);

    $response = $this->getJson(route('suggestion-integrations.index'))->assertOk();

    expect(collect($response->json('data'))->firstWhere('id', 'bitbucket')['attributes']['isActive'])->toBeTrue();
});

it('hides a company managed integration that is not enabled', function () {
    $this->loginUser();

    $response = $this->getJson(route('suggestion-integrations.index'))->assertOk();

    expect(collect($response->json('data'))->pluck('id'))->not->toContain('bitbucket');
});

it('offers a signed link to connect google calendar', function () {
    $this->loginUser();

    Integration::factory()->create(['type' => 'google_calendar']);

    $response = $this->getJson(route('suggestion-integrations.index'))->assertOk();

    $calendar = collect($response->json('data'))->firstWhere('id', 'google_calendar');

    expect($calendar['attributes']['isCompanyManaged'])->toBeFalse();
    expect($calendar['attributes']['isActive'])->toBeFalse();
    expect($calendar['attributes']['connectUrl'])->toContain('signature=');
});

it('shows google calendar as active once the user connected it', function () {
    $user = $this->loginUser();

    Integration::factory()->create(['type' => 'google_calendar']);
    GoogleCalendarConnection::factory()->create(['user_id' => $user->id]);

    $response = $this->getJson(route('suggestion-integrations.index'))->assertOk();

    expect(collect($response->json('data'))->firstWhere('id', 'google_calendar')['attributes']['isActive'])->toBeTrue();
});

it('offers to install the chrome extension from the chrome web store', function () {
    $this->loginUser();

    $response = $this->getJson(route('suggestion-integrations.index'))->assertOk();

    $extension = collect($response->json('data'))->firstWhere('id', 'chrome_extension');

    expect($extension['attributes']['connectUrl'])->toStartWith('https://chromewebstore.google.com/detail/');
    expect($extension['attributes']['connectLabel'])->toEqual('Install');
});

it('shows the chrome extension as active once the user connected it', function () {
    $user = $this->loginUser();

    ApiToken::factory()->create(['user_id' => $user->id, 'client_id' => 'chrome-extension']);

    $response = $this->getJson(route('suggestion-integrations.index'))->assertOk();

    expect(collect($response->json('data'))->firstWhere('id', 'chrome_extension')['attributes']['isActive'])->toBeTrue();
});

it('offers google meet as a source of its own next to a connected calendar', function () {
    $user = $this->loginUser();

    Integration::factory()->create(['type' => 'google_calendar']);
    Integration::factory()->create(['type' => 'google_meet']);
    GoogleCalendarConnection::factory()->create(['user_id' => $user->id]);

    $response = $this->getJson(route('suggestion-integrations.index'))->assertOk();

    $meet = collect($response->json('data'))->firstWhere('id', 'google_meet');

    expect($meet['attributes']['label'])->toBe('Google Meet');
    expect($meet['attributes']['iconUrl'])->toEndWith('/icons/google_meet.svg');
    expect($meet['attributes']['isActive'])->toBeFalse();
    expect($meet['attributes']['connectUrl'])->toContain('/google-meet/connect/');
});

it('shows google meet as active once the user connected it', function () {
    $user = $this->loginUser();

    Integration::factory()->create(['type' => 'google_meet']);
    GoogleMeetConnection::factory()->create(['user_id' => $user->id]);

    $response = $this->getJson(route('suggestion-integrations.index'))->assertOk();

    expect(collect($response->json('data'))->firstWhere('id', 'google_meet')['attributes']['isActive'])->toBeTrue();
});
