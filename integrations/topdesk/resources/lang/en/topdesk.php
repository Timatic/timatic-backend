<?php

return [
    'settings' => [
        'field_title' => 'Title',
        'section_connection' => 'Connection details',
        'field_base_url' => 'TOPdesk URL',
        'field_username' => 'Username',
        'field_api_token' => 'Application password',
        'field_api_token_helper_stored' => 'An application password is stored. Leave empty to keep it or enter a new one to replace it.',
        'section_advanced' => 'Advanced',
        'field_branch_match_field' => 'Branch match field',
        'field_branch_match_field_helper' => 'TOPdesk branch field compared against the Timatic customer external ID.',
        'field_incident_prefix' => 'Incident number prefix',
        'field_incident_prefix_helper' => 'The fixed start of an incident number, as TOPdesk shows it before the digits. Only numbers with this prefix are looked up in TOPdesk.',
        'field_change_prefix' => 'Change number prefix',
        'field_change_prefix_helper' => 'The fixed start of a change number, as TOPdesk shows it before the digits. Only numbers with this prefix are looked up in TOPdesk.',
        'action_save' => 'Save',
        'notification_saved' => 'Settings saved.',
    ],
    'integration' => [
        'label' => 'TOPdesk',
        'instructions' => 'Incident and change numbers are recognised in your calendar events, browser activity, commits and pull requests, using the prefixes set in the TOPdesk settings. A suggestion that mentions one gets the customer of the TOPdesk branch.',
    ],
];
