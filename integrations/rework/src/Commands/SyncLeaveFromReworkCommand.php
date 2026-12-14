<?php

namespace Timatic\Rework\Commands;

use App\Models\Budget;
use App\Models\BudgetType;
use App\Models\Entry;
use App\Models\Integration;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Timatic\Rework\Connector;
use Timatic\Rework\DataTransferObjects\ReworkLeaveRequest;
use Timatic\Rework\DataTransferObjects\ReworkLeaveSlot;
use Timatic\Rework\Exceptions\LeaveSyncMisconfiguredException;
use Timatic\Rework\Requests\GetLeaveRequestsRequest;

class SyncLeaveFromReworkCommand extends Command
{
    protected $signature = 'rework:sync-leave {--from= : Sync the leave from this date (Y-m-d) up to today}';

    protected $description = 'Sync the approved leave of today, or from a given date, from Rework as entries in Timatic';

    public function handle(Connector $connector): int
    {
        $integration = Integration::where('type', 'rework')->first();

        if ($integration === null) {
            $this->info('No Rework integration connected.');

            return self::SUCCESS;
        }

        $config = $integration->config ?? [];

        if (! ($config['sync_leave_enabled'] ?? true)) {
            $this->info('Leave sync is disabled.');

            return self::SUCCESS;
        }

        $leaveBudget = Budget::whereHas('budgetType', fn ($q) => $q->where('id', BudgetType::LEAVE))->first()
            ?? throw LeaveSyncMisconfiguredException::missingLeaveBudget();

        $this->info('Fetching approved leave requests from Rework...');

        /** @var Collection<int, ReworkLeaveRequest> $leaveRequests */
        $leaveRequests = $connector->paginate(new GetLeaveRequestsRequest)
            ->collect()
            ->values();

        $this->info("Fetched {$leaveRequests->count()} approved leave request(s).");

        $today = CarbonImmutable::today('Europe/Amsterdam');
        $from = $this->option('from') ? CarbonImmutable::parse($this->option('from'), 'Europe/Amsterdam')->startOfDay() : $today;
        $synced = 0;

        foreach ($leaveRequests as $leaveRequest) {
            $slotsByDate = $leaveRequest->slotsBetween($from, $today)->groupBy(fn (ReworkLeaveSlot $slot): string => $slot->date->toDateString());

            if ($slotsByDate->isEmpty()) {
                continue;
            }

            $user = User::query()->where('email', $leaveRequest->userEmail)->first();

            if ($user === null) {
                $this->warn("No Timatic user found for {$leaveRequest->userEmail} — skipping.");

                continue;
            }

            foreach ($slotsByDate as $date => $slots) {
                $alreadySynced = Entry::where('user_id', $user->id)
                    ->where('budget_id', $leaveBudget->id)
                    ->whereDate('started_at', $date)
                    ->exists();

                if ($alreadySynced) {
                    $this->info("Leave for {$leaveRequest->userEmail} on {$date} already synced — skipping.");

                    continue;
                }

                foreach ($slots as $slot) {
                    $this->createEntryForSlot($user, $leaveBudget, $slot);
                    $synced++;
                }

                $this->info("Synced leave for {$leaveRequest->userEmail} on {$date}.");
            }
        }

        $this->info("Done. Synced {$synced} leave entry/entries.");

        return self::SUCCESS;
    }

    private function createEntryForSlot(User $user, Budget $leaveBudget, ReworkLeaveSlot $slot): void
    {
        $durationInMinutes = $slot->minutesForDay();
        $startedAt = $slot->date->setHour(9)->utc();
        $endedAt = $startedAt->addMinutes($durationInMinutes);

        Entry::create([
            'user_id' => $user->id,
            'user_email' => $user->email,
            'user_full_name' => $user->full_name,
            'budget_id' => $leaveBudget->id,
            'customer_id' => $leaveBudget->customer_id,
            'entry_type' => 'regular',
            'description' => 'Verlof (Rework)',
            'is_internal' => false,
            'started_at' => $startedAt,
            'ended_at' => $endedAt,
        ]);
    }
}
