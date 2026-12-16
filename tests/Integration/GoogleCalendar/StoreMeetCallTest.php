<?php

use App\Models\Customer;
use App\Models\Event;
use App\Models\TrackedDomain;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\Request;
use Saloon\Http\Response;
use Tests\Concerns\LoginUser;
use Timatic\GoogleCalendar\Models\GoogleCalendarConnection;
use Timatic\GoogleCalendar\Requests\ListEventsRequest;
use Timatic\GoogleCalendar\Services\MeetCallService;

uses(LoginUser::class);

uses(RefreshDatabase::class);

afterEach(function () {
    MockClient::destroyGlobal();
});

it('stores an attended call with the title of its calendar item', function () {
    $this->travelTo('2026-11-27 10:00:00');
    $user = $this->loginUser(permissions: ['events.create']);
    GoogleCalendarConnection::factory()->create(['user_id' => $user->id]);

    $mockClient = MockClient::global([
        ListEventsRequest::class => MockResponse::make([
            'items' => [
                [
                    'id' => 'weekly-sync_20261127T090000Z',
                    'summary' => 'Weekly sync',
                    'start' => ['dateTime' => '2026-11-27T09:00:00Z'],
                    'end' => ['dateTime' => '2026-11-27T09:30:00Z'],
                    'conferenceData' => ['conferenceId' => 'abc-defg-hij'],
                ],
                [
                    'id' => 'other-call',
                    'summary' => 'Another call at the same time',
                    'start' => ['dateTime' => '2026-11-27T09:00:00Z'],
                    'end' => ['dateTime' => '2026-11-27T09:30:00Z'],
                    'hangoutLink' => 'https://meet.google.com/xyz-wxyz-xyz',
                ],
            ],
        ]),
    ]);

    $this->postJson(route('events.google-meet.store'), [
        'data' => [
            'type' => 'events',
            'attributes' => [
                'meetingCode' => 'abc-defg-hij',
                'title' => 'Tab title',
                'startedAt' => '2026-11-27T09:02:00Z',
                'endedAt' => '2026-11-27T09:28:00Z',
            ],
        ],
    ])->assertNoContent();

    $event = Event::sole();

    expect($event->source_id)->toBe(MeetCallService::SOURCE_ID)
        ->and($event->event_type_id)->toBe(MeetCallService::EVENT_TYPE_MEETING_ATTENDED)
        ->and($event->external_id)->toBe('abc-defg-hij')
        ->and($event->user_id)->toEqual($user->id)
        ->and($event->title)->toBe('Weekly sync')
        ->and($event->started_at->toIso8601ZuluString())->toBe('2026-11-27T09:02:00Z')
        ->and($event->ended_at->toIso8601ZuluString())->toBe('2026-11-27T09:28:00Z');

    $mockClient->assertSent(fn (Request $request, Response $response): bool => $response->getPendingRequest()->query()->get('timeMin') === '2026-11-27T08:32:00+00:00'
        && $response->getPendingRequest()->query()->get('timeMax') === '2026-11-27T09:58:00+00:00');
});

it('books an attended call on the customer the attendees of its calendar item work for', function () {
    $this->travelTo('2026-11-27 10:00:00');
    $user = $this->loginUser(permissions: ['events.create']);
    GoogleCalendarConnection::factory()->create(['user_id' => $user->id]);
    $customer = Customer::factory()->create();
    TrackedDomain::factory()->create(['domain' => 'acme.com', 'customer_id' => $customer->id]);

    MockClient::global([
        ListEventsRequest::class => MockResponse::make([
            'items' => [
                [
                    'id' => 'kick-off',
                    'summary' => 'Kick-off',
                    'start' => ['dateTime' => '2026-11-27T09:00:00Z'],
                    'end' => ['dateTime' => '2026-11-27T09:30:00Z'],
                    'conferenceData' => ['conferenceId' => 'abc-defg-hij'],
                    'attendees' => [
                        ['email' => 'me@example.org', 'self' => true],
                        ['email' => 'jan@acme.com'],
                    ],
                ],
            ],
        ]),
    ]);

    $this->postJson(route('events.google-meet.store'), [
        'data' => [
            'type' => 'events',
            'attributes' => [
                'meetingCode' => 'abc-defg-hij',
                'startedAt' => '2026-11-27T09:02:00Z',
                'endedAt' => '2026-11-27T09:28:00Z',
            ],
        ],
    ])->assertNoContent();

    expect(Event::sole()->customer_id)->toEqual($customer->id);
});

