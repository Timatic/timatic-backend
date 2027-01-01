<?php

declare(strict_types=1);

namespace App\Http\Controllers\Planning;

use App\Http\Controllers\Controller;
use App\Http\Requests\BudgetPlanningsRequest;
use App\Http\Resources\BudgetPlanning as BudgetPlanningResource;
use App\Services\BudgetPlanningService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class GetBudgetPlanningsController extends Controller
{
    public function __invoke(BudgetPlanningsRequest $request, BudgetPlanningService $budgetPlanningService): AnonymousResourceCollection
    {
        return BudgetPlanningResource::collection($budgetPlanningService->forYear((int) $request->validated('filter.year')));
    }
}
