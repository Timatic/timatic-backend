<?php

namespace App\Http\Controllers\Usage;

use App\Http\Controllers\Controller;
use App\Http\Requests\ActiveUsersRequest;
use App\Http\Resources\ActiveUser as ActiveUserResource;
use App\Services\ActiveUsersService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class GetActiveUsersController extends Controller
{
    /**
     * The users who were active in one month, in the order they first became active.
     */
    public function __invoke(ActiveUsersRequest $request, ActiveUsersService $activeUsers): AnonymousResourceCollection
    {
        return ActiveUserResource::collection(
            $activeUsers->forPeriod($request->string('filter.period')->toString())
        );
    }
}
