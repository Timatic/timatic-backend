<?php

namespace App\Http\Controllers\Usage;

use App\Http\Controllers\Controller;
use App\Http\Requests\ActiveUserTotalsRequest;
use App\Http\Resources\ActiveUserTotal as ActiveUserTotalResource;
use App\Services\ActiveUsersService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class GetActiveUserTotalsController extends Controller
{
    /**
     * The number of active users per month, one row for every month in the range.
     */
    public function __invoke(ActiveUserTotalsRequest $request, ActiveUsersService $activeUsers): AnonymousResourceCollection
    {
        return ActiveUserTotalResource::collection($activeUsers->totals(
            $request->string('filter.from')->toString(),
            $request->string('filter.to')->toString(),
        ));
    }
}
