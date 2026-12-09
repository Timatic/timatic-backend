<?php

namespace App\Console\Commands;

use App\Models\MonthlyActiveUser;
use App\Queries\ActiveUsersPerMonth;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CloseActiveUsersMonthCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'active-users:close-month {period? : The month to close as Y-m, the previous month by default}';

    /**
     * @var string
     */
    protected $description = 'Store who was active in a month, so the count no longer changes when entries are edited later';

    public function handle(): int
    {
        $period = $this->argument('period')
            ?? CarbonImmutable::now(config()->string('timatic.preferred_timezone'))->subMonthNoOverflow()->format('Y-m');

        if (MonthlyActiveUser::query()->where('period', $period)->exists()) {
            $this->components->info("{$period} is already closed.");

            return self::SUCCESS;
        }

        $activeUsers = ActiveUsersPerMonth::forPeriod($period);

        DB::transaction(function () use ($activeUsers, $period) {
            foreach ($activeUsers as $activeUser) {
                MonthlyActiveUser::query()->create([
                    'period' => $period,
                    'user_id' => $activeUser->user_id,
                    'first_activity_at' => $activeUser->first_activity_at,
                ]);
            }
        });

        $this->components->info("Closed {$period} with {$activeUsers->count()} active users.");

        return self::SUCCESS;
    }
}
