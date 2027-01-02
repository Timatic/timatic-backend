<?php

declare(strict_types=1);

namespace App\Http\Controllers\Planning;

use App\Http\Controllers\Controller;
use App\Http\Requests\EmploymentHoursRequest;
use App\Http\Resources\EmploymentHours as EmploymentHoursResource;
use App\Models\EmploymentHours;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

class EmploymentHoursController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('can:viewAny,App\Models\EmploymentHours', only: ['index']),
            new Middleware('can:create,App\Models\EmploymentHours', only: ['store']),
            new Middleware('can:update,employmentHours', only: ['update']),
            new Middleware('can:delete,employmentHours', only: ['destroy']),
        ];
    }

    public function index(): AnonymousResourceCollection
    {
        $employmentHours = QueryBuilder::for(EmploymentHours::class)
            ->allowedFilters([
                AllowedFilter::exact('userId', 'user_id'),
            ])
            ->defaultSort('-effective_from')
            ->jsonPaginate();

        return EmploymentHoursResource::collection($employmentHours);
    }

    public function store(EmploymentHoursRequest $request): EmploymentHoursResource
    {
        return new EmploymentHoursResource(EmploymentHours::query()->create($request->validatedAttributes()));
    }

    public function update(EmploymentHoursRequest $request, EmploymentHours $employmentHours): EmploymentHoursResource
    {
        $employmentHours->update($request->validatedAttributes());

        return new EmploymentHoursResource($employmentHours);
    }

    public function destroy(EmploymentHours $employmentHours, ResponseFactory $responseFactory): Response
    {
        $employmentHours->delete();

        return $responseFactory->noContent();
    }
}
