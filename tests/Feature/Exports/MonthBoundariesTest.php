<?php

declare(strict_types=1);

use App\DataTransferObjects\BudgetMutation;
use App\DataTransferObjects\ExportParameters;
use App\Exports\BudgetsExport;
use App\Exports\EntriesExport;
use App\Exports\MonthlyBudgetsExport;
use App\Exports\UsersMonthlySummaryExport;
use App\Models\Budget;
use App\Models\BudgetType;
use App\Models\BudgetVersion;
use App\Models\Entry;
use App\Services\BudgetUsageService;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use OpenSpout\Reader\XLSX\Reader;

uses(RefreshDatabase::class);

beforeEach(function () {
    Event::fake();
    Budget::query()->delete();
    $this->travelTo('2026-06-20 12:00:00');
});

it('reports an entry at midnight on the first and the renewal in the month they start', function (string $budgetStart, string $midnight, array $firstMonth, array $secondMonth, bool $unusedHoursExpire, array $firstAmounts, array $secondAmounts) {
    BudgetType::query()->update(['unused_hours_expire' => $unusedHoursExpire]);
    $budget = Budget::factory()
        ->has(BudgetVersion::factory()->state(['initial_minutes' => 600, 'total_price' => 1000, 'effective_from' => $budgetStart]))
        ->create([
            'budget_type_id' => 'support',
            'renewal_frequency' => 'monthly',
            'started_at' => $budgetStart,
            'ended_at' => '2027-12-31 23:00:00',
        ]);
    Entry::factory()->for($budget)->create(['started_at' => $budget->started_at->addDays(9), 'minutes_spent' => 480]);
    Entry::factory()->for($budget)->create(['started_at' => $midnight, 'minutes_spent' => 180]);

    $amounts = fn (int $year, int $month): array => array_map(
        fn (BigDecimal $amount): float => $amount->toFloat(),
        array_filter((array) (new MonthlyBudgetsExport($year, $month, resolve(BudgetUsageService::class)))->collection()->sole(), fn ($value): bool => $value instanceof BigDecimal),
    );

    expect($amounts(...$firstMonth))->toEqual($firstAmounts)
        ->and($amounts(...$secondMonth))->toEqual($secondAmounts);
})->with([
    'summer time' => ['2026-03-31 22:00:00', '2026-04-30 22:00:00', [2026, 4], [2026, 5]],
    'winter time' => ['2025-11-30 23:00:00', '2025-12-31 23:00:00', [2025, 12], [2026, 1]],
])->with([
    'unused hours expire' => [
        true,
        ['startBalance' => 1000.0, 'renewedCredit' => 0.0, 'usedCredit' => 800.0, 'usedOutOfBudget' => 0.0, 'expiredCredit' => 200.0, 'endBalance' => 0.0],
        ['startBalance' => 0.0, 'renewedCredit' => 1000.0, 'usedCredit' => 300.0, 'usedOutOfBudget' => 0.0, 'expiredCredit' => 700.0, 'endBalance' => 0.0],
    ],
    'running balance' => [
        false,
        ['startBalance' => 1000.0, 'renewedCredit' => 0.0, 'usedCredit' => 800.0, 'usedOutOfBudget' => 0.0, 'expiredCredit' => 0.0, 'endBalance' => 200.0],
        ['startBalance' => 200.0, 'renewedCredit' => 1000.0, 'usedCredit' => 300.0, 'usedOutOfBudget' => 0.0, 'expiredCredit' => 0.0, 'endBalance' => 900.0],
    ],
]);

it('reports the renewal of a budget that is archived later that month', function (bool $alignToMonthStart, string $budgetStart, float $startBalance, float $expiredCredit) {
    config(['timatic.feature.align_periods_to_month_start' => $alignToMonthStart]);
    BudgetType::query()->update(['unused_hours_expire' => true]);
    $budget = Budget::factory()
        ->has(BudgetVersion::factory()->state(['initial_minutes' => 600, 'total_price' => 1000, 'effective_from' => $budgetStart]))
        ->create([
            'budget_type_id' => 'support',
            'renewal_frequency' => 'monthly',
            'started_at' => $budgetStart,
            'ended_at' => '2027-03-31 22:00:00',
            'archived_at' => '2026-05-20 10:00:00',
        ]);
    Entry::factory()->for($budget)->create(['started_at' => '2026-05-18 10:00:00', 'minutes_spent' => 180]);

    /** @var BudgetMutation $mutation */
    $mutation = (new MonthlyBudgetsExport(2026, 5, resolve(BudgetUsageService::class)))->collection()->sole();

    expect($mutation->startBalance->toFloat())->toBe($startBalance)
        ->and($mutation->renewedCredit->toFloat())->toBe(1000.0)
        ->and($mutation->usedCredit->toFloat())->toBe(300.0)
        ->and($mutation->expiredCredit->toFloat())->toBe($expiredCredit)
        ->and($mutation->endBalance->toFloat())->toBe(0.0);
})->with([
    'renewal on the first' => [true, '2026-03-31 22:00:00', 0.0, 700.0],
    'renewal during the month' => [false, '2026-04-14 22:00:00', 1000.0, 1700.0],
]);

it('exports an entry at midnight on the first in the month and year it starts', function () {
    Entry::factory()->create(['started_at' => '2025-12-31 23:00:00', 'minutes_spent' => 180]);

    $december = new ExportParameters(2025, 12);
    $january = new ExportParameters(2026, 1);
    $year2025 = new ExportParameters(2025, null);

    expect((new EntriesExport($december->start(), $december->end()))->collection())->toBeEmpty()
        ->and((new EntriesExport($year2025->start(), $year2025->end()))->collection())->toBeEmpty()
        ->and((new EntriesExport($january->start(), $january->end()))->collection()->sole()->startedAt)->toBe('01-01-2026')
        ->and((new UsersMonthlySummaryExport($december->start(), $december->end()))->collection())->toBeEmpty()
        ->and((float) (new UsersMonthlySummaryExport($january->start(), $january->end()))->collection()->sole()->total)->toBe(3.0);
});

it('shows the dates of budgets and invoiced entries in the preferred timezone', function () {
    $budget = Budget::factory()
        ->has(BudgetVersion::factory()->state(['effective_from' => '2026-03-31 22:00:00']))
        ->create([
            'started_at' => '2026-03-31 22:00:00',
            'ended_at' => '2026-12-31 23:00:00',
        ]);
    Entry::factory()->for($budget)->create(['started_at' => '2026-04-10 10:00:00', 'invoiced_at' => '2026-04-30 22:30:00']);

    $monthlyExport = new MonthlyBudgetsExport(2026, 6, resolve(BudgetUsageService::class));
    $filePath = tempnam(sys_get_temp_dir(), 'budgets').'.xlsx';
    (new BudgetsExport)->export($filePath);
    $reader = new Reader;
    $reader->open($filePath);
    $reader->getSheetIterator()->rewind();
    $rows = iterator_to_array($reader->getSheetIterator()->current()->getRowIterator(), false);
    $reader->close();
    $april = new ExportParameters(2026, 4);

    expect(array_slice($monthlyExport->map($monthlyExport->collection()->sole()), 6, 2))->toBe(['01-04-2026', '01-01-2027'])
        ->and(array_slice($rows[1]->toArray(), 6, 2))->toBe(['01-04-2026', '01-01-2027'])
        ->and((new EntriesExport($april->start(), $april->end()))->collection()->sole()->invoicedAt)->toBe('01-05-2026');
});
