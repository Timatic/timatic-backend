<?php

use App\DataTransferObjects\BudgetMutation;
use App\Models\Budget;
use App\Models\BudgetVersion;
use App\Models\Customer;
use App\Models\Entry;
use App\Services\BudgetUsageService;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use Timatic\ExactGlobe\BudgetsExactExport;
use Timatic\ExactGlobe\DataTransferObjects\LedgerMapping;
use Timatic\ExactGlobe\DataTransferObjects\MutationRow;
use Timatic\ExactGlobe\ExportProvider;

use function Pest\Laravel\mock;

uses(RefreshDatabase::class);

it('writes a credit and debit row per usage and release mutation with the mapped ledger ids', function () {
    $budget = Budget::factory()
        ->for(Customer::factory()->state(['external_id' => 'CUST-42']))
        ->create(['budget_type_id' => 'project']);

    $mutation = new BudgetMutation($budget);
    $mutation->usedCredit = BigDecimal::of('10.5');
    $mutation->expiredCredit = BigDecimal::of('2');

    $usageService = mock(BudgetUsageService::class);
    $usageService->shouldReceive('get')->andReturn(new EloquentCollection([$mutation]));

    $ledgerMappings = new Collection([
        'project' => new LedgerMapping('project', '1001', '1002', '2001', '2002'),
    ]);

    $filePath = tempnam(sys_get_temp_dir(), 'exact').'.csv';
    (new BudgetsExactExport(2026, 6, $usageService, $ledgerMappings))->export($filePath);

    $rows = array_map('str_getcsv', file($filePath));

    expect($rows)->toHaveCount(5);
    [$usageCredit, $usageDebit, $releaseCredit, $releaseDebit] = array_slice($rows, 1);
    expect($usageCredit[8])->toBe('1001')
        ->and($usageCredit[12])->toBe('+10,5')
        ->and($usageCredit[9])->toBe('CUST-42')
        ->and($usageDebit[8])->toBe('1002')
        ->and($usageDebit[12])->toBe('-10,5')
        ->and($releaseCredit[8])->toBe('2001')
        ->and($releaseCredit[12])->toBe('+2')
        ->and($releaseDebit[8])->toBe('2002')
        ->and($releaseDebit[12])->toBe('-2');
});

it('skips budgets whose type has no ledger mapping', function () {
    $budget = Budget::factory()->create(['budget_type_id' => 'support']);

    $mutation = new BudgetMutation($budget);
    $mutation->usedCredit = BigDecimal::of('8');

    $usageService = mock(BudgetUsageService::class);
    $usageService->shouldReceive('get')->andReturn(new EloquentCollection([$mutation]));

    $ledgerMappings = new Collection([
        'project' => new LedgerMapping('project', '1001', '1002', '2001', '2002'),
    ]);

    $filePath = tempnam(sys_get_temp_dir(), 'exact').'.csv';
    (new BudgetsExactExport(2026, 6, $usageService, $ledgerMappings))->export($filePath);

    expect(file($filePath))->toHaveCount(1);
});

it('builds ledger mappings from the integration config', function () {
    $provider = ExportProvider::fromConfig([
        'ledger_mapping' => [
            'project' => [
                'usage_credit' => '1001',
                'usage_debit' => '1002',
                'release_credit' => '2001',
                'release_debit' => '2002',
            ],
        ],
    ]);

    expect($provider->exportFormats())->toHaveCount(1)
        ->and($provider->exportFormats()->first()->key)->toBe('exact-globe-csv');
});

it('exposes no export formats without a ledger mapping', function () {
    $provider = ExportProvider::fromConfig([]);

    expect($provider->exportFormats())->toBeEmpty();
});

it('books an entry at midnight on the first in the month it starts', function () {
    Event::fake();
    Budget::query()->delete();
    $this->travelTo('2026-06-20 12:00:00');
    $budget = Budget::factory()
        ->has(BudgetVersion::factory()->state(['initial_minutes' => 600, 'total_price' => 1000, 'effective_from' => '2026-03-31 22:00:00']))
        ->create([
            'budget_type_id' => 'support',
            'renewal_frequency' => 'monthly',
            'started_at' => '2026-03-31 22:00:00',
            'ended_at' => '2027-03-31 22:00:00',
        ]);
    Entry::factory()->for($budget)->create(['started_at' => '2026-04-30 22:00:00', 'minutes_spent' => 180]);

    $ledgerMappings = new Collection(['support' => new LedgerMapping('support', '1001', '1002', '2001', '2002')]);
    $amounts = fn (int $month): array => (new BudgetsExactExport(2026, $month, resolve(BudgetUsageService::class), $ledgerMappings))
        ->rows()
        ->map(fn (MutationRow $row): float => $row->amount->toFloat())
        ->all();

    expect($amounts(4))->toBe([])
        ->and($amounts(5))->toBe([300.0, -300.0]);
});
