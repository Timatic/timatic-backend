<?php

use App\Integrations\Settings\SettingsRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\Concerns\LoginUser;

uses(LoginUser::class);

uses(RefreshDatabase::class);

uses(WithFaker::class);

it('returns the default hourly rate', function () {
    $this->loginUser();
    config(['timatic.default_hourly_rate' => '85']);

    $this->getJson('settings')
        ->assertSuccessful()
        ->assertJsonPath('data.attributes.defaultHourlyRate', 85);
});

it('returns whether the description is optional on an entry with a ticket', function () {
    $this->loginUser();
    config(['timatic.description_is_optional_with_ticket' => true]);

    $this->getJson('settings')
        ->assertSuccessful()
        ->assertJsonPath('data.attributes.descriptionIsOptionalWithTicket', true);
});

it('returns after how many days entries are locked', function () {
    $this->loginUser();
    config(['timatic.entries_locked_after_days' => 365]);

    $this->getJson('settings')
        ->assertSuccessful()
        ->assertJsonPath('data.attributes.entriesLockedAfterDays', 365);
});

it('returns whether capacity planning is on', function () {
    $this->loginUser();

    $this->getJson('settings')->assertSuccessful()->assertJsonPath('data.attributes.hasCapacityPlanning', false);

    config(['timatic.feature.capacity_planning' => true]);

    $this->getJson('settings')->assertSuccessful()->assertJsonPath('data.attributes.hasCapacityPlanning', true);
});

it('includes the attributes that packages registered', function () {
    $this->loginUser();
    app(SettingsRegistry::class)->register('subscription', fn (): array => ['plan' => 'team']);

    $this->getJson('settings')
        ->assertSuccessful()
        ->assertJsonPath('data.attributes.subscription.plan', 'team');
});

it('lets its own settings win over a registered attribute', function () {
    $this->loginUser();
    config(['timatic.default_hourly_rate' => '85']);
    app(SettingsRegistry::class)->register('defaultHourlyRate', fn (): int => 1);

    $this->getJson('settings')
        ->assertSuccessful()
        ->assertJsonPath('data.attributes.defaultHourlyRate', 85);
});

it('refuses a second registration of the same attribute', function () {
    $registry = app(SettingsRegistry::class);
    $registry->register('subscription', fn (): null => null);

    $registry->register('subscription', fn (): null => null);
})->throws(InvalidArgumentException::class);
