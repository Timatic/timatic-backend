<?php

use App\Integrations\Tickets\TicketService;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\Entry;
use App\Models\EntrySuggestion;
use App\Models\Event;
use App\Models\Integration;
use App\Models\TrackedDomain;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Timatic\GoogleCalendar\Jobs\SyncUserCalendarJob;
use Timatic\GoogleCalendar\Models\GoogleCalendarConnection;
use Timatic\GoogleCalendar\OAuthService;
use Timatic\GoogleCalendar\Requests\ListEventsRequest;
use Timatic\GoogleCalendar\Requests\RefreshTokenRequest;
use Timatic\GoogleCalendar\ServiceProvider;
use Timatic\GoogleCalendar\Services\AttendeeCustomerService;

uses(RefreshDatabase::class);

afterEach(function () {
    MockClient::destroyGlobal();
});

it('creates an event with the google event id as external_id', function () {
    $connection = GoogleCalendarConnection::factory()->create();

    MockClient::global([
        ListEventsRequest::class => MockResponse::make([
            'items' => [
                [
                    'id' => 'google-event-1',
                    'status' => 'confirmed',
                    'summary' => 'Standup',
                    'start' => ['dateTime' => now()->subMinutes(5)->toRfc3339String()],
                    'end' => ['dateTime' => now()->toRfc3339String()],
                ],
            ],
        ]),
    ]);

    new SyncUserCalendarJob($connection)->handle(app(OAuthService::class), app(TicketService::class), app(AttendeeCustomerService::class));

    $event = Event::sole();

    expect($event->source_id)->toBe(ServiceProvider::SOURCE_ID)
        ->and($event->external_id)->toBe('google-event-1');
});

it('does not create a duplicate event when an overlapping sync fetches the same google event again', function () {
    $connection = GoogleCalendarConnection::factory()->create();

    MockClient::global([
        ListEventsRequest::class => MockResponse::make([
            'items' => [
                [
                    'id' => 'google-event-1',
                    'status' => 'confirmed',
                    'summary' => 'Standup',
                    'start' => ['dateTime' => now()->subMinutes(5)->toRfc3339String()],
                    'end' => ['dateTime' => now()->toRfc3339String()],
                ],
            ],
        ]),
    ]);

    new SyncUserCalendarJob($connection)->handle(app(OAuthService::class), app(TicketService::class), app(AttendeeCustomerService::class));
    $eventId = Event::sole()->id;
    new SyncUserCalendarJob($connection)->handle(app(OAuthService::class), app(TicketService::class), app(AttendeeCustomerService::class));

    expect(Event::sole()->id)->toBe($eventId);
});

it('replaces the event of a calendar item that moved', function () {
    $this->freezeSecond();
    $connection = GoogleCalendarConnection::factory()->create();
    $calendarItem = [
        'id' => 'isms_20261120T073000Z',
        'recurringEventId' => 'isms',
        'status' => 'confirmed',
        'summary' => 'ISMS documenten keuren',
    ];
    MockClient::global([
        ListEventsRequest::class => MockResponse::make(['items' => [[
            ...$calendarItem,
            'start' => ['dateTime' => now()->subMinutes(50)->toRfc3339String()],
            'end' => ['dateTime' => now()->subMinutes(40)->toRfc3339String()],
        ]]]),
    ]);
    new SyncUserCalendarJob($connection)->handle(app(OAuthService::class), app(TicketService::class), app(AttendeeCustomerService::class));

    MockClient::destroyGlobal();
    MockClient::global([
        ListEventsRequest::class => MockResponse::make(['items' => [[
            ...$calendarItem,
            'start' => ['dateTime' => now()->subMinutes(10)->toRfc3339String()],
            'end' => ['dateTime' => now()->toRfc3339String()],
        ]]]),
    ]);
    new SyncUserCalendarJob($connection)->handle(app(OAuthService::class), app(TicketService::class), app(AttendeeCustomerService::class));

    $event = Event::sole();
    expect($event->started_at->toDateTimeString())->toBe(now()->subMinutes(10)->toDateTimeString())
        ->and($event->ended_at->toDateTimeString())->toBe(now()->toDateTimeString())
        ->and($event->external_id)->toBe('isms');
});

