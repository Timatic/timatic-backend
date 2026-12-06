<?php

use App\Models\Integration;
use Tests\Concerns\LoginUser;

uses(LoginUser::class);

it('lists topdesk as an active company managed integration once its credentials are set', function () {
    $this->loginUser();
    Integration::factory()->create([
        'type' => 'topdesk',
        'config' => ['base_url' => 'https://acme.topdesk.net', 'username' => 'u', 'api_token' => 't'],
    ]);

    $response = $this->getJson(route('suggestion-integrations.index'))->assertOk();

    $topdesk = collect($response->json('data'))->firstWhere('id', 'topdesk');

    expect($topdesk['attributes']['label'])->toBe('TOPdesk')
        ->and($topdesk['attributes']['iconUrl'])->toEndWith('/icons/topdesk.svg')
        ->and($topdesk['attributes']['isCompanyManaged'])->toBeTrue()
        ->and($topdesk['attributes']['isActive'])->toBeTrue();
});
