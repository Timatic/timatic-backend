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
        'field_incident_key_pattern' => 'Incident key pattern',
        'field_incident_key_pattern_helper' => 'Regex pattern used to detect incident numbers in text (e.g. IMX\d+ or I\s\d+).',
        'field_change_key_pattern' => 'Change key pattern',
        'field_change_key_pattern_helper' => 'Regex pattern used to detect change numbers in text (e.g. C\s\d+).',
        'action_save' => 'Save',
        'notification_saved' => 'Settings saved.',
    ],
];