it('withdraws the event of a calendar item that moved to a later time', function () {
    $connection = GoogleCalendarConnection::factory()->create();
    $calendarItem = ['id' => 'isms', 'status' => 'confirmed', 'summary' => 'ISMS documenten keuren'];
    MockClient::global([
        ListEventsRequest::class => MockResponse::make(['items' => [[
            ...$calendarItem,
            'start' => ['dateTime' => now()->subMinutes(10)->toRfc3339String()],
            'end' => ['dateTime' => now()->addMinutes(50)->toRfc3339String()],
        ]]]),
    ]);
    new SyncUserCalendarJob($connection)->handle(app(OAuthService::class), app(TicketService::class), app(AttendeeCustomerService::class));

    MockClient::destroyGlobal();
    MockClient::global([
        ListEventsRequest::class => MockResponse::make(['items' => [[
            ...$calendarItem,
            'start' => ['dateTime' => now()->addDay()->toRfc3339String()],
            'end' => ['dateTime' => now()->addDay()->addHour()->toRfc3339String()],
        ]]]),
    ]);
    new SyncUserCalendarJob($connection)->handle(app(OAuthService::class), app(TicketService::class), app(AttendeeCustomerService::class));

    expect(Event::count())->toBe(0);
});

it('keeps the booked event of a calendar item that moved', function () {
    $this->freezeSecond();
    $connection = GoogleCalendarConnection::factory()->create();
    $bookedEvent = Event::factory()->create([
        'user_id' => $connection->user_id,
        'source_id' => ServiceProvider::SOURCE_ID,
        'external_id' => 'isms',
        'meta_data' => ['googleEventId' => 'isms'],
        'started_at' => now()->subMinutes(50),
        'ended_at' => now()->subMinutes(40),
    ]);
    $suggestion = EntrySuggestion::factory()->create(['user_id' => $connection->user_id]);
    Activity::factory()->create(['user_id' => $connection->user_id, 'entry_suggestion_id' => $suggestion->id])
        ->events()->attach($bookedEvent);
    Entry::factory()->create(['user_id' => $connection->user_id, 'entry_suggestion_id' => $suggestion->id]);
    MockClient::global([
        ListEventsRequest::class => MockResponse::make(['items' => [[
            'id' => 'isms',
            'status' => 'confirmed',
            'summary' => 'ISMS documenten keuren',
            'start' => ['dateTime' => now()->subMinutes(10)->toRfc3339String()],
            'end' => ['dateTime' => now()->toRfc3339String()],
        ]]]),
    ]);

    new SyncUserCalendarJob($connection)->handle(app(OAuthService::class), app(TicketService::class), app(AttendeeCustomerService::class));

    expect(Event::query()->pluck('started_at')->map->toDateTimeString()->sort()->values()->all())
        ->toBe([now()->subMinutes(50)->toDateTimeString(), now()->subMinutes(10)->toDateTimeString()]);
});

it('stores the recurring event id as external_id so all instances share their sequence', function () {
    $connection = GoogleCalendarConnection::factory()->create();

    MockClient::global([
        ListEventsRequest::class => MockResponse::make([
            'items' => [
                [
                    'id' => 'weekly-sync_20261015T090000Z',
                    'recurringEventId' => 'weekly-sync',
                    'status' => 'confirmed',
                    'summary' => 'Weekly sync',
                    'start' => ['dateTime' => now()->subMinutes(5)->toRfc3339String()],
                    'end' => ['dateTime' => now()->toRfc3339String()],
                ],
            ],
        ]),
    ]);

    new SyncUserCalendarJob($connection)->handle(app(OAuthService::class), app(TicketService::class), app(AttendeeCustomerService::class));

    expect(Event::sole()->external_id)->toBe('weekly-sync');
});

