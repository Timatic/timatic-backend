<?php

use App\Models\Activity;
use App\Models\Entry;
use App\Models\EntrySuggestion;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\Request;
use Saloon\Http\Response;
use Timatic\GoogleCalendar\GoogleProduct;
use Timatic\GoogleCalendar\Models\GoogleCalendarConnection;
use Timatic\GoogleCalendar\Models\GoogleMeetConnection;
use Timatic\GoogleCalendar\Requests\ExchangeCodeRequest;
use Timatic\GoogleCalendar\Requests\ListConferenceRecordsRequest;
use Timatic\GoogleCalendar\Requests\ListEventsRequest;
use Timatic\GoogleCalendar\Services\MeetCallService;

uses(RefreshDatabase::class);

afterEach(function () {
    MockClient::destroyGlobal();
});

it('asks google for calendar access on its own rather than at login', function () {
    config([
        'google_calendar.client_id' => 'a-client-id',
        'google_calendar.redirect' => 'https://api.timatic.test/google-calendar/callback',
    ]);

    $user = User::factory()->create();

    $url = URL::temporarySignedRoute('google_calendar.connect', now()->addMinutes(5), ['user' => $user->id]);

    $location = (string) $this->get($url)->headers->get('Location');

    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

    expect($location)->toStartWith('https://accounts.google.com/o/oauth2/v2/auth?')
        ->and($query['scope'])->toBe('https://www.googleapis.com/auth/calendar.events.readonly')
        ->and($query['access_type'])->toBe('offline')
        ->and($query['redirect_uri'])->toBe('https://api.timatic.test/google-calendar/callback')
        ->and(Cache::get(GoogleProduct::Calendar->stateCacheKey($query['state'])))->toBe($user->id);
});

it('refuses a connect url without a valid signature', function (string $connectRoute) {
    $user = User::factory()->create();

    $this->get(route($connectRoute, ['user' => $user->id]))->assertForbidden();
})->with(['google_calendar.connect', 'google_meet.connect']);

it('stores the calendar tokens the user granted', function () {
    config(['app.frontend_url' => 'https://app.timatic.test']);

    $user = User::factory()->create();

    Cache::put(GoogleProduct::Calendar->stateCacheKey('a-nonce'), $user->id);

    MockClient::global([
        ExchangeCodeRequest::class => MockResponse::make([
            'access_token' => 'an-access-token',
            'refresh_token' => 'a-refresh-token',
            'expires_in' => 3600,
        ]),
        ListEventsRequest::class => MockResponse::make(['items' => []]),
    ]);

    $this->get(route('google_calendar.callback', ['code' => 'a-code', 'state' => 'a-nonce']))
        ->assertRedirect('https://app.timatic.test/');

    $connection = GoogleCalendarConnection::sole();

    expect($connection->user_id)->toBe($user->id)
        ->and($connection->refresh_token)->toBe('a-refresh-token')
        ->and($connection->access_token)->toBe('an-access-token');
});

it('fetches the events of the past 30 days once the calendar is connected', function () {
    $user = User::factory()->create();

    Cache::put(GoogleProduct::Calendar->stateCacheKey('a-nonce'), $user->id);

    MockClient::global([
        ExchangeCodeRequest::class => MockResponse::make([
            'access_token' => 'an-access-token',
            'refresh_token' => 'a-refresh-token',
            'expires_in' => 3600,
        ]),
        ListEventsRequest::class => MockResponse::make([
            'items' => [
                [
                    'id' => 'google-event-1',
                    'status' => 'confirmed',
                    'summary' => 'Kick-off',
                    'start' => ['dateTime' => now()->subDays(29)->toRfc3339String()],
                    'end' => ['dateTime' => now()->subDays(29)->addHour()->toRfc3339String()],
                ],
            ],
        ]),
    ]);

    $this->get(route('google_calendar.callback', ['code' => 'a-code', 'state' => 'a-nonce']));

    expect(Event::sole()->title)->toBe('Kick-off')
        ->and(Event::sole()->user_id)->toBe($user->id);
});

it('leaves the calendar unconnected when the user declines at google', function () {
    config(['app.frontend_url' => 'https://app.timatic.test']);

    $this->get(route('google_calendar.callback', ['error' => 'access_denied']))
        ->assertRedirect('https://app.timatic.test/');

    expect(GoogleCalendarConnection::count())->toBe(0);
});

it('returns to the frontend without a connection when google refuses a replayed code', function () {
    config(['app.frontend_url' => 'https://app.timatic.test']);

    Cache::put(GoogleProduct::Calendar->stateCacheKey('a-nonce'), User::factory()->create()->id);

    MockClient::global([
        ExchangeCodeRequest::class => MockResponse::make(['error' => 'invalid_grant'], 400),
    ]);

    $this->get(route('google_calendar.callback', ['code' => 'a-used-code', 'state' => 'a-nonce']))
        ->assertRedirect('https://app.timatic.test/');

    expect(GoogleCalendarConnection::count())->toBe(0);
});

