<?php

declare(strict_types=1);

namespace App\Integrations\Git;

use App\DataTransferObjects\GitRemote;
use App\DataTransferObjects\GitRepositoryMapping;
use App\DataTransferObjects\TicketAction;
use App\Models\Integration;
use Illuminate\Support\Collection;

class GitRepositoryService
{
    public function __construct(private readonly GitProviderRegistry $registry) {}

    public function findMappingByRemote(GitRemote $remote): ?GitRepositoryMapping
    {
        $types = array_keys(array_filter(
            $this->registry->all(),
            fn (string $class) => in_array($remote->host, $class::hosts(), true),
        ));

        foreach (Integration::whereIn('type', $types)->get() as $integration) {
            $mapping = $this->registry
                ->makeProvider($integration->type, [...($integration->config ?? []), 'integration_id' => $integration->id])
                ->findMappingByRemote($remote);

            if ($mapping !== null) {
                return $mapping;
            }
        }

        return null;
    }

    /** @return Collection<int, TicketAction> */
    public function findTicketActions(string $ticketId): Collection
    {
        // Events belong to a source, not to an integration, so ask one provider per type.
        return Integration::whereIn('type', array_keys($this->registry->all()))->get()
            ->unique('type')
            ->flatMap(fn (Integration $integration) => $this->registry
                ->makeProvider($integration->type, [...($integration->config ?? []), 'integration_id' => $integration->id])
                ->findTicketActions($ticketId))
            ->values();
    }
}