it('creates a separate event for each instance of a recurring event', function () {
    $connection = GoogleCalendarConnection::factory()->create();

    MockClient::global([
        ListEventsRequest::class => MockResponse::make([
            'items' => [
                [
                    'id' => 'check-in_1',
                    'recurringEventId' => 'check-in',
                    'status' => 'confirmed',
                    'summary' => 'Check-in',
                    'start' => ['dateTime' => now()->subMinutes(40)->toRfc3339String()],
                    'end' => ['dateTime' => now()->subMinutes(30)->toRfc3339String()],
                ],
                [
                    'id' => 'check-in_2',
                    'recurringEventId' => 'check-in',
                    'status' => 'confirmed',
                    'summary' => 'Check-in',
                    'start' => ['dateTime' => now()->subMinutes(10)->toRfc3339String()],
                    'end' => ['dateTime' => now()->toRfc3339String()],
                ],
            ],
        ]),
    ]);

    new SyncUserCalendarJob($connection)->handle(app(OAuthService::class), app(TicketService::class), app(AttendeeCustomerService::class));
    new SyncUserCalendarJob($connection)->handle(app(OAuthService::class), app(TicketService::class), app(AttendeeCustomerService::class));

    expect(Event::query()->where('external_id', 'check-in')->count())->toBe(2);
});

it('creates an event for every attendee of the same calendar event', function () {
    $connections = GoogleCalendarConnection::factory()->count(2)->create();

    MockClient::global([
        ListEventsRequest::class => MockResponse::make([
            'items' => [
                [
                    'id' => 'google-event-1',
                    'status' => 'confirmed',
                    'summary' => 'Standup',
                    'start' => ['dateTime' => now()->subMinutes(5)->toRfc3339String()],
                    'end' => ['dateTime' => now()->toRfc3339String()],
                ],
            ],
        ]),
    ]);

    foreach ($connections as $connection) {
        new SyncUserCalendarJob($connection)->handle(app(OAuthService::class), app(TicketService::class), app(AttendeeCustomerService::class));
    }

    expect(Event::query()->pluck('user_id')->sort()->values()->all())
        ->toEqual($connections->pluck('user_id')->sort()->values()->all());
});

it('does not create an event for a calendar event marked as private', function () {
    $connection = GoogleCalendarConnection::factory()->create();

    MockClient::global([
        ListEventsRequest::class => MockResponse::make([
            'items' => [
                [
                    'id' => 'google-event-1',
                    'status' => 'confirmed',
                    'summary' => 'Tandarts',
                    'visibility' => 'private',
                    'start' => ['dateTime' => now()->subMinutes(5)->toRfc3339String()],
                    'end' => ['dateTime' => now()->toRfc3339String()],
                ],
            ],
        ]),
    ]);

    new SyncUserCalendarJob($connection)->handle(app(OAuthService::class), app(TicketService::class), app(AttendeeCustomerService::class));

    expect(Event::count())->toBe(0);
});

it('does not create an event for a calendar item that marks absence or a working location', function (string $eventType) {
    $connection = GoogleCalendarConnection::factory()->create();

    MockClient::global([
        ListEventsRequest::class => MockResponse::make([
            'items' => [
                [
                    'id' => 'google-event-1',
                    'status' => 'confirmed',
                    'eventType' => $eventType,
                    'summary' => 'Papa dag',
                    'start' => ['dateTime' => now()->subMinutes(5)->toRfc3339String()],
                    'end' => ['dateTime' => now()->toRfc3339String()],
                ],
            ],
        ]),
    ]);

    new SyncUserCalendarJob($connection)->handle(app(OAuthService::class), app(TicketService::class), app(AttendeeCustomerService::class));

    expect(Event::count())->toBe(0);
})->with(['outOfOffice', 'workingLocation']);

it('does not create an event for a calendar event marked as confidential', function () {
    $connection = GoogleCalendarConnection::factory()->create();

    MockClient::global([
        ListEventsRequest::class => MockResponse::make([
            'items' => [
                [
                    'id' => 'google-event-1',
                    'status' => 'confirmed',
                    'summary' => 'Beoordelingsgesprek',
                    'visibility' => 'confidential',
                    'start' => ['dateTime' => now()->subMinutes(5)->toRfc3339String()],
                    'end' => ['dateTime' => now()->toRfc3339String()],
                ],
            ],
        ]),
    ]);

    new SyncUserCalendarJob($connection)->handle(app(OAuthService::class), app(TicketService::class), app(AttendeeCustomerService::class));

    expect(Event::count())->toBe(0);
});

