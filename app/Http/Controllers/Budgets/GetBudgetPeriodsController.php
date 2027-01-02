<?php

namespace App\Http\Controllers\Budgets;

use App\Http\Requests\BudgetPeriodsRequest;
use App\Http\Resources\Period as PeriodResource;
use App\Models\Budget;
use Carbon\Carbon;
use Dedoc\Scramble\Attributes\ExcludeRouteFromDocs;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class GetBudgetPeriodsController
{
    #[ExcludeRouteFromDocs]
    public function __invoke(BudgetPeriodsRequest $request, Budget $budget): AnonymousResourceCollection
    {
        $until = $request->validated('until');

        return PeriodResource::collection($budget->periods(
            $until === null ? null : Carbon::parse($until, config('timatic.preferred_timezone'))->endOfDay(),
        ));
    }
}
