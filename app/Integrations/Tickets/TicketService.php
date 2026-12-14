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
    private const string MISS_CACHE_PREFIX = 'tickets.miss.';

    private const int HOURS_A_TICKET_STAYS_CACHED = 24;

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
        return Cache::has(self::MISS_CACHE_PREFIX.$key)
            || KnownTicket::query()
                ->where('number', $key)
                ->where('cached_at', '>', now()->subHours(self::HOURS_A_TICKET_STAYS_CACHED))
                ->exists();
    }

    public function lookUpTicket(string $key): void
    {
        if ($this->fetchTicketByKey($key) === null) {
            Cache::put(self::MISS_CACHE_PREFIX.$key, true, now()->addHours(self::HOURS_A_TICKET_STAYS_CACHED));
        }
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

    public function findTicketInText(string ...$texts): ?Ticket
    {
        $key = $this->findTicketKeyInText(...$texts);

        return $key === null ? null : $this->fetchTicketByKey($key);
    }

    public function findTicketKeyInText(string ...$texts): ?string
    {
        foreach ($this->ticketKeyPatterns() as $pattern) {
            foreach ($texts as $text) {
                if (preg_match('/\b('.$pattern.')\b/i', $text, $matches)) {
                    return str_contains($matches[1], '#') ? $matches[1] : strtoupper($matches[1]);
                }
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
                'opened_at' => $ticket->opened_at,
                'closed_at' => $ticket->closed_at,
                'cached_at' => now(),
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
