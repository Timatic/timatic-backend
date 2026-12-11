<?php

namespace App\Integrations\Tickets;

use App\DataTransferObjects\Ticket;
use App\DataTransferObjects\TicketMapping;
use App\Models\Customer;
use App\Models\Integration;
use App\Models\Ticket as KnownTicket;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class TicketService
{
    private const string LOOKED_UP_CACHE_PREFIX = 'tickets.looked_up.';

    private const int HOURS_BETWEEN_LOOKUPS = 1;

    public function __construct(private readonly TicketProviderRegistry $registry) {}

    /** @return Collection<int, Ticket> */
    public function searchTickets(?Customer $customer, ?string $search, ?User $user): Collection
    {
        return $this->resolveProviders()
            ->flatMap(fn (TicketProviderInterface $provider) => $provider->searchTickets($customer, $search, $user));
    }

    public function fetchTicketDetails(string $key): ?Ticket
    {
        // A key outside every mapped project can still exist at a provider, so then ask them all.
        $providers = $this->providersMatching($key)
            ->whenEmpty(fn () => $this->resolveProviders());

        foreach ($providers as $provider) {
            $details = $provider->fetchTicketDetails($key);

            if ($details !== null) {
                return $details;
            }
        }

        return null;
    }

    public function fetchTicketByKey(string $key): ?Ticket
    {
        // A key outside every mapped project can still exist at a provider, so then ask them all.
        $providers = $this->providersMatching($key)
            ->whenEmpty(fn () => $this->resolveProviders());

        foreach ($providers as $integrationId => $provider) {
            $ticket = $provider->fetchTicketByKey($key);

            if ($ticket !== null) {
                $this->remember($ticket, $integrationId);

                return $ticket;
            }
        }

        return null;
    }

    public function hasCachedTicket(string $key): bool
    {
        return Cache::has(self::LOOKED_UP_CACHE_PREFIX.$key)
            || KnownTicket::query()->where('number', $key)->exists();
    }

    public function lookUpTicket(string $key): void
    {
        Cache::put(self::LOOKED_UP_CACHE_PREFIX.$key, true, now()->addHours(self::HOURS_BETWEEN_LOOKUPS));

        $this->fetchTicketByKey($key);
    }

    public function findMappingByTicketKey(string $key): ?TicketMapping
    {
        foreach ($this->providersMatching($key) as $provider) {
            $mapping = $provider->findMappingByTicketKey($key);

            if ($mapping !== null) {
                return $mapping;
            }
        }

        return null;
    }

    /** @return array<string, string> */
    public function ticketKeyPatterns(): array
    {
        return array_map(fn ($class) => $class::ticketKeyPattern(), $this->registry->all());
    }

    private function remember(Ticket $ticket, int $integrationId): void
    {
        KnownTicket::query()->updateOrCreate(
            ['number' => $ticket->number],
            [
                'integration_id' => $integrationId,
                'external_id' => $ticket->id,
                'type' => $ticket->type,
                'title' => $ticket->title,
                'url' => $ticket->url,
                'opened_at' => $ticket->created_at,
                'closed_at' => $ticket->closed_at,
            ],
        );
    }

    /** @return Collection<int, TicketProviderInterface> */
    private function providersMatching(string $key): Collection
    {
        return $this->resolveProviders()
            ->filter(fn (TicketProviderInterface $provider) => preg_match('/^(?:'.$provider::ticketKeyPattern().')$/i', $key) === 1);
    }

    /** @return Collection<int, TicketProviderInterface> */
    private function resolveProviders(): Collection
    {
        return collect(Integration::whereIn('type', array_keys($this->registry->all()))->get())
            ->mapWithKeys(fn (Integration $integration) => [$integration->id => $this->registry->makeProvider(
                $integration->type,
                [...($integration->config ?? []), 'integration_id' => $integration->id],
            )]);
    }
}
