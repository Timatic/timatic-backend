<?php

declare(strict_types=1);

return [
    [
        ['events' => [
            ['08:45', 'calendar_event_started', 'Team meeting', 30],
        ]],
        ['customer' => 0, 'events' => [
            ['09:30', 'calendar_event_started', 'Requirements workshop', 120],
            ['11:34', 'browser_focus', 'Requirements workshop notes - Google Docs', 16],
        ]],
        ['customer' => 1, 'ticket' => 'TOP260100001', 'events' => [
            ['13:02', 'browser_focus', 'TOP260100001 Printer not working on floor 2 - TOPdesk', 8],
            ['13:14', 'browser_focus', 'Print server - Event log', 11],
            ['15:20', 'browser_focus', 'TOP260100001 Printer not working on floor 2 - TOPdesk', 6],
        ]],
        ['customer' => 2, 'events' => [
            ['14:00', 'calendar_event_started', 'Monthly service review', 60],
            ['15:03', 'browser_focus', 'Service report - Google Sheets', 12],
        ]],
    ],
    [
        ['customer' => 2, 'ticket' => 'TOP260100002', 'events' => [
            ['08:40', 'browser_focus', 'TOP260100002 VPN connection issues - TOPdesk', 9],
            ['08:52', 'browser_focus', 'VPN gateway - Active sessions', 14],
            ['09:10', 'browser_focus', 'TOP260100002 VPN connection issues - TOPdesk', 5],
            ['16:10', 'browser_focus', 'TOP260100002 VPN connection issues - TOPdesk', 7],
        ]],
        ['customer' => 0, 'events' => [
            ['10:00', 'browser_focus', 'Functional design - Google Docs', 38],
            ['10:45', 'browser_focus', 'Functional design - Google Docs', 41],
            ['13:00', 'calendar_event_started', 'Review of the functional design', 60],
        ]],
        ['customer' => 1, 'events' => [
            ['14:30', 'calendar_event_started', 'Call about the migration planning', 30],
            ['15:02', 'browser_focus', 'Migration planning - Google Sheets', 19],
        ]],
    ],
    [
        ['events' => [
            ['09:00', 'calendar_event_started', 'Knowledge session', 60],
        ]],
        ['customer' => 1, 'events' => [
            ['10:30', 'calendar_event_started', 'Steering committee', 60],
            ['11:33', 'browser_focus', 'Steering committee minutes - Google Docs', 14],
        ]],
        ['customer' => 2, 'ticket' => 'TOP260100003', 'events' => [
            ['13:05', 'browser_focus', 'TOP260100003 New laptop setup request - TOPdesk', 6],
            ['13:15', 'browser_focus', 'Device management - Enrolment', 22],
            ['13:41', 'browser_focus', 'TOP260100003 New laptop setup request - TOPdesk', 4],
        ]],
        ['customer' => 0, 'events' => [
            ['14:15', 'browser_focus', 'Test plan - Google Sheets', 35],
            ['15:00', 'calendar_event_started', 'Preparation of the acceptance test', 45],
        ]],
    ],
    [
        ['customer' => 0, 'events' => [
            ['09:00', 'calendar_event_started', 'Acceptance test with key users', 150],
            ['11:34', 'browser_focus', 'Test results - Google Sheets', 21],
        ]],
        ['customer' => 1, 'ticket' => 'TOP260100001', 'events' => [
            ['13:08', 'browser_focus', 'TOP260100001 Printer not working on floor 2 - TOPdesk', 5],
            ['13:16', 'browser_focus', 'Printer supplier - Contact', 9],
        ]],
        ['customer' => 2, 'events' => [
            ['14:00', 'calendar_event_started', 'Intake employees portal', 60],
            ['15:05', 'browser_focus', 'Proposal employees portal - Google Docs', 32],
            ['15:44', 'browser_focus', 'Proposal employees portal - Google Docs', 27],
        ]],
    ],
    [
        ['events' => [
            ['08:45', 'calendar_event_started', 'Coffee with the team', 15],
        ]],
        ['customer' => 2, 'ticket' => 'TOP260100003', 'events' => [
            ['09:12', 'browser_focus', 'TOP260100003 New laptop setup request - TOPdesk', 7],
            ['09:22', 'browser_focus', 'Device management - Enrolment', 13],
        ]],
        ['customer' => 1, 'events' => [
            ['10:00', 'calendar_event_started', 'Migration rehearsal', 90],
            ['11:33', 'browser_focus', 'Migration checklist - Google Docs', 17],
        ]],
        ['customer' => 0, 'events' => [
            ['13:00', 'browser_focus', 'Test results - Google Sheets', 24],
            ['13:30', 'calendar_event_started', 'Decision on going live', 45],
            ['14:20', 'browser_focus', 'Go-live plan - Google Docs', 33],
        ]],
    ],
];
