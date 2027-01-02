<?php

declare(strict_types=1);

namespace App\Http\Controllers\Planning;

use App\Http\Controllers\Controller;
use App\Http\Requests\BudgetPlanningMonthsRequest;
use App\Http\Resources\BudgetPlanningMonth as BudgetPlanningMonthResource;
use App\Services\BudgetPlanningService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class GetBudgetPlanningMonthsController extends Controller
{
    public function __invoke(BudgetPlanningMonthsRequest $request, BudgetPlanningService $budgetPlanningService): AnonymousResourceCollection
    {
        return BudgetPlanningMonthResource::collection($budgetPlanningService->forYear((int) $request->validated('filter.year')));
    }
}
