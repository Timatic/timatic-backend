<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Budget;
use App\Support\Auth\SharedCustomerViewer;
use Closure;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\RateLimiter;

/**
 * A share token only reads what the shared customer page needs: the customer's active budgets that are shown to
 * the customer, their periods and their time spent totals.
 */
class RestrictShareTokenToSharedCustomer
{
    private const array BUDGET_ROUTES = ['budgets.show', 'budget.periods.show', 'budget.time-spent-totals'];

    private const array ALLOWED_INCLUDES = ['customer', 'budgetType'];

    private const int REQUESTS_PER_MINUTE = 120;

    public function handle(Request $request, Closure $next): mixed
    {
        $viewer = $request->user();

        if (! $viewer instanceof SharedCustomerViewer) {
            return $next($request);
        }

        $rateLimitKey = 'share-token:'.$viewer->customer->id;

        if (! RateLimiter::attempt($rateLimitKey, self::REQUESTS_PER_MINUTE, fn () => true)) {
            throw new ThrottleRequestsException(headers: ['Retry-After' => RateLimiter::availableIn($rateLimitKey)]);
        }

        /** @var Route $route */
        $route = $request->route();
        $include = $request->input('include') ?? '';

        // Array query params (?include[]=x) are refused instead of cast, which would throw
        abort_unless(
            $request->isMethod('GET')
                && is_string($include)
                && array_diff(array_filter(explode(',', $include)), self::ALLOWED_INCLUDES) === [],
            403,
        );

        if ($route->getName() === 'budgets.index') {
            // Forced instead of checked, so whatever the client filters on it never sees beyond these budgets
            $request->merge(['filter' => [
                'customerId' => (string) $viewer->customer->id,
                'showToCustomer' => 'true',
                'isArchived' => 'false',
            ]]);

            return $next($request);
        }

        $budgetId = $route->originalParameter('budget') ?? $request->input('filter.budgetId');

        abort_unless(
            in_array($route->getName(), self::BUDGET_ROUTES, true)
                && is_string($budgetId)
                && ctype_digit($budgetId)
                && Budget::query()
                    ->whereKey($budgetId)
                    ->where('customer_id', $viewer->customer->id)
                    ->showToCustomer(true)
                    ->isArchived(false)
                    ->exists(),
            403,
        );

        return $next($request);
    }
}
