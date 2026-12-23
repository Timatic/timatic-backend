<?php

use App\Jobs\RebuildUserDay;
use App\Models\Event;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Saloon\Exceptions\Request\RequestException;
use Saloon\Exceptions\Request\Statuses\ForbiddenException;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;
use Saloon\Http\Request;
use Saloon\Http\Response;
use Timatic\GoogleCalendar\Jobs\StoreMeetCallJob;
use Timatic\GoogleCalendar\Models\GoogleCalendarConnection;
use Timatic\GoogleCalendar\Models\GoogleMeetConnection;
use Timatic\GoogleCalendar\Requests\GetSpaceRequest;
use Timatic\GoogleCalendar\Requests\ListConferenceRecordsRequest;
use Timatic\GoogleCalendar\Requests\ListEventsRequest;
use Timatic\GoogleCalendar\Requests\ListParticipantSessionsRequest;
use Timatic\GoogleCalendar\Requests\ListParticipantsRequest;

uses(RefreshDatabase::class);

afterEach(function () {
    MockClient::destroyGlobal();
});

it('stores every session of the user in a call, named after its calendar item', function () {
    Integration::factory()->create(['type' => 'google_meet']);
    $this->travelTo('2026-12-14 12:00:00');
    $connection = GoogleMeetConnection::factory()->create(['google_user_id' => '222']);
    GoogleCalendarConnection::factory()->create(['user_id' => $connection->user_id]);

    $mockClient = MockClient::global([
        ListConferenceRecordsRequest::class => MockResponse::make(['conferenceRecords' => [
            ['name' => 'conferenceRecords/sync', 'space' => 'spaces/sync', 'startTime' => '2026-12-14T09:00:00Z', 'endTime' => '2026-12-14T10:00:00Z'],
        ]]),
        ListParticipantsRequest::class => MockResponse::make(['participants' => [
            ['name' => 'conferenceRecords/sync/participants/phone', 'phoneUser' => ['displayName' => 'Phone']],
            ['name' => 'conferenceRecords/sync/participants/colleague', 'signedinUser' => ['user' => 'users/111', 'displayName' => 'Colleague']],
            ['name' => 'conferenceRecords/sync/participants/me', 'signedinUser' => ['user' => 'users/222', 'displayName' => 'Me']],
        ]]),
        ListParticipantSessionsRequest::class => MockResponse::make(['participantSessions' => [
            ['name' => 'second', 'startTime' => '2026-12-14T09:40:00.654321Z', 'endTime' => '2026-12-14T09:58:00.123456Z'],
            ['name' => 'first', 'startTime' => '2026-12-14T09:02:00.123456Z', 'endTime' => '2026-12-14T09:20:00.654321Z'],
        ]]),
        GetSpaceRequest::class => MockResponse::make(['name' => 'spaces/sync', 'meetingCode' => 'abc-defg-hij']),
        ListEventsRequest::class => MockResponse::make(['items' => [[
            'id' => 'weekly-sync_20261214T090000Z',
            'summary' => 'Weekly sync',
            'start' => ['dateTime' => '2026-12-14T09:00:00Z'],
            'end' => ['dateTime' => '2026-12-14T10:00:00Z'],
            'conferenceData' => ['conferenceId' => 'abc-defg-hij'],
        ]]]),
    ]);

    $this->artisan('google-meet:sync')->assertSuccessful();

    $events = Event::orderBy('started_at')->get();

    expect($events)->toHaveCount(2)
        ->and($events->pluck('user_id')->unique()->all())->toEqual([$connection->user_id])
        ->and($events->pluck('source_id')->unique()->all())->toBe([StoreMeetCallJob::SOURCE_ID])
        ->and($events->pluck('event_type_id')->unique()->all())->toBe([StoreMeetCallJob::EVENT_TYPE_MEETING_ATTENDED])
        ->and($events->pluck('external_id')->unique()->all())->toBe(['abc-defg-hij'])
        ->and($events->pluck('title')->unique()->all())->toBe(['Weekly sync'])
        ->and($events->map(fn (Event $event): string => $event->started_at->toIso8601ZuluString())->all())->toBe(['2026-12-14T09:02:00Z', '2026-12-14T09:40:00Z'])
        ->and($events->map(fn (Event $event): string => $event->ended_at->toIso8601ZuluString())->all())->toBe(['2026-12-14T09:20:00Z', '2026-12-14T09:58:00Z']);

    $mockClient->assertSent(fn (Request $request, Response $response): bool => $request instanceof ListConferenceRecordsRequest
        && $response->getPendingRequest()->query()->get('filter') === 'end_time>="2026-12-13T12:00:00Z"');
    $mockClient->assertSent(fn (Request $request): bool => $request instanceof ListParticipantSessionsRequest
        && $request->resolveEndpoint() === '/conferenceRecords/sync/participants/me/participantSessions');
});

