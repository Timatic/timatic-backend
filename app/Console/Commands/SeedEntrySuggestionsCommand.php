<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Integrations\Tickets\TicketService;
use App\Jobs\RebuildActivities;
use App\Jobs\RebuildSuggestions;
use App\Models\Budget;
use App\Models\Event;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * @phpstan-type WorkItem array{customer?: int, ticket?: string, repository?: string, events: list<array{0: string, 1: string, 2: string, 3?: int}>}
 */
class SeedEntrySuggestionsCommand extends Command
{
    private const array PROFILES = ['developer', 'consultant'];

    private const array SOURCES = [
        'browser_focus' => 'browser',
        'calendar_event_started' => 'google_calendar',
        'claude_prompt_submitted' => 'claude_code',
    ];

    protected $signature = 'timatic:dummy-suggestions
        {--user= : Email address of the user to create suggestions for}
        {--profile=developer : Whose workdays to seed, developer or consultant}';

    protected $description = 'Seed dummy entry suggestions for a specific user';

    public function handle(TicketService $ticketService): int
    {
        $profile = $this->option('profile');

        if (! in_array($profile, self::PROFILES, true)) {
            $this->error('The profile must be one of: '.implode(', ', self::PROFILES));

            return self::FAILURE;
        }

        $email = $this->option('user') ?? $this->ask('User email address');
        $user = User::where('email', $email)->first();

        if (! $user) {
            $this->error("No user found with email: $email");

            return self::FAILURE;
        }

        $budgets = $this->budgetsOfThreeCustomers($user);

        if ($budgets->isEmpty()) {
            $this->warn('No budgets found. Skipping entry suggestion creation.');

            return self::SUCCESS;
        }

        /** @var list<list<WorkItem>> $workdays */
        $workdays = require database_path("seeders/Dummy/workdays/{$profile}.php");

        foreach ($this->lastFiveWorkdays() as $index => $date) {
            $this->replaceEvents($user, $date, $workdays[$index], $budgets);

            RebuildActivities::dispatchSync((int) $user->id, $date->toDateString());
            RebuildSuggestions::dispatchSync((int) $user->id, $date->toDateString());
        }

        collect($workdays)->flatten(1)->pluck('ticket')->filter()->unique()
            ->each(fn (string $ticketNumber) => $ticketService->lookUpTicket($ticketNumber));

        return self::SUCCESS;
    }

    /**
     * @param  list<WorkItem>  $workItems
     * @param  Collection<int, Budget>  $budgets
     */
    private function replaceEvents(User $user, CarbonImmutable $date, array $workItems, Collection $budgets): void
    {
        Event::query()
            ->where('user_id', $user->id)
            ->where('ended_at', '>=', $date->utc())
            ->where('ended_at', '<', $date->addDay()->utc())
            ->delete();

        Event::withoutEvents(function () use ($user, $date, $workItems, $budgets): void {
            foreach ($workItems as $workItem) {
                $budget = isset($workItem['customer']) ? $budgets[$workItem['customer'] % $budgets->count()] : null;

                $this->createEvents($user, $date, $workItem, $budget);
            }
        });
    }

    /** @param WorkItem $workItem */
    private function createEvents(User $user, CarbonImmutable $date, array $workItem, ?Budget $budget): void
    {
        foreach ($workItem['events'] as $event) {
            [$time, $eventTypeId, $title] = $event;
            $minutes = $event[3] ?? null;
            $moment = $date->setTimeFromTimeString($time)->utc();
            $sourceId = self::SOURCES[$eventTypeId] ?? 'github';

            Event::create([
                'user_id' => $user->id,
                'source_id' => $sourceId,
                'event_type_id' => $eventTypeId,
                'external_id' => $sourceId === 'google_calendar' ? Str::slug($title) : null,
                'customer_id' => $budget?->customer_id,
                'budget_id' => $budget?->id,
                'ticket_number' => $workItem['ticket'] ?? null,
                'title' => $title,
                'meta_data' => isset($workItem['repository']) && $sourceId === 'github' ? ['repository' => 'timatic-demo/'.$workItem['repository']] : null,
                'started_at' => $minutes === null ? null : $moment,
                'ended_at' => $moment->addMinutes($minutes ?? 0),
                'is_internal' => false,
            ]);
        }
    }

    /** @return Collection<int, Budget> */
    private function budgetsOfThreeCustomers(User $user): Collection
    {
        return Budget::query()
            ->whereIn('budget_type_id', ['project', 'support', 'retainer'])
            ->whereNull('archived_at')
            ->where(function ($query) use ($user) {
                $query->whereDoesntHave('allowedUsers')
                    ->orWhereHas('allowedUsers', fn ($q) => $q->where('users.id', $user->id));
            })
            ->inRandomOrder()
            ->get()
            ->unique('customer_id')
            ->take(3)
            ->values()
            ->toBase();
    }

    /** @return Collection<int, CarbonImmutable> */
    private function lastFiveWorkdays(): Collection
    {
        $today = CarbonImmutable::today(config('timatic.preferred_timezone'));

        return collect(range(6, 0))
            ->map(fn (int $daysAgo) => $today->subDays($daysAgo))
            ->filter(fn (CarbonImmutable $date) => $date->isWeekday())
            ->values();
    }
}
