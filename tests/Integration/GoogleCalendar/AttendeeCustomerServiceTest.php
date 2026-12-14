<?php

use App\Models\Customer;
use App\Models\TrackedDomain;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Timatic\GoogleCalendar\Services\AttendeeCustomerService;

uses(RefreshDatabase::class);

it('finds the customer whose tracked domain is the mail domain of an attendee', function () {
    $customer = Customer::factory()->create();
    TrackedDomain::factory()->create(['domain' => 'acme.com', 'customer_id' => $customer->id]);

    $customerId = new AttendeeCustomerService()->findCustomerId(['Jan@Acme.com', 'someone@unknown.org']);

    expect($customerId)->toBe($customer->id);
});

it('picks the customer most attendees belong to', function () {
    $acme = Customer::factory()->create();
    $globex = Customer::factory()->create();
    TrackedDomain::factory()->create(['domain' => 'acme.com', 'customer_id' => $acme->id]);
    TrackedDomain::factory()->create(['domain' => 'globex.com', 'customer_id' => $globex->id]);

    $customerId = new AttendeeCustomerService()->findCustomerId(['jan@acme.com', 'eva@globex.com', 'piet@globex.com']);

    expect($customerId)->toBe($globex->id);
});

it('picks the customer of the first attendee when two customers have as many attendees', function () {
    $acme = Customer::factory()->create();
    TrackedDomain::factory()->create(['domain' => 'acme.com', 'customer_id' => $acme->id]);
    TrackedDomain::factory()->create(['domain' => 'globex.com']);

    $customerId = new AttendeeCustomerService()->findCustomerId(['jan@acme.com', 'eva@globex.com']);

    expect($customerId)->toBe($acme->id);
});

it('does not count colleagues of the own organisation', function () {
    $ownOrganisation = Customer::factory()->create(['is_own_organization' => true]);
    $customer = Customer::factory()->create();
    TrackedDomain::factory()->create(['domain' => 'pionect.nl', 'customer_id' => $ownOrganisation->id]);
    TrackedDomain::factory()->create(['domain' => 'acme.com', 'customer_id' => $customer->id]);

    $customerId = new AttendeeCustomerService()->findCustomerId(['a@pionect.nl', 'b@pionect.nl', 'jan@acme.com']);

    expect($customerId)->toBe($customer->id);
});

it('ignores a mapping that only covers a path of a website', function () {
    TrackedDomain::factory()->create(['domain' => 'acme.com', 'path' => '/portal']);

    $customerId = new AttendeeCustomerService()->findCustomerId(['jan@acme.com']);

    expect($customerId)->toBeNull();
});

it('ignores a mapping a user keeps to themselves', function () {
    TrackedDomain::factory()->create(['domain' => 'acme.com', 'user_id' => User::factory()]);

    $customerId = new AttendeeCustomerService()->findCustomerId(['jan@acme.com']);

    expect($customerId)->toBeNull();
});