it('names a call after the other participants when the user did not connect their calendar', function () {
    Integration::factory()->create(['type' => 'google_meet']);
    $this->travelTo('2026-12-14 12:00:00');
    $connection = GoogleMeetConnection::factory()->create(['google_user_id' => '222']);

    MockClient::global([
        ListConferenceRecordsRequest::class => MockResponse::make(['conferenceRecords' => [['name' => 'conferenceRecords/sync', 'space' => 'spaces/sync']]]),
        ListParticipantsRequest::class => MockResponse::make(['participants' => [
            ['name' => 'conferenceRecords/sync/participants/me', 'signedinUser' => ['user' => 'users/222', 'displayName' => 'Me']],
            ['name' => 'conferenceRecords/sync/participants/colleague', 'signedinUser' => ['user' => 'users/111', 'displayName' => 'Anna']],
            ['name' => 'conferenceRecords/sync/participants/guest', 'anonymousUser' => ['displayName' => 'Bob']],
            ['name' => 'conferenceRecords/sync/participants/guest-rejoined', 'anonymousUser' => ['displayName' => 'Bob']],
            ['name' => 'conferenceRecords/sync/participants/phone', 'phoneUser' => ['displayName' => 'Carol']],
        ]]),
        ListParticipantSessionsRequest::class => MockResponse::make(['participantSessions' => [['startTime' => '2026-12-14T09:02:00Z', 'endTime' => '2026-12-14T09:20:00Z']]]),
        GetSpaceRequest::class => MockResponse::make(['meetingCode' => 'abc-defg-hij']),
    ]);

    $this->artisan('google-meet:sync')->assertSuccessful();

    expect(Event::sole()->title)->toBe('Meet with Anna, Bob and Carol')
        ->and(Event::sole()->external_id)->toBe('abc-defg-hij');
});

it('stores a call without a title when its calendar item is private', function () {
    Integration::factory()->create(['type' => 'google_meet']);
    $this->travelTo('2026-12-14 12:00:00');
    $connection = GoogleMeetConnection::factory()->create(['google_user_id' => '222']);
    GoogleCalendarConnection::factory()->create(['user_id' => $connection->user_id]);

    MockClient::global([
        ListConferenceRecordsRequest::class => MockResponse::make(['conferenceRecords' => [['name' => 'conferenceRecords/sync', 'space' => 'spaces/sync']]]),
        ListParticipantsRequest::class => MockResponse::make(['participants' => [
            ['name' => 'conferenceRecords/sync/participants/me', 'signedinUser' => ['user' => 'users/222', 'displayName' => 'Me']],
            ['name' => 'conferenceRecords/sync/participants/doctor', 'signedinUser' => ['user' => 'users/111', 'displayName' => 'Doctor']],
        ]]),
        ListParticipantSessionsRequest::class => MockResponse::make(['participantSessions' => [['startTime' => '2026-12-14T09:02:00Z', 'endTime' => '2026-12-14T09:20:00Z']]]),
        GetSpaceRequest::class => MockResponse::make(['meetingCode' => 'abc-defg-hij']),
        ListEventsRequest::class => MockResponse::make(['items' => [[
            'id' => 'appointment',
            'summary' => 'Appointment',
            'visibility' => 'private',
            'start' => ['dateTime' => '2026-12-14T09:00:00Z'],
            'end' => ['dateTime' => '2026-12-14T10:00:00Z'],
            'conferenceData' => ['conferenceId' => 'abc-defg-hij'],
        ]]]),
    ]);

    $this->artisan('google-meet:sync')->assertSuccessful();

    expect(Event::sole()->title)->toBeNull();
});