it('does not store the description of a calendar event', function () {
    $connection = GoogleCalendarConnection::factory()->create();

    MockClient::global([
        ListEventsRequest::class => MockResponse::make([
            'items' => [
                [
                    'id' => 'google-event-1',
                    'status' => 'confirmed',
                    'summary' => 'Standup',
                    'description' => 'Bespreken: salaris van Jan en het conflict met de buren',
                    'start' => ['dateTime' => now()->subMinutes(5)->toRfc3339String()],
                    'end' => ['dateTime' => now()->toRfc3339String()],
                ],
            ],
        ]),
    ]);

    new SyncUserCalendarJob($connection)->handle(app(OAuthService::class), app(TicketService::class), app(AttendeeCustomerService::class));

    expect(Event::sole()->description)->toBeNull();
});

it('stops quietly when the user disconnected before an expired token could be refreshed', function () {
    $connection = GoogleCalendarConnection::factory()->create(['expires_at' => now()->subMinute()]);

    GoogleCalendarConnection::query()->whereKey($connection->id)->delete();

    MockClient::global();

    new SyncUserCalendarJob($connection)->handle(app(OAuthService::class), app(TicketService::class), app(AttendeeCustomerService::class));

    expect(Event::count())->toBe(0);
});

it('drops the connection when google refuses a refresh token issued to another client', function () {
    $connection = GoogleCalendarConnection::factory()->create(['expires_at' => now()->subMinute()]);

    MockClient::global([
        RefreshTokenRequest::class => MockResponse::make(['error' => 'unauthorized_client'], 401),
    ]);

    new SyncUserCalendarJob($connection)->handle(app(OAuthService::class), app(TicketService::class), app(AttendeeCustomerService::class));

    expect(GoogleCalendarConnection::count())->toBe(0);
});

it('drops the connection when google refuses the access token', function () {
    $connection = GoogleCalendarConnection::factory()->create();

    MockClient::global([
        ListEventsRequest::class => MockResponse::make(['error' => ['code' => 401, 'status' => 'UNAUTHENTICATED']], 401),
    ]);

    new SyncUserCalendarJob($connection)->handle(app(OAuthService::class), app(TicketService::class), app(AttendeeCustomerService::class));

    expect(GoogleCalendarConnection::count())->toBe(0);
});

it('drops the connection when its grant does not cover reading events', function () {
    $connection = GoogleCalendarConnection::factory()->create();

    MockClient::global([
        ListEventsRequest::class => MockResponse::make(['error' => ['code' => 403, 'errors' => [['reason' => 'insufficientPermissions']]]], 403),
    ]);

    new SyncUserCalendarJob($connection)->handle(app(OAuthService::class), app(TicketService::class), app(AttendeeCustomerService::class));

    expect(GoogleCalendarConnection::count())->toBe(0);
});

it('keeps the connection when google rate limits the events request', function () {
    $connection = GoogleCalendarConnection::factory()->create();

    MockClient::global([
        ListEventsRequest::class => MockResponse::make(['error' => ['code' => 403, 'errors' => [['reason' => 'rateLimitExceeded']]]], 403),
    ]);

    new SyncUserCalendarJob($connection)->handle(app(OAuthService::class), app(TicketService::class), app(AttendeeCustomerService::class));

    expect(GoogleCalendarConnection::count())->toBe(1);
});

