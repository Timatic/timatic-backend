<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Budget;
use App\Support\Auth\SharedCustomerViewer;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;

class RestrictShareTokenToSharedCustomer
{
    private const array BUDGET_ROUTES = ['budgets.show', 'budget.periods.show', 'budget.time-spent-totals'];

    private const array ALLOWED_INCLUDES = ['customer', 'budgetType'];

    public function handle(Request $request, Closure $next): mixed
    {
        $viewer = $request->user();

        if (! $viewer instanceof SharedCustomerViewer) {
            return $next($request);
        }

        /** @var Route $route */
        $route = $request->route();
        $include = $request->input('include') ?? '';

        abort_unless(
            $request->isMethod('GET')
                && is_string($include)
                && array_diff(array_filter(explode(',', $include)), self::ALLOWED_INCLUDES) === [],
            403,
        );

        if ($route->getName() === 'budgets.index') {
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
