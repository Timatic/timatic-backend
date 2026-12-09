<?php

namespace App\Http\Middleware;

use App\Exceptions\JsonApiException;
use App\Integrations\Billing\BillingProviderRegistry;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks every request that stores something while the billing provider says the installation is
 * read-only. Reading and exporting keep working. The billing package's own routes, such as paying an
 * open invoice, are registered outside the group that carries this middleware.
 */
class EnsureWritesAllowed
{
    public function __construct(private readonly BillingProviderRegistry $billing) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethodSafe() && ! $this->billing->allowsWrites()) {
            throw new JsonApiException(402, [[
                'status' => '402',
                'code' => 'read_only',
                'title' => 'Timatic is read-only',
                'detail' => 'Nothing new can be stored until the open invoice is paid.',
            ]]);
        }

        return $next($request);
    }
}
