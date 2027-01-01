<?php

namespace App\Http\Controllers\Budgets;

use App\Http\Controllers\Controller;
use App\Http\Requests\BudgetTypeRequest;
use App\Http\Resources\BudgetType as BudgetTypeResource;
use App\Models\BudgetType;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Str;

class BudgetTypeController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('can:viewAny,App\Models\BudgetType', only: ['index']),
            new Middleware('can:view,budget_type', only: ['show']),
            new Middleware('can:create,App\Models\BudgetType', only: ['create', 'store']),
            new Middleware('can:update,budget_type', only: ['edit', 'update']),
            new Middleware('can:delete,budget_type', only: ['destroy']),
        ];
    }

    public function index(): AnonymousResourceCollection
    {
        return BudgetTypeResource::collection(BudgetType::query()->withExists('customerBudgets')->get());
    }

    public function store(BudgetTypeRequest $request): BudgetTypeResource
    {
        $budgetType = new BudgetType($request->validatedAttributes());
        $budgetType->id = Str::slug($budgetType->title, '_');
        $budgetType->save();

        return new BudgetTypeResource($budgetType->refresh()->loadExists('customerBudgets'));
    }

    public function update(BudgetTypeRequest $request, BudgetType $budgetType): BudgetTypeResource
    {
        $budgetType->update($request->validatedAttributes());

        return new BudgetTypeResource($budgetType->loadExists('customerBudgets'));
    }
}
