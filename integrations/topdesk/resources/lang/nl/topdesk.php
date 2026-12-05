<?php

return [
    'settings' => [
        'field_title' => 'Titel',
        'section_connection' => 'Verbindingsgegevens',
        'field_base_url' => 'TOPdesk URL',
        'field_username' => 'Gebruikersnaam',
        'field_api_token' => 'Applicatiewachtwoord',
        'field_api_token_helper_stored' => 'Er is een applicatiewachtwoord opgeslagen. Laat leeg om het te behouden of vul een nieuw in om het te vervangen.',
        'section_advanced' => 'Geavanceerd',
        'field_branch_match_field' => 'Vestiging-koppelveld',
        'field_branch_match_field_helper' => 'TOPdesk vestigingsveld dat vergeleken wordt met het externe ID van de Timatic klant.',
        'field_incident_prefix' => 'Prefix voor meldingsnummers',
        'field_incident_prefix_helper' => 'Het vaste begin van een meldingsnummer, zoals het in TOPdesk vóór de cijfers staat. Alleen nummers met deze prefix worden in TOPdesk opgezocht.',
        'field_change_prefix' => 'Prefix voor wijzigingsnummers',
        'field_change_prefix_helper' => 'Het vaste begin van een wijzigingsnummer, zoals het in TOPdesk vóór de cijfers staat. Alleen nummers met deze prefix worden in TOPdesk opgezocht.',
        'action_save' => 'Opslaan',
        'notification_saved' => 'Instellingen opgeslagen.',
    ],
    'integration' => [
        'label' => 'TOPdesk',
        'instructions' => 'Melding- en wijzigingsnummers worden herkend in je agenda-afspraken, browseractiviteit, commits en pull requests, aan de hand van de prefixen in de TOPdesk-instellingen. Een suggestie die zo\'n nummer noemt krijgt de klant van de TOPdesk-vestiging.',
    ],
];
