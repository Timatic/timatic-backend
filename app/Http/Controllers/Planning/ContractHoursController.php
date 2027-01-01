<?php

declare(strict_types=1);

namespace App\Http\Controllers\Planning;

use App\Http\Controllers\Controller;
use App\Http\Requests\ContractHoursRequest;
use App\Http\Resources\ContractHours as ContractHoursResource;
use App\Models\ContractHours;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

class ContractHoursController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('can:viewAny,App\Models\ContractHours', only: ['index']),
            new Middleware('can:create,App\Models\ContractHours', only: ['store']),
            new Middleware('can:update,contractHours', only: ['update']),
            new Middleware('can:delete,contractHours', only: ['destroy']),
        ];
    }

    public function index(): AnonymousResourceCollection
    {
        $contractHours = QueryBuilder::for(ContractHours::class)
            ->allowedFilters([
                AllowedFilter::exact('userId', 'user_id'),
            ])
            ->defaultSort('-effective_from')
            ->jsonPaginate();

        return ContractHoursResource::collection($contractHours);
    }

    public function store(ContractHoursRequest $request): ContractHoursResource
    {
        return new ContractHoursResource(ContractHours::query()->create($request->validatedAttributes()));
    }

    public function update(ContractHoursRequest $request, ContractHours $contractHours): ContractHoursResource
    {
        $contractHours->update($request->validatedAttributes());

        return new ContractHoursResource($contractHours);
    }

    public function destroy(ContractHours $contractHours, ResponseFactory $responseFactory): Response
    {
        $contractHours->delete();

        return $responseFactory->noContent();
    }
}