it('does not ask google again about a call it already stored', function () {
    Integration::factory()->create(['type' => 'google_meet']);
    $this->travelTo('2026-12-14 12:00:00');
    $connection = GoogleMeetConnection::factory()->create(['google_user_id' => '222']);
    GoogleCalendarConnection::factory()->create(['user_id' => $connection->user_id]);

    $mockClient = MockClient::global([
        ListConferenceRecordsRequest::class => MockResponse::make(['conferenceRecords' => [['name' => 'conferenceRecords/sync', 'space' => 'spaces/sync']]]),
        ListParticipantsRequest::class => MockResponse::make(['participants' => [['name' => 'conferenceRecords/sync/participants/me', 'signedinUser' => ['user' => 'users/222']]]]),
        ListParticipantSessionsRequest::class => MockResponse::make(['participantSessions' => [['startTime' => '2026-12-14T09:02:00Z', 'endTime' => '2026-12-14T09:20:00Z']]]),
        GetSpaceRequest::class => MockResponse::make(['meetingCode' => 'abc-defg-hij']),
        ListEventsRequest::class => MockResponse::make(['items' => [[
            'id' => 'weekly-sync',
            'summary' => 'Weekly sync',
            'start' => ['dateTime' => '2026-12-14T09:00:00Z'],
            'end' => ['dateTime' => '2026-12-14T10:00:00Z'],
            'conferenceData' => ['conferenceId' => 'abc-defg-hij'],
        ]]]),
    ]);

    $this->artisan('google-meet:sync')->assertSuccessful();
    $this->artisan('google-meet:sync')->assertSuccessful();

    expect(Event::count())->toBe(1);
    $mockClient->assertSentCount(2, ListConferenceRecordsRequest::class);
    $mockClient->assertSentCount(1, ListParticipantsRequest::class);
    $mockClient->assertSentCount(1, ListEventsRequest::class);
});

it('skips a call the user organised but never joined', function () {
    Integration::factory()->create(['type' => 'google_meet']);
    $connection = GoogleMeetConnection::factory()->create(['google_user_id' => '222']);

    MockClient::global([
        ListConferenceRecordsRequest::class => MockResponse::make(['conferenceRecords' => [['name' => 'conferenceRecords/sync', 'space' => 'spaces/sync']]]),
        ListParticipantsRequest::class => MockResponse::make(['participants' => [['name' => 'conferenceRecords/sync/participants/colleague', 'signedinUser' => ['user' => 'users/111']]]]),
    ]);

    $this->artisan('google-meet:sync')->assertSuccessful();

    expect(Event::count())->toBe(0);
});

it('stores the calls on every page, also when google refuses one of them', function () {
    Integration::factory()->create(['type' => 'google_meet']);
    $this->travelTo('2026-12-14 12:00:00');
    $connection = GoogleMeetConnection::factory()->create(['google_user_id' => '222']);

    MockClient::global([
        ListConferenceRecordsRequest::class => fn (PendingRequest $pendingRequest): MockResponse => $pendingRequest->query()->get('pageToken') === 'page-2'
            ? MockResponse::make(['conferenceRecords' => [['name' => 'conferenceRecords/sync', 'space' => 'spaces/sync']]])
            : MockResponse::make(['conferenceRecords' => [['name' => 'conferenceRecords/refused', 'space' => 'spaces/refused']], 'nextPageToken' => 'page-2']),
        ListParticipantsRequest::class => fn (PendingRequest $pendingRequest): MockResponse => str_contains($pendingRequest->getUrl(), 'refused')
            ? MockResponse::make(['error' => ['status' => 'PERMISSION_DENIED']], 403)
            : MockResponse::make(['participants' => [['name' => 'conferenceRecords/sync/participants/me', 'signedinUser' => ['user' => 'users/222']]]]),
        ListParticipantSessionsRequest::class => MockResponse::make(['participantSessions' => [['startTime' => '2026-12-14T09:02:00Z', 'endTime' => '2026-12-14T09:20:00Z']]]),
        GetSpaceRequest::class => MockResponse::make(['meetingCode' => 'abc-defg-hij']),
    ]);

    $this->artisan('google-meet:sync')->assertSuccessful();

    expect(Event::sole()->meta_data)->toBe(['conferenceRecord' => 'conferenceRecords/sync']);
});

