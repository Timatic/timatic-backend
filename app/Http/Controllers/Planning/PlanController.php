<?php

declare(strict_types=1);

namespace App\Http\Controllers\Planning;

use App\Http\Controllers\Controller;
use App\Http\Requests\PlanRequest;
use App\Http\Resources\Plan as PlanResource;
use App\Models\Plan;
use App\QueryFilters\DateFilterCallback;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

class PlanController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('can:viewAny,App\Models\Plan', only: ['index']),
            new Middleware('can:create,App\Models\Plan', only: ['store']),
            new Middleware('can:update,plan', only: ['update']),
            new Middleware('can:delete,plan', only: ['destroy']),
        ];
    }

    public function index(): AnonymousResourceCollection
    {
        $plans = QueryBuilder::for(Plan::class)
            ->allowedFilters([
                AllowedFilter::exact('userId', 'user_id'),
                AllowedFilter::exact('customerId', 'customer_id'),
                AllowedFilter::exact('budgetId', 'budget_id'),
                AllowedFilter::callback('startsOn', DateFilterCallback::make('starts_on')),
                AllowedFilter::callback('endsOn', DateFilterCallback::make('ends_on')),
            ])
            ->defaultSort('starts_on', 'id')
            ->jsonPaginate();

        return PlanResource::collection($plans);
    }

    public function store(PlanRequest $request): PlanResource
    {
        return new PlanResource(Plan::query()->create($request->validatedAttributes()));
    }

    public function update(PlanRequest $request, Plan $plan): PlanResource
    {
        $plan->update($request->validatedAttributes());

        return new PlanResource($plan);
    }

    public function destroy(Plan $plan, ResponseFactory $responseFactory): Response
    {
        $plan->delete();

        return $responseFactory->noContent();
    }
}
