<?php

namespace App\Http\Controllers\Suggestions;

use App\Http\Controllers\Controller;
use App\Http\Requests\EventCollectionRequest;
use App\Http\Requests\EventRequest;
use App\Http\Resources\Event as EventResource;
use App\Integrations\Tickets\TicketService;
use App\Models\Budget;
use App\Models\Customer;
use App\Models\Event;
use App\Models\User;
use App\QueryFilters\DateFilterCallback;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Arr;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

class EventController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('can:viewAny,App\Models\Event', only: ['index']),
            new Middleware('can:view,event', only: ['show']),
            new Middleware('can:create,App\Models\Event', only: ['create', 'store']),
            new Middleware('can:update,event', only: ['edit', 'update']),
            new Middleware('can:delete,event', only: ['destroy']),
        ];
    }

    public function index(EventCollectionRequest $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();

        $events = QueryBuilder::for(Event::query()->whereBelongsTo($user))
            ->allowedFilters([
                AllowedFilter::exact('sourceId', 'source_id'),
                AllowedFilter::callback('endedAt', DateFilterCallback::make('ended_at')),
            ])
            ->defaultSort('-ended_at')
            ->jsonPaginate();

        return EventResource::collection($events);
    }

    public function store(EventRequest $request, TicketService $ticketService): EventResource
    {
        $attributes = $request->validatedAttributes();

        $externalCustomerId = Arr::get($request->validatedAttributes(), 'customer_external_id');
        $externalUserId = Arr::get($request->validatedAttributes(), 'user_external_id');

        if ($externalCustomerId) {
            try {
                /** @var Customer $customer */
                $customer = Customer::query()->where('external_id', $externalCustomerId)->sole();
                $attributes['customer_id'] = $customer->id;
            } catch (ModelNotFoundException $exception) {
            }
        }

        if ($externalUserId) {
            /** @var User $user */
            $user = User::query()->where('external_id', $externalUserId)->sole();
            $attributes['user_id'] = $user->id;
        }

        $ticketNumber = Arr::get($attributes, 'ticket_number');

        if (! is_string($ticketNumber) || $ticketNumber === '') {
            $ticketNumber = $ticketService->findTicketKeyInText(
                (string) Arr::get($attributes, 'title'),
                (string) Arr::get($attributes, 'description'),
            );
            $attributes['ticket_number'] = $ticketNumber;
        }

        if ($ticketNumber !== null) {
            $mapping = $ticketService->findMappingByTicketKey($ticketNumber);

            // A ticket belongs to one customer, so its mapping wins; a sent budget only survives when it belongs to that customer.
            if ($mapping !== null) {
                $attributes['customer_id'] = $mapping->customer_id;

                if ($mapping->budget_id) {
                    $attributes['budget_id'] = $mapping->budget_id;
                } else {
                    $attributes['budget_id'] = Budget::query()
                        ->whereKey($attributes['budget_id'] ?? null)
                        ->where('customer_id', $mapping->customer_id)
                        ->value('id');
                }
            }
        }

        $event = Event::query()->create($attributes);

        return new EventResource($event);
    }

    public function show(Event $event): EventResource
    {
        return new EventResource($event);
    }

    public function update(EventRequest $request, Event $event): EventResource
    {
        $event->update($request->validatedAttributes());

        return new EventResource($event);
    }

    /**
     * @throws Exception
     */
    public function destroy(Event $event): Response
    {
        $event->delete();

        return response()->noContent();
    }
}
