<?php

use App\Models\Customer;
use App\Models\TrackedDomain;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Timatic\GoogleCalendar\CustomerOfAttendees;

uses(RefreshDatabase::class);

it('finds the customer whose tracked domain is the mail domain of an attendee', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->create();
    TrackedDomain::factory()->create(['domain' => 'acme.com', 'customer_id' => $customer->id]);

    $customerId = new CustomerOfAttendees()->find(['Jan@Acme.com', 'someone@unknown.org'], $user->id);

    expect($customerId)->toBe($customer->id);
});

it('picks the customer most attendees belong to', function () {
    $user = User::factory()->create();
    $acme = Customer::factory()->create();
    $globex = Customer::factory()->create();
    TrackedDomain::factory()->create(['domain' => 'acme.com', 'customer_id' => $acme->id]);
    TrackedDomain::factory()->create(['domain' => 'globex.com', 'customer_id' => $globex->id]);

    $customerId = new CustomerOfAttendees()->find(['jan@acme.com', 'eva@globex.com', 'piet@globex.com'], $user->id);

    expect($customerId)->toBe($globex->id);
});

it('finds no customer when two customers have as many attendees', function () {
    $user = User::factory()->create();
    TrackedDomain::factory()->create(['domain' => 'acme.com']);
    TrackedDomain::factory()->create(['domain' => 'globex.com']);

    $customerId = new CustomerOfAttendees()->find(['jan@acme.com', 'eva@globex.com'], $user->id);

    expect($customerId)->toBeNull();
});

it('does not count colleagues of the own organisation', function () {
    $user = User::factory()->create();
    $ownOrganisation = Customer::factory()->create(['is_own_organization' => true]);
    $customer = Customer::factory()->create();
    TrackedDomain::factory()->create(['domain' => 'pionect.nl', 'customer_id' => $ownOrganisation->id]);
    TrackedDomain::factory()->create(['domain' => 'acme.com', 'customer_id' => $customer->id]);

    $customerId = new CustomerOfAttendees()->find(['a@pionect.nl', 'b@pionect.nl', 'jan@acme.com'], $user->id);

    expect($customerId)->toBe($customer->id);
});

it('ignores a mapping that only covers a path of a website', function () {
    $user = User::factory()->create();
    TrackedDomain::factory()->create(['domain' => 'acme.com', 'path' => '/portal']);

    $customerId = new CustomerOfAttendees()->find(['jan@acme.com'], $user->id);

    expect($customerId)->toBeNull();
});

it('prefers the mapping of the user over a shared one and ignores those of other users', function () {
    $user = User::factory()->create();
    $shared = Customer::factory()->create();
    $own = Customer::factory()->create();
    TrackedDomain::factory()->create(['domain' => 'acme.com', 'customer_id' => $own->id, 'user_id' => $user->id]);
    TrackedDomain::factory()->create(['domain' => 'acme.com', 'customer_id' => $shared->id]);
    TrackedDomain::factory()->create(['domain' => 'acme.com', 'user_id' => User::factory()]);

    $customerId = new CustomerOfAttendees()->find(['jan@acme.com'], $user->id);

    expect($customerId)->toBe($own->id);
});