it('drops the connection when google no longer gives access to the calls', function (int $status, array $error) {
    Integration::factory()->create(['type' => 'google_meet']);
    $connection = GoogleMeetConnection::factory()->create();

    MockClient::global([ListConferenceRecordsRequest::class => MockResponse::make(['error' => $error], $status)]);

    $this->artisan('google-meet:sync')->assertSuccessful();

    expect(GoogleMeetConnection::count())->toBe(0);
})->with([
    'refused token' => [401, ['status' => 'UNAUTHENTICATED']],
    'scope not granted' => [403, ['status' => 'PERMISSION_DENIED', 'details' => [['reason' => 'ACCESS_TOKEN_SCOPE_INSUFFICIENT']]]],
]);

it('keeps the connection when the meet api is not enabled, and syncs the other users', function () {
    Integration::factory()->create(['type' => 'google_meet']);
    Exceptions::fake();
    Queue::fake([StoreMeetCallJob::class]);
    $connections = GoogleMeetConnection::factory()->count(2)->create();
    $listings = [
        MockResponse::make(['error' => ['status' => 'PERMISSION_DENIED', 'details' => [['reason' => 'SERVICE_DISABLED']]]], 403),
        MockResponse::make(['conferenceRecords' => [['name' => 'conferenceRecords/sync', 'space' => 'spaces/sync']]]),
    ];

    MockClient::global([ListConferenceRecordsRequest::class => function () use (&$listings): MockResponse {
        return array_shift($listings);
    }]);

    $this->artisan('google-meet:sync')->assertSuccessful();

    expect(GoogleMeetConnection::count())->toBe(2);
    Exceptions::assertReported(ForbiddenException::class);
    Queue::assertPushed(StoreMeetCallJob::class, 1);
});

it('fails, so it runs again, when google limits the requests halfway', function () {
    $connection = GoogleMeetConnection::factory()->create();

    MockClient::global([
        ListConferenceRecordsRequest::class => MockResponse::make(['conferenceRecords' => [['name' => 'conferenceRecords/sync', 'space' => 'spaces/sync']]]),
        ListParticipantsRequest::class => MockResponse::make(['error' => ['status' => 'RESOURCE_EXHAUSTED']], 429),
    ]);

    expect(fn () => StoreMeetCallJob::dispatchSync($connection, 'conferenceRecords/sync', 'spaces/sync'))->toThrow(RequestException::class);
});

it('stores every session of a call when storing one of them failed the first time', function () {
    $this->travelTo('2026-12-14 12:00:00');
    Queue::fake([RebuildUserDay::class]);
    $connection = GoogleMeetConnection::factory()->create(['google_user_id' => '222']);

    MockClient::global([
        ListConferenceRecordsRequest::class => MockResponse::make(['conferenceRecords' => [['name' => 'conferenceRecords/sync', 'space' => 'spaces/sync']]]),
        ListParticipantsRequest::class => MockResponse::make(['participants' => [['name' => 'conferenceRecords/sync/participants/me', 'signedinUser' => ['user' => 'users/222']]]]),
        ListParticipantSessionsRequest::class => MockResponse::make(['participantSessions' => [
            ['startTime' => '2026-12-14T09:02:00Z', 'endTime' => '2026-12-14T09:20:00Z'],
            ['startTime' => '2026-12-14T09:40:00Z', 'endTime' => '2026-12-14T09:58:00Z'],
        ]]),
        GetSpaceRequest::class => MockResponse::make(['meetingCode' => 'abc-defg-hij']),
    ]);

    $attempts = 0;
    Event::creating(function () use (&$attempts): void {
        throw_if(++$attempts === 2, RuntimeException::class, 'The database is gone.');
    });

    expect(fn () => StoreMeetCallJob::dispatchSync($connection, 'conferenceRecords/sync', 'spaces/sync'))->toThrow(RuntimeException::class)
        ->and(Event::count())->toBe(0);
    Queue::assertNotPushed(RebuildUserDay::class);

    StoreMeetCallJob::dispatchSync($connection, 'conferenceRecords/sync', 'spaces/sync');

    expect(Event::count())->toBe(2);
});