it('keeps the refresh token it holds when google leaves it out on a reconnect', function () {
    $connection = GoogleCalendarConnection::factory()->create(['refresh_token' => 'the-first-refresh-token']);

    Cache::put(GoogleProduct::Calendar->stateCacheKey('a-nonce'), $connection->user_id);

    MockClient::global([
        ExchangeCodeRequest::class => MockResponse::make([
            'access_token' => 'a-new-access-token',
            'expires_in' => 3600,
        ]),
    ]);

    $this->get(route('google_calendar.callback', ['code' => 'a-code', 'state' => 'a-nonce']));

    expect($connection->refresh()->refresh_token)->toBe('the-first-refresh-token')
        ->and($connection->access_token)->toBe('a-new-access-token');
});

it('asks google for access to meet calls separately from the calendar', function () {
    $user = User::factory()->create();

    $url = URL::temporarySignedRoute('google_meet.connect', now()->addMinutes(5), ['user' => $user->id]);

    parse_str((string) parse_url((string) $this->get($url)->headers->get('Location'), PHP_URL_QUERY), $query);

    expect($query['scope'])->toBe('openid https://www.googleapis.com/auth/meetings.space.readonly')
        ->and(Cache::get(GoogleProduct::Meet->stateCacheKey($query['state'])))->toBe($user->id);
});

it('stores who the user is at google and fetches the calls of the past 30 days once meet is connected', function () {
    $this->travelTo('2026-12-14 12:00:00');
    $user = User::factory()->create();

    Cache::put(GoogleProduct::Meet->stateCacheKey('a-nonce'), $user->id);

    $mockClient = MockClient::global([
        ExchangeCodeRequest::class => MockResponse::make([
            'access_token' => 'an-access-token',
            'refresh_token' => 'a-refresh-token',
            'expires_in' => 3600,
            'id_token' => 'header.'.rtrim(strtr(base64_encode('{"sub":"222"}'), '+/', '-_'), '=').'.signature',
        ]),
        ListConferenceRecordsRequest::class => MockResponse::make([]),
    ]);

    $this->get(route('google_calendar.callback', ['code' => 'a-code', 'state' => 'a-nonce']));

    $connection = GoogleMeetConnection::sole();

    expect($connection->user_id)->toBe($user->id)
        ->and($connection->google_user_id)->toBe('222')
        ->and($connection->refresh_token)->toBe('a-refresh-token')
        ->and(GoogleCalendarConnection::count())->toBe(0);

    $mockClient->assertSent(fn (Request $request, Response $response): bool => $request instanceof ListConferenceRecordsRequest
        && $response->getPendingRequest()->query()->get('filter') === 'end_time>="2026-11-14T12:00:00Z"');
});

it('names the calls stored before the calendar was connected', function () {
    $this->travelTo('2026-12-14 12:00:00');
    $meetConnection = GoogleMeetConnection::factory()->create(['google_user_id' => '222']);
    $storedCall = [
        'user_id' => $meetConnection->user_id,
        'source_id' => MeetCallService::SOURCE_ID,
        'event_type_id' => MeetCallService::EVENT_TYPE_MEETING_ATTENDED,
        'external_id' => 'abc-defg-hij',
        'title' => null,
        'meta_data' => ['conferenceRecord' => 'conferenceRecords/sync'],
    ];
    $unbookedCall = Event::factory()->create([...$storedCall, 'started_at' => '2026-12-01 09:02:00', 'ended_at' => '2026-12-01 09:20:00']);
    $bookedCall = Event::factory()->create([...$storedCall, 'started_at' => '2026-12-01 09:40:00', 'ended_at' => '2026-12-01 09:58:00']);
    $suggestion = EntrySuggestion::factory()->create(['user_id' => $meetConnection->user_id]);
    $bookedCall->activities()->sync(Activity::factory()->create(['user_id' => $meetConnection->user_id, 'entry_suggestion_id' => $suggestion->id]));
    Entry::factory()->create(['entry_suggestion_id' => $suggestion->id]);

    Cache::put(GoogleProduct::Calendar->stateCacheKey('a-nonce'), $meetConnection->user_id);

    MockClient::global([
        ExchangeCodeRequest::class => MockResponse::make(['access_token' => 'an-access-token', 'refresh_token' => 'a-refresh-token', 'expires_in' => 3600]),
        ListConferenceRecordsRequest::class => MockResponse::make(['conferenceRecords' => [['name' => 'conferenceRecords/sync', 'space' => 'spaces/sync']]]),
        ListEventsRequest::class => MockResponse::make(['items' => [[
            'id' => 'weekly-sync',
            'summary' => 'Weekly sync',
            'start' => ['dateTime' => '2026-12-01T09:00:00Z'],
            'end' => ['dateTime' => '2026-12-01T10:00:00Z'],
            'conferenceData' => ['conferenceId' => 'abc-defg-hij'],
        ]]]),
    ]);

    $this->get(route('google_calendar.callback', ['code' => 'a-code', 'state' => 'a-nonce']));

    $calls = Event::where('source_id', MeetCallService::SOURCE_ID)->orderBy('started_at')->get();

    expect($calls->pluck('title')->all())->toBe(['Weekly sync', null])
        ->and($calls->first()->ended_at->toIso8601ZuluString())->toBe('2026-12-01T09:20:00Z')
        ->and($calls->first()->meta_data)->toBe(['conferenceRecord' => 'conferenceRecords/sync'])
        ->and($calls->last()->id)->toBe($bookedCall->id)
        ->and(Event::find($unbookedCall->id))->toBeNull();
});
