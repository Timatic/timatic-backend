<?php

return [
    'integration' => [
        'label' => 'Google Meet',
        'instructions' => "The Google Meet calls you attended show up as suggestions for your time entries, with the time you were in the call. They appear after the call has ended.\n\nTimatic asks Google for permission to view information about your Meet calls. It reads when you joined and left a call, and uses that for these suggestions only. To find you in a call it goes through the list of participants. It keeps only their names, as the title of a call that has no calendar event. It never joins, records or changes a call.\n\nConnect Google Calendar as well to give a call the title, ticket and customer of its calendar event. Without it, a call is named after the other participants.",
    ],

    'call_title' => 'Meet with :names',
    'call_title_last_separator' => ' and ',

    'settings' => [
        'callout_connect_title' => 'Users connect Google Meet themselves.',
        'callout_connect_description' => 'A user grants access to their calls manually, so only those who want their attendance read are asked. The table below shows all currently connected users.',
        'empty_description' => 'Users will appear here after they connect Google Meet from the integrations overview.',
    ],
];
