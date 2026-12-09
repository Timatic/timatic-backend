<?php

use App\DataTransferObjects\SubscriptionSummary;
use App\Enums\SubscriptionState;
use App\Integrations\Billing\BillingProviderInterface;
use App\Integrations\Billing\BillingProviderRegistry;
use Carbon\CarbonImmutable;
use Tests\Concerns\LoginUser;

uses(LoginUser::class);

class ActiveTrialBillingProvider implements BillingProviderInterface
{
    public function subscription(): SubscriptionSummary
    {
        return new SubscriptionSummary(
            state: SubscriptionState::Trial,
            plan: 'team',
            trialEndsAt: CarbonImmutable::parse('2026-12-18T00:00:00+00:00'),
            notice: '9 days left in your trial.',
            noticeLevel: 'info',
        );
    }

    public function allowsWrites(): bool
    {
        return true;
    }
}

class ReadOnlyBillingProvider implements BillingProviderInterface
{
    public function subscription(): SubscriptionSummary
    {
        return new SubscriptionSummary(
            state: SubscriptionState::ReadOnly,
            notice: 'Timatic is read-only.',
            noticeLevel: 'critical',
        );
    }

    public function allowsWrites(): bool
    {
        return false;
    }
}

beforeEach(function () {
    $this->loginUser(permissions: ['user', 'entries.create']);
});

it('has no subscription without a billing provider', function () {
    $this->getJson('settings')
        ->assertSuccessful()
        ->assertJsonPath('data.attributes.subscription', null);
});

it('shares the subscription summary through the settings', function () {
    app(BillingProviderRegistry::class)->register(ActiveTrialBillingProvider::class);

    $this->getJson('settings')
        ->assertSuccessful()
        ->assertJsonPath('data.attributes.subscription.state', 'trial')
        ->assertJsonPath('data.attributes.subscription.plan', 'team')
        ->assertJsonPath('data.attributes.subscription.trialEndsAt', '2026-12-18T00:00:00+00:00')
        ->assertJsonPath('data.attributes.subscription.notice', '9 days left in your trial.')
        ->assertJsonPath('data.attributes.subscription.noticeLevel', 'info');
});

it('refuses to store anything while the installation is read-only', function () {
    app(BillingProviderRegistry::class)->register(ReadOnlyBillingProvider::class);

    $this->postJson('entries', [])
        ->assertStatus(402)
        ->assertJsonPath('errors.0.code', 'read_only');
});

it('keeps reading while the installation is read-only', function () {
    app(BillingProviderRegistry::class)->register(ReadOnlyBillingProvider::class);

    $this->getJson('settings')->assertSuccessful();
});

it('accepts one billing provider only', function () {
    $registry = app(BillingProviderRegistry::class);
    $registry->register(ActiveTrialBillingProvider::class);

    $registry->register(ReadOnlyBillingProvider::class);
})->throws(LogicException::class);
