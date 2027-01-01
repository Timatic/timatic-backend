<?php

declare(strict_types=1);

namespace App\Http\Controllers\Customers;

use App\DataTransferObjects\CustomerShareLink as CustomerShareLinkData;
use App\Http\Controllers\Controller;
use App\Http\Resources\CustomerShareLink as CustomerShareLinkResource;
use App\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class CustomerShareLinkController extends Controller
{
    /**
     * Create a share link for the customer, replacing any earlier link.
     *
     * The customer opens the link without logging in and sees the hours of its active budgets that are shown
     * to the customer, never their entries or prices. The token is only returned here; generate a new link if it is lost.
     */
    public function store(Customer $customer): JsonResponse
    {
        abort_unless(config()->boolean('timatic.feature.budget_portal'), 404);

        $token = Str::random(48);

        $customer->share_token_hash = hash('sha256', $token);
        $customer->save();

        return (new CustomerShareLinkResource(new CustomerShareLinkData((int) $customer->id, $token)))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Revoke the customer's share link.
     */
    public function destroy(Customer $customer): Response
    {
        $customer->share_token_hash = null;
        $customer->save();

        return response()->noContent();
    }
}