it('books a calendar item on the customer its attendees work for', function () {
    $connection = GoogleCalendarConnection::factory()->create();
    $customer = Customer::factory()->create();
    TrackedDomain::factory()->create(['domain' => 'acme.com', 'customer_id' => $customer->id]);

    MockClient::global([
        ListEventsRequest::class => MockResponse::make([
            'items' => [
                [
                    'id' => 'google-event-1',
                    'status' => 'confirmed',
                    'summary' => 'Kick-off',
                    'start' => ['dateTime' => now()->subMinutes(5)->toRfc3339String()],
                    'end' => ['dateTime' => now()->toRfc3339String()],
                    'attendees' => [
                        ['email' => 'me@example.org', 'self' => true],
                        ['email' => 'Jan@Acme.com'],
                    ],
                ],
            ],
        ]),
    ]);

    new SyncUserCalendarJob($connection)->handle(app(OAuthService::class), app(TicketService::class), app(AttendeeCustomerService::class));

    expect(Event::sole()->customer_id)->toEqual($customer->id);
});

it('fetches nothing once the google calendar integration is deleted', function () {
    GoogleCalendarConnection::factory()->create();

    $mock = MockClient::global([
        ListEventsRequest::class => MockResponse::make(['items' => []]),
    ]);

    $this->artisan('google-calendar:sync')->assertSuccessful();

    $mock->assertNothingSent();
});

it('fetches the events since a given date to recover missed suggestions', function () {
    Integration::factory()->create(['type' => 'google_calendar']);
    GoogleCalendarConnection::factory()->create();

    MockClient::global([
        ListEventsRequest::class => MockResponse::make([
            'items' => [
                [
                    'id' => 'google-event-1',
                    'status' => 'confirmed',
                    'summary' => 'Sprint review',
                    'start' => ['dateTime' => now()->subDays(3)->toRfc3339String()],
                    'end' => ['dateTime' => now()->subDays(3)->addHour()->toRfc3339String()],
                ],
            ],
        ]),
    ]);

    $this->artisan('google-calendar:sync', ['--since' => now()->subWeek()->toDateString()])->assertSuccessful();

    expect(Event::sole()->title)->toBe('Sprint review');
});

it('does not create an event for an invitation the user declined', function () {
    $connection = GoogleCalendarConnection::factory()->create();

    MockClient::global([
        ListEventsRequest::class => MockResponse::make([
            'items' => [
                [
                    'id' => 'declined-by-user',
                    'status' => 'confirmed',
                    'summary' => 'Declined by the user',
                    'start' => ['dateTime' => now()->subMinutes(5)->toRfc3339String()],
                    'end' => ['dateTime' => now()->toRfc3339String()],
                    'attendees' => [['email' => 'me@example.org', 'self' => true, 'responseStatus' => 'declined']],
                ],
                [
                    'id' => 'declined-by-colleague',
                    'status' => 'confirmed',
                    'summary' => 'Declined by a colleague',
                    'start' => ['dateTime' => now()->subMinutes(5)->toRfc3339String()],
                    'end' => ['dateTime' => now()->toRfc3339String()],
                    'attendees' => [
                        ['email' => 'me@example.org', 'self' => true, 'responseStatus' => 'accepted'],
                        ['email' => 'jan@example.org', 'responseStatus' => 'declined'],
                    ],
                ],
            ],
        ]),
    ]);

    new SyncUserCalendarJob($connection)->handle(app(OAuthService::class), app(TicketService::class), app(AttendeeCustomerService::class));

    expect(Event::sole()->title)->toBe('Declined by a colleague');
});

it('stores a calendar item as planned work with the code of its meet call', function () {
    $connection = GoogleCalendarConnection::factory()->create();

    MockClient::global([
        ListEventsRequest::class => MockResponse::make([
            'items' => [
                [
                    'id' => 'google-event-1',
                    'status' => 'confirmed',
                    'summary' => 'Standup',
                    'start' => ['dateTime' => now()->subMinutes(5)->toRfc3339String()],
                    'end' => ['dateTime' => now()->toRfc3339String()],
                    'conferenceData' => ['conferenceId' => 'abc-defg-hij'],
                ],
            ],
        ]),
    ]);

    new SyncUserCalendarJob($connection)->handle(app(OAuthService::class), app(TicketService::class), app(AttendeeCustomerService::class));

    $event = Event::sole();
    expect($event->meta_data['meetingCode'])->toBe('abc-defg-hij')
        ->and($event->eventType?->is_planned)->toBeTrue();
});