it('stores a call that is not in the calendar with the title the extension saw', function () {
    $this->travelTo('2026-11-27 10:00:00');
    $user = $this->loginUser(permissions: ['events.create']);
    GoogleCalendarConnection::factory()->create(['user_id' => $user->id]);

    MockClient::global([ListEventsRequest::class => MockResponse::make(['items' => []])]);

    $this->postJson(route('events.google-meet.store'), [
        'data' => [
            'type' => 'events',
            'attributes' => [
                'meetingCode' => 'abc-defg-hij',
                'title' => 'Tab title',
                'startedAt' => '2026-11-27T09:02:00Z',
                'endedAt' => '2026-11-27T09:28:00Z',
            ],
        ],
    ])->assertNoContent();

    expect(Event::sole()->title)->toBe('Tab title');
});

it('takes nothing from a private calendar item', function () {
    $this->travelTo('2026-11-27 10:00:00');
    $user = $this->loginUser(permissions: ['events.create']);
    GoogleCalendarConnection::factory()->create(['user_id' => $user->id]);

    MockClient::global([
        ListEventsRequest::class => MockResponse::make([
            'items' => [
                [
                    'id' => 'private-call',
                    'summary' => 'Private title',
                    'visibility' => 'private',
                    'start' => ['dateTime' => '2026-11-27T09:00:00Z'],
                    'end' => ['dateTime' => '2026-11-27T09:30:00Z'],
                    'conferenceData' => ['conferenceId' => 'abc-defg-hij'],
                ],
            ],
        ]),
    ]);

    $this->postJson(route('events.google-meet.store'), [
        'data' => [
            'type' => 'events',
            'attributes' => [
                'meetingCode' => 'abc-defg-hij',
                'title' => 'Tab title',
                'startedAt' => '2026-11-27T09:02:00Z',
                'endedAt' => '2026-11-27T09:28:00Z',
            ],
        ],
    ])->assertNoContent();

    expect(Event::sole()->title)->toBe('Tab title');
});

it('stores a call with the title the extension saw when the calendar cannot be reached', function () {
    $this->travelTo('2026-11-27 10:00:00');
    $user = $this->loginUser(permissions: ['events.create']);
    GoogleCalendarConnection::factory()->create(['user_id' => $user->id]);

    MockClient::global([ListEventsRequest::class => MockResponse::make(['error' => 'backend error'], 500)]);

    $this->postJson(route('events.google-meet.store'), [
        'data' => [
            'type' => 'events',
            'attributes' => [
                'meetingCode' => 'abc-defg-hij',
                'title' => 'Tab title',
                'startedAt' => '2026-11-27T09:02:00Z',
                'endedAt' => '2026-11-27T09:28:00Z',
            ],
        ],
    ]);

    expect(Event::sole()->title)->toBe('Tab title');
});

it('stores a call of a user without a connected calendar', function () {
    $this->travelTo('2026-11-27 10:00:00');
    $this->loginUser(permissions: ['events.create']);

    $this->postJson(route('events.google-meet.store'), [
        'data' => [
            'type' => 'events',
            'attributes' => [
                'meetingCode' => 'abc-defg-hij',
                'startedAt' => '2026-11-27T09:02:00Z',
                'endedAt' => '2026-11-27T09:28:00Z',
            ],
        ],
    ])->assertNoContent();

    $event = Event::sole();

    expect($event->external_id)->toBe('abc-defg-hij')
        ->and($event->title)->toBeNull();
});

it('stores the same call once when the extension sends it again', function () {
    $this->travelTo('2026-11-27 10:00:00');
    $this->loginUser(permissions: ['events.create']);

    $body = [
        'data' => [
            'type' => 'events',
            'attributes' => [
                'meetingCode' => 'abc-defg-hij',
                'startedAt' => '2026-11-27T09:02:00Z',
                'endedAt' => '2026-11-27T09:28:00Z',
            ],
        ],
    ];

    $this->postJson(route('events.google-meet.store'), $body)->assertNoContent();
    $this->postJson(route('events.google-meet.store'), $body)->assertNoContent();

    expect(Event::count())->toBe(1);
});

it('refuses a call that ends in the future', function () {
    $this->travelTo('2026-11-27 10:00:00');
    $this->loginUser(permissions: ['events.create']);

    $this->postJson(route('events.google-meet.store'), [
        'data' => [
            'type' => 'events',
            'attributes' => [
                'meetingCode' => 'abc-defg-hij',
                'startedAt' => '2026-11-27T09:02:00Z',
                'endedAt' => '2026-11-27T11:00:00Z',
            ],
        ],
    ])->assertJsonValidationErrorFor('data.attributes.endedAt');

    expect(Event::count())->toBe(0);
});
