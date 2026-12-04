<?php

use App\Models\Customer;
use App\Models\CustomerEmailDomain;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\Concerns\LoginUser;

uses(LoginUser::class);

uses(RefreshDatabase::class);

uses(WithFaker::class);

it('cannot delete a customer', function () {
    test()->loginUser(['user']);

    /** @var Customer $customer */
    $customer = Customer::factory()->create();

    $this->delete('customers/'.$customer->id)->assertForbidden();
});

it('releases the email domains of a deleted customer', function () {
    $this->loginUser(permissions: ['customers.delete']);
    $customer = CustomerEmailDomain::factory()->create(['domain' => 'acme.com'])->customer;

    $this->delete('customers/'.$customer->id)->assertNoContent();

    expect(CustomerEmailDomain::query()->where('domain', 'acme.com')->exists())->toBeFalse();
});