it('holds a call back until its calendar is in reach again', function () {
    $connection = GoogleMeetConnection::factory()->create(['google_user_id' => '222']);
    GoogleCalendarConnection::factory()->create(['user_id' => $connection->user_id]);

    MockClient::global([
        ListParticipantsRequest::class => MockResponse::make(['participants' => [['name' => 'conferenceRecords/sync/participants/me', 'signedinUser' => ['user' => 'users/222']]]]),
        ListParticipantSessionsRequest::class => MockResponse::make(['participantSessions' => [['startTime' => '2026-12-14T09:02:00Z', 'endTime' => '2026-12-14T09:20:00Z']]]),
        GetSpaceRequest::class => MockResponse::make(['meetingCode' => 'abc-defg-hij']),
        ListEventsRequest::class => MockResponse::make(['error' => ['message' => 'Backend Error']], 500),
    ]);

    expect(fn () => StoreMeetCallJob::dispatchSync($connection, 'conferenceRecords/sync', 'spaces/sync'))->toThrow(RequestException::class)
        ->and(Event::count())->toBe(0);
});

it('asks the calendar only for items around the time of the call, so another occurrence is no match', function () {
    $connection = GoogleMeetConnection::factory()->create(['google_user_id' => '222']);
    GoogleCalendarConnection::factory()->create(['user_id' => $connection->user_id]);

    $mockClient = MockClient::global([
        ListParticipantsRequest::class => MockResponse::make(['participants' => [['name' => 'conferenceRecords/sync/participants/me', 'signedinUser' => ['user' => 'users/222']]]]),
        ListParticipantSessionsRequest::class => MockResponse::make(['participantSessions' => [
            ['startTime' => '2026-12-14T09:02:00Z', 'endTime' => '2026-12-14T09:20:00Z'],
            ['startTime' => '2026-12-14T09:40:00Z', 'endTime' => '2026-12-14T09:58:00Z'],
        ]]),
        GetSpaceRequest::class => MockResponse::make(['meetingCode' => 'abc-defg-hij']),
        ListEventsRequest::class => MockResponse::make(['items' => []]),
    ]);

    StoreMeetCallJob::dispatchSync($connection, 'conferenceRecords/sync', 'spaces/sync');

    $mockClient->assertSent(fn (Request $request, Response $response): bool => $request instanceof ListEventsRequest
        && $response->getPendingRequest()->query()->get('timeMin') === '2026-12-14T08:32:00+00:00'
        && $response->getPendingRequest()->query()->get('timeMax') === '2026-12-14T10:28:00+00:00');
});

it('reports a call google refuses once a day', function () {
    Exceptions::fake();
    $connection = GoogleMeetConnection::factory()->create();

    MockClient::global([
        ListParticipantsRequest::class => MockResponse::make(['error' => ['status' => 'PERMISSION_DENIED']], 403),
    ]);

    StoreMeetCallJob::dispatchSync($connection, 'conferenceRecords/refused', 'spaces/refused');
    StoreMeetCallJob::dispatchSync($connection, 'conferenceRecords/refused', 'spaces/refused');

    Exceptions::assertReportedCount(1);
});

it('fetches the calls since a given date to recover missed suggestions', function () {
    Integration::factory()->create(['type' => 'google_meet']);
    GoogleMeetConnection::factory()->create();

    $mockClient = MockClient::global([ListConferenceRecordsRequest::class => MockResponse::make([])]);

    $this->artisan('google-meet:sync', ['--since' => '2026-12-01'])->assertSuccessful();

    $mockClient->assertSent(fn (Request $request, Response $response): bool => $response->getPendingRequest()->query()->get('filter') === 'end_time>="2026-12-01T00:00:00Z"');
});

it('fetches nothing once the google meet integration is deleted', function () {
    GoogleMeetConnection::factory()->create();

    $mockClient = MockClient::global([ListConferenceRecordsRequest::class => MockResponse::make([])]);

    $this->artisan('google-meet:sync')->assertSuccessful();

    $mockClient->assertNothingSent();
});
