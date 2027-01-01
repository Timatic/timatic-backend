<?php

declare(strict_types=1);

use App\Models\Budget;
use App\Models\BudgetVersion;
use App\Models\Entry;
use App\Models\Integration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;
use Timatic\Jira\Models\EpicMapping;
use Timatic\Jira\Models\ProjectMapping;
use Timatic\Jira\Models\UserMapping;
use Timatic\Jira\Requests\GetIssuesRequest;
use Timatic\Jira\Requests\GetUserByAccountIdRequest;
use Timatic\Tempo\Requests\GetDeletedWorklogsRequest;
use Timatic\Tempo\Requests\GetWorklogsRequest;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-11-20 12:00:00');
});

afterEach(function () {
    MockClient::destroyGlobal();
});

it('creates an entry with the real author for a worklog changed in Tempo and stores the next sync position', function () {
    // Given
    $jira = Integration::factory()->create(['type' => 'jira', 'config' => ['access_token' => 'token', 'cloud_id' => 'cloud-1', 'expires_at' => now()->addHour()->timestamp]]);
    $tempo = Integration::factory()->create(['type' => 'tempo', 'config' => ['api_token' => 'tempo-token', 'jira_integration_id' => $jira->id, 'sync_to_timatic' => true, 'worklog_sync_updated_since' => 1794870000000, 'worklog_sync_deleted_since' => 1794870000000]]);
    $budget = Budget::factory()->has(BudgetVersion::factory()->state(['effective_from' => now()->subYear(), 'effective_to' => null]))->create();
    ProjectMapping::query()->create(['integration_id' => $jira->id, 'project_key' => 'ACME', 'project_name' => 'Acme', 'customer_id' => $budget->customer_id, 'budget_id' => $budget->id]);
    $user = User::factory()->create(['email' => 'ann@example.com']);
    MockClient::global([
        GetWorklogsRequest::class => MockResponse::make(['metadata' => ['count' => 1, 'offset' => 0, 'limit' => 1000], 'results' => [[
            'tempoWorklogId' => 70002,
            'issue' => ['id' => 21840],
            'timeSpentSeconds' => 5400,
            'startDateTimeUtc' => '2026-11-18T08:00:00Z',
            'description' => 'Fixed the login',
            'updatedAt' => '2026-11-18T12:00:00Z',
            'author' => ['accountId' => 'acc-1'],
        ]]]),
        GetDeletedWorklogsRequest::class => MockResponse::make(['metadata' => ['count' => 0], 'results' => []]),
        GetIssuesRequest::class => MockResponse::make(['issues' => [[
            'id' => '21840',
            'key' => 'ACME-12',
            'fields' => ['summary' => 'Login fails on Safari', 'issuetype' => ['name' => 'Bug'], 'created' => '2026-09-01T10:00:00.000+0000'],
        ]]]),
        GetUserByAccountIdRequest::class => MockResponse::make(['accountId' => 'acc-1', 'emailAddress' => 'ann@example.com']),
    ]);

    // When
    $this->artisan('tempo:sync-worklogs')->assertSuccessful();

    // Then
    $entry = Entry::query()->sole();
    expect($entry->external_id)->toBe('70002')
        ->and($entry->ticket_number)->toBe('ACME-12')
        ->and($entry->ticket_title)->toBe('Login fails on Safari')
        ->and($entry->ticket_type)->toBe('Bug')
        ->and($entry->customer_id)->toBe($budget->customer_id)
        ->and($entry->budget_id)->toBe($budget->id)
        ->and($entry->user_id)->toBe($user->id)
        ->and($entry->description)->toBe('Fixed the login')
        ->and($entry->started_at->toIso8601String())->toBe('2026-11-18T08:00:00+00:00')
        ->and($entry->ended_at->toIso8601String())->toBe('2026-11-18T09:30:00+00:00')
        ->and($entry->minutes_spent)->toBe(90)
        ->and($tempo->refresh()->config['worklog_sync_updated_since'])->toBe(1795003200000)
        ->and($tempo->config['worklog_sync_deleted_since'])->toBe(1794870000000);
});

it('updates the entry of a worklog that was changed in Tempo', function () {
    // Given
    $jira = Integration::factory()->create(['type' => 'jira', 'config' => ['access_token' => 'token', 'cloud_id' => 'cloud-1', 'expires_at' => now()->addHour()->timestamp]]);
    Integration::factory()->create(['type' => 'tempo', 'config' => ['api_token' => 'tempo-token', 'jira_integration_id' => $jira->id, 'sync_to_timatic' => true, 'worklog_sync_updated_since' => 1794873600000, 'worklog_sync_deleted_since' => 1794873600000]]);
    $budget = Budget::factory()->has(BudgetVersion::factory()->state(['effective_from' => now()->subYear(), 'effective_to' => null]))->create();
    ProjectMapping::query()->create(['integration_id' => $jira->id, 'project_key' => 'ACME', 'project_name' => 'Acme', 'customer_id' => $budget->customer_id, 'budget_id' => $budget->id]);
    User::factory()->create(['email' => 'ann@example.com']);
    $entry = Entry::factory()->create(['external_id' => '70002', 'description' => 'Old description', 'started_at' => now()->subDay()]);
    MockClient::global([
        GetWorklogsRequest::class => MockResponse::make(['metadata' => ['count' => 1], 'results' => [[
            'tempoWorklogId' => 70002,
            'issue' => ['id' => 21840],
            'timeSpentSeconds' => 7200,
            'startDateTimeUtc' => now()->subDay()->setTime(8, 0)->toIso8601ZuluString(),
            'description' => 'New description',
            'updatedAt' => '2026-11-18T12:00:00Z',
            'author' => ['accountId' => 'acc-1'],
        ]]]),
        GetDeletedWorklogsRequest::class => MockResponse::make(['metadata' => ['count' => 0], 'results' => []]),
        GetIssuesRequest::class => MockResponse::make(['issues' => [[
            'id' => '21840',
            'key' => 'ACME-12',
            'fields' => ['summary' => 'Login fails on Safari', 'issuetype' => ['name' => 'Bug'], 'created' => '2026-09-01T10:00:00.000+0000'],
        ]]]),
        GetUserByAccountIdRequest::class => MockResponse::make(['accountId' => 'acc-1', 'emailAddress' => 'ann@example.com']),
    ]);

    // When
    $this->artisan('tempo:sync-worklogs')->assertSuccessful();

    // Then
    expect(Entry::query()->count())->toBe(1)
        ->and($entry->refresh()->description)->toBe('New description')
        ->and($entry->minutes_spent)->toBe(120);
});

it('updates the entry of a worklog that was changed in Tempo after its month was closed', function () {
    // Given
    $jira = Integration::factory()->create(['type' => 'jira', 'config' => ['access_token' => 'token', 'cloud_id' => 'cloud-1', 'expires_at' => now()->addHour()->timestamp]]);
    Integration::factory()->create(['type' => 'tempo', 'config' => ['api_token' => 'tempo-token', 'jira_integration_id' => $jira->id, 'sync_to_timatic' => true, 'worklog_sync_updated_since' => 1794873600000, 'worklog_sync_deleted_since' => 1794873600000]]);
    $budget = Budget::factory()->has(BudgetVersion::factory()->state(['effective_from' => now()->subYear(), 'effective_to' => null]))->create(['started_at' => now()->subYear()]);
    ProjectMapping::query()->create(['integration_id' => $jira->id, 'project_key' => 'ACME', 'project_name' => 'Acme', 'customer_id' => $budget->customer_id, 'budget_id' => $budget->id]);
    $user = User::factory()->create(['email' => 'ann@example.com']);
    $startedAt = now()->subMonths(2)->setTime(8, 0);
    $entry = Entry::factory()->for($user)->create(['external_id' => '70002', 'started_at' => $startedAt, 'ended_at' => $startedAt->copy()->addMinutes(30)]);
    MockClient::global([
        GetWorklogsRequest::class => MockResponse::make(['metadata' => ['count' => 1], 'results' => [[
            'tempoWorklogId' => 70002,
            'issue' => ['id' => 21840],
            'timeSpentSeconds' => 27000,
            'startDateTimeUtc' => $startedAt->toIso8601ZuluString(),
            'description' => 'Inschatten en onderzoek',
            'updatedAt' => '2026-11-18T12:00:00Z',
            'author' => ['accountId' => 'acc-1'],
        ]]]),
        GetDeletedWorklogsRequest::class => MockResponse::make(['metadata' => ['count' => 0], 'results' => []]),
        GetIssuesRequest::class => MockResponse::make(['issues' => [[
            'id' => '21840',
            'key' => 'ACME-12',
            'fields' => ['summary' => 'Login fails on Safari', 'issuetype' => ['name' => 'Bug'], 'created' => '2026-09-01T10:00:00.000+0000'],
        ]]]),
        GetUserByAccountIdRequest::class => MockResponse::make(['accountId' => 'acc-1', 'emailAddress' => 'ann@example.com']),
    ]);

    // When
    $this->artisan('tempo:sync-worklogs')->assertSuccessful();

    // Then
    expect($entry->refresh()->minutes_spent)->toBe(450);
});

it('removes the entry of a worklog that was deleted in Tempo', function () {
    // Given
    $jira = Integration::factory()->create(['type' => 'jira', 'config' => ['access_token' => 'token', 'cloud_id' => 'cloud-1', 'expires_at' => now()->addHour()->timestamp]]);
    $tempo = Integration::factory()->create(['type' => 'tempo', 'config' => ['api_token' => 'tempo-token', 'jira_integration_id' => $jira->id, 'sync_to_timatic' => true, 'worklog_sync_updated_since' => 1794873600000, 'worklog_sync_deleted_since' => 1794873600000]]);
    $entry = Entry::factory()->create(['external_id' => '70002', 'started_at' => now()->subDay(), 'ended_at' => now()->subDay()->addHour()]);
    MockClient::global([
        GetWorklogsRequest::class => MockResponse::make(['metadata' => ['count' => 0], 'results' => []]),
        GetDeletedWorklogsRequest::class => MockResponse::make(['metadata' => ['count' => 1, 'limit' => 1000], 'results' => [
            ['deletedAt' => '2026-11-18T13:00:00.000000', 'tempoWorklogId' => '70002', 'jiraWorklogId' => '108746'],
        ]]),
    ]);

    // When
    $this->artisan('tempo:sync-worklogs')->assertSuccessful();

    // Then
    $this->assertSoftDeleted($entry);
    expect($tempo->refresh()->config['worklog_sync_deleted_since'])->toBe(1795006800000);
});

it('keeps an invoiced entry when its worklog is deleted in Tempo', function () {
    // Given
    $jira = Integration::factory()->create(['type' => 'jira', 'config' => ['access_token' => 'token', 'cloud_id' => 'cloud-1', 'expires_at' => now()->addHour()->timestamp]]);
    Integration::factory()->create(['type' => 'tempo', 'config' => ['api_token' => 'tempo-token', 'jira_integration_id' => $jira->id, 'sync_to_timatic' => true, 'worklog_sync_updated_since' => 1794873600000, 'worklog_sync_deleted_since' => 1794873600000]]);
    $entry = Entry::factory()->create(['external_id' => '70002', 'invoiced_at' => now(), 'started_at' => now()->subDay(), 'ended_at' => now()->subDay()->addHour()]);
    MockClient::global([
        GetWorklogsRequest::class => MockResponse::make(['metadata' => ['count' => 0], 'results' => []]),
        GetDeletedWorklogsRequest::class => MockResponse::make(['metadata' => ['count' => 1], 'results' => [
            ['deletedAt' => '2026-11-18T13:00:00.000000', 'tempoWorklogId' => '70002', 'jiraWorklogId' => '108746'],
        ]]),
    ]);

    // When
    $this->artisan('tempo:sync-worklogs')->assertSuccessful();

    // Then
    $this->assertNotSoftDeleted($entry);
});

it('records a worklog on a mirrored issue against the original issue of the other Jira instance', function () {
    // Given
    $pionect = Integration::factory()->create(['type' => 'jira', 'config' => ['access_token' => 'token', 'cloud_id' => 'cloud-1', 'expires_at' => now()->addHour()->timestamp, 'backbone_project_keys' => ['PIO']]]);
    $thesis = Integration::factory()->create(['type' => 'jira', 'config' => []]);
    Integration::factory()->create(['type' => 'tempo', 'config' => ['api_token' => 'tempo-token', 'jira_integration_id' => $pionect->id, 'sync_to_timatic' => true, 'worklog_sync_updated_since' => 1794873600000, 'worklog_sync_deleted_since' => 1794873600000]]);
    $budget = Budget::factory()->has(BudgetVersion::factory()->state(['effective_from' => now()->subYear(), 'effective_to' => null]))->create();
    ProjectMapping::query()->create(['integration_id' => $thesis->id, 'project_key' => 'ABC', 'project_name' => 'Abc', 'customer_id' => $budget->customer_id, 'budget_id' => $budget->id]);
    User::factory()->create(['email' => 'ann@example.com']);
    MockClient::global([
        GetWorklogsRequest::class => MockResponse::make(['metadata' => ['count' => 1], 'results' => [[
            'tempoWorklogId' => 70003,
            'issue' => ['id' => 5001],
            'timeSpentSeconds' => 3600,
            'startDateTimeUtc' => '2026-11-18T08:00:00Z',
            'description' => '',
            'updatedAt' => '2026-11-18T12:00:00Z',
            'author' => ['accountId' => 'acc-1'],
        ]]]),
        GetDeletedWorklogsRequest::class => MockResponse::make(['metadata' => ['count' => 0], 'results' => []]),
        GetIssuesRequest::class => MockResponse::make(['issues' => [[
            'id' => '5001',
            'key' => 'PIO-7',
            'fields' => ['summary' => 'Fix login', 'issuetype' => ['name' => 'Task'], 'created' => '2026-09-01T10:00:00.000+0000'],
            'properties' => ['k15t.backbone.syncinfo' => ['remoteIssueKey' => ['ABC-42']]],
        ]]]),
        GetUserByAccountIdRequest::class => MockResponse::make(['accountId' => 'acc-1', 'emailAddress' => 'ann@example.com']),
    ]);

    // When
    $this->artisan('tempo:sync-worklogs')->assertSuccessful();

    // Then
    $entry = Entry::query()->sole();
    expect($entry->ticket_number)->toBe('ABC-42')
        ->and($entry->ticket_id)->toBe('ABC-42')
        ->and($entry->ticket_title)->toBe('Fix login')
        ->and($entry->customer_id)->toBe($budget->customer_id)
        ->and($entry->budget_id)->toBe($budget->id);
});

it('remembers the Jira account and project of a skipped worklog as the ones that still need a mapping', function () {
    // Given
    $jira = Integration::factory()->create(['type' => 'jira', 'config' => ['access_token' => 'token', 'cloud_id' => 'cloud-1', 'expires_at' => now()->addHour()->timestamp]]);
    $tempo = Integration::factory()->create(['type' => 'tempo', 'config' => ['api_token' => 'tempo-token', 'jira_integration_id' => $jira->id, 'sync_to_timatic' => true, 'worklog_sync_updated_since' => 1794873600000, 'worklog_sync_deleted_since' => 1794873600000]]);
    ProjectMapping::query()->create(['integration_id' => $jira->id, 'project_key' => 'OTHER', 'project_name' => 'Other']);
    MockClient::global([
        GetWorklogsRequest::class => MockResponse::make(['metadata' => ['count' => 1], 'results' => [[
            'tempoWorklogId' => 70003,
            'issue' => ['id' => 21840],
            'timeSpentSeconds' => 3600,
            'startDateTimeUtc' => '2026-11-18T08:00:00Z',
            'description' => 'Fixed the login',
            'updatedAt' => '2026-11-18T12:00:00Z',
            'author' => ['accountId' => 'acc-1'],
        ]]]),
        GetDeletedWorklogsRequest::class => MockResponse::make(['metadata' => ['count' => 0], 'results' => []]),
        GetIssuesRequest::class => MockResponse::make(['issues' => [[
            'id' => '21840',
            'key' => 'ACME-12',
            'fields' => ['summary' => 'Login fails on Safari', 'issuetype' => ['name' => 'Bug'], 'created' => '2026-09-01T10:00:00.000+0000'],
        ]]]),
        GetUserByAccountIdRequest::class => MockResponse::make(['accountId' => 'acc-1', 'displayName' => 'Ann Smith']),
    ]);

    // When
    $this->artisan('tempo:sync-worklogs')->assertSuccessful();

    // Then
    expect(Entry::query()->count())->toBe(0)
        ->and($tempo->refresh()->config['worklog_skipped_user_mapping_ids'])->toBe([UserMapping::query()->where('display_name', 'Ann Smith')->sole()->id])
        ->and($tempo->config['worklog_skipped_project_mapping_ids'])->toBe([ProjectMapping::query()->where(['integration_id' => $jira->id, 'project_key' => 'ACME'])->sole()->id]);
});

it('remembers the unmapped project of a mirrored issue in the Jira instance of the original, without adding it to the linked one', function () {
    // Given
    $pionect = Integration::factory()->create(['type' => 'jira', 'config' => ['access_token' => 'token', 'cloud_id' => 'cloud-1', 'expires_at' => now()->addHour()->timestamp, 'backbone_project_keys' => ['PIO']]]);
    $thesis = Integration::factory()->create(['type' => 'jira', 'config' => []]);
    $tempo = Integration::factory()->create(['type' => 'tempo', 'config' => ['api_token' => 'tempo-token', 'jira_integration_id' => $pionect->id, 'sync_to_timatic' => true, 'worklog_sync_updated_since' => 1794873600000, 'worklog_sync_deleted_since' => 1794873600000]]);
    $original = ProjectMapping::query()->create(['integration_id' => $thesis->id, 'project_key' => 'ABC', 'project_name' => 'Abc']);
    User::factory()->create(['email' => 'ann@example.com']);
    MockClient::global([
        GetWorklogsRequest::class => MockResponse::make(['metadata' => ['count' => 1], 'results' => [[
            'tempoWorklogId' => 70003,
            'issue' => ['id' => 5001],
            'timeSpentSeconds' => 3600,
            'startDateTimeUtc' => '2026-11-18T08:00:00Z',
            'description' => '',
            'updatedAt' => '2026-11-18T12:00:00Z',
            'author' => ['accountId' => 'acc-1'],
        ]]]),
        GetDeletedWorklogsRequest::class => MockResponse::make(['metadata' => ['count' => 0], 'results' => []]),
        GetIssuesRequest::class => MockResponse::make(['issues' => [[
            'id' => '5001',
            'key' => 'PIO-7',
            'fields' => ['summary' => 'ABC-42 Fix login', 'issuetype' => ['name' => 'Task'], 'created' => '2026-09-01T10:00:00.000+0000'],
            'properties' => ['k15t.backbone.syncinfo' => ['remoteIssueKey' => ['ABC-42']]],
        ]]]),
        GetUserByAccountIdRequest::class => MockResponse::make(['accountId' => 'acc-1', 'emailAddress' => 'ann@example.com']),
    ]);

    // When
    $this->artisan('tempo:sync-worklogs')->assertSuccessful();

    // Then
    expect($tempo->refresh()->config['worklog_skipped_project_mapping_ids'])->toBe([$original->id])
        ->and(ProjectMapping::query()->where('integration_id', $pionect->id)->count())->toBe(0);
});

it('books a worklog on the customer and budget of the epic of its issue when the project is mapped per epic', function () {
    // Given
    $jira = Integration::factory()->create(['type' => 'jira', 'config' => ['access_token' => 'token', 'cloud_id' => 'cloud-1', 'expires_at' => now()->addHour()->timestamp]]);
    Integration::factory()->create(['type' => 'tempo', 'config' => ['api_token' => 'tempo-token', 'jira_integration_id' => $jira->id, 'sync_to_timatic' => true, 'worklog_sync_updated_since' => 1794873600000, 'worklog_sync_deleted_since' => 1794873600000]]);
    $supportBudget = Budget::factory()->has(BudgetVersion::factory()->state(['effective_from' => now()->subYear(), 'effective_to' => null]))->create();
    $customerBudget = Budget::factory()->has(BudgetVersion::factory()->state(['effective_from' => now()->subYear(), 'effective_to' => null]))->create();
    ProjectMapping::query()->create(['integration_id' => $jira->id, 'project_key' => 'SUP', 'project_name' => 'Support', 'customer_id' => $supportBudget->customer_id, 'budget_id' => $supportBudget->id, 'is_mapped_per_epic' => true]);
    EpicMapping::query()->create(['integration_id' => $jira->id, 'epic_key' => 'SUP-3', 'epic_name' => 'Acme', 'customer_id' => $customerBudget->customer_id, 'budget_id' => $customerBudget->id]);
    User::factory()->create(['email' => 'ann@example.com']);
    MockClient::global([
        GetWorklogsRequest::class => MockResponse::make(['metadata' => ['count' => 1], 'results' => [[
            'tempoWorklogId' => 70004,
            'issue' => ['id' => 21840],
            'timeSpentSeconds' => 3600,
            'startDateTimeUtc' => '2026-11-18T08:00:00Z',
            'description' => '',
            'updatedAt' => '2026-11-18T12:00:00Z',
            'author' => ['accountId' => 'acc-1'],
        ]]]),
        GetDeletedWorklogsRequest::class => MockResponse::make(['metadata' => ['count' => 0], 'results' => []]),
        GetIssuesRequest::class => MockResponse::make(['issues' => [[
            'id' => '21840',
            'key' => 'SUP-12',
            'fields' => ['summary' => 'Website offline', 'issuetype' => ['name' => 'Task', 'hierarchyLevel' => 0], 'created' => '2026-09-01T10:00:00.000+0000', 'parent' => ['key' => 'SUP-3']],
        ]]]),
        GetUserByAccountIdRequest::class => MockResponse::make(['accountId' => 'acc-1', 'emailAddress' => 'ann@example.com']),
    ]);

    // When
    $this->artisan('tempo:sync-worklogs')->assertSuccessful();

    // Then
    $entry = Entry::query()->sole();
    expect($entry->ticket_number)->toBe('SUP-12')
        ->and($entry->customer_id)->toBe($customerBudget->customer_id)
        ->and($entry->budget_id)->toBe($customerBudget->id);
});

it('remembers the epic of a skipped worklog as the one that still needs a mapping when the project is mapped per epic', function () {
    // Given
    $jira = Integration::factory()->create(['type' => 'jira', 'config' => ['access_token' => 'token', 'cloud_id' => 'cloud-1', 'expires_at' => now()->addHour()->timestamp]]);
    $tempo = Integration::factory()->create(['type' => 'tempo', 'config' => ['api_token' => 'tempo-token', 'jira_integration_id' => $jira->id, 'sync_to_timatic' => true, 'worklog_sync_updated_since' => 1794873600000, 'worklog_sync_deleted_since' => 1794873600000]]);
    ProjectMapping::query()->create(['integration_id' => $jira->id, 'project_key' => 'SUP', 'project_name' => 'Support', 'is_mapped_per_epic' => true]);
    User::factory()->create(['email' => 'ann@example.com']);
    MockClient::global([
        GetWorklogsRequest::class => MockResponse::make(['metadata' => ['count' => 1], 'results' => [[
            'tempoWorklogId' => 70005,
            'issue' => ['id' => 21840],
            'timeSpentSeconds' => 3600,
            'startDateTimeUtc' => '2026-11-18T08:00:00Z',
            'description' => '',
            'updatedAt' => '2026-11-18T12:00:00Z',
            'author' => ['accountId' => 'acc-1'],
        ]]]),
        GetDeletedWorklogsRequest::class => MockResponse::make(['metadata' => ['count' => 0], 'results' => []]),
        GetIssuesRequest::class => MockResponse::make(['issues' => [[
            'id' => '21840',
            'key' => 'SUP-12',
            'fields' => ['summary' => 'Website offline', 'issuetype' => ['name' => 'Task', 'hierarchyLevel' => 0], 'created' => '2026-09-01T10:00:00.000+0000', 'parent' => ['key' => 'SUP-3']],
        ]]]),
        GetUserByAccountIdRequest::class => MockResponse::make(['accountId' => 'acc-1', 'emailAddress' => 'ann@example.com']),
    ]);

    // When
    $this->artisan('tempo:sync-worklogs')->assertSuccessful();

    // Then
    expect(Entry::query()->count())->toBe(0)
        ->and($tempo->refresh()->config['worklog_skipped_epic_mapping_ids'])->toBe([EpicMapping::query()->where(['integration_id' => $jira->id, 'epic_key' => 'SUP-3'])->sole()->id])
        ->and($tempo->config['worklog_skipped_project_mapping_ids'])->toBe([]);
});

it('books a worklog on a sub-task on the epic of the parent of that sub-task', function () {
    // Given
    $jira = Integration::factory()->create(['type' => 'jira', 'config' => ['access_token' => 'token', 'cloud_id' => 'cloud-1', 'expires_at' => now()->addHour()->timestamp]]);
    Integration::factory()->create(['type' => 'tempo', 'config' => ['api_token' => 'tempo-token', 'jira_integration_id' => $jira->id, 'sync_to_timatic' => true, 'worklog_sync_updated_since' => 1794873600000, 'worklog_sync_deleted_since' => 1794873600000]]);
    $budget = Budget::factory()->has(BudgetVersion::factory()->state(['effective_from' => now()->subYear(), 'effective_to' => null]))->create();
    ProjectMapping::query()->create(['integration_id' => $jira->id, 'project_key' => 'SUP', 'project_name' => 'Support', 'is_mapped_per_epic' => true]);
    EpicMapping::query()->create(['integration_id' => $jira->id, 'epic_key' => 'SUP-3', 'epic_name' => 'Acme', 'customer_id' => $budget->customer_id, 'budget_id' => $budget->id]);
    User::factory()->create(['email' => 'ann@example.com']);
    $subTask = ['id' => '21841', 'key' => 'SUP-13', 'fields' => ['summary' => 'Restore the backup', 'issuetype' => ['name' => 'Sub-task', 'hierarchyLevel' => -1], 'created' => '2026-09-01T10:00:00.000+0000', 'parent' => ['key' => 'SUP-12']]];
    $story = ['id' => '21840', 'key' => 'SUP-12', 'fields' => ['summary' => 'Website offline', 'issuetype' => ['name' => 'Story', 'hierarchyLevel' => 0], 'created' => '2026-09-01T10:00:00.000+0000', 'parent' => ['key' => 'SUP-3']]];
    MockClient::global([
        GetWorklogsRequest::class => MockResponse::make(['metadata' => ['count' => 1], 'results' => [[
            'tempoWorklogId' => 70006,
            'issue' => ['id' => 21841],
            'timeSpentSeconds' => 3600,
            'startDateTimeUtc' => '2026-11-18T08:00:00Z',
            'description' => '',
            'updatedAt' => '2026-11-18T12:00:00Z',
            'author' => ['accountId' => 'acc-1'],
        ]]]),
        GetDeletedWorklogsRequest::class => MockResponse::make(['metadata' => ['count' => 0], 'results' => []]),
        GetIssuesRequest::class => fn (PendingRequest $request) => MockResponse::make(['issues' => [$request->query()->get('jql') === 'key in ("SUP-12")' ? $story : $subTask]]),
        GetUserByAccountIdRequest::class => MockResponse::make(['accountId' => 'acc-1', 'emailAddress' => 'ann@example.com']),
    ]);

    // When
    $this->artisan('tempo:sync-worklogs')->assertSuccessful();

    // Then
    $entry = Entry::query()->sole();
    expect($entry->ticket_number)->toBe('SUP-13')
        ->and($entry->customer_id)->toBe($budget->customer_id)
        ->and($entry->budget_id)->toBe($budget->id);
});

it('books a worklog on the project mapping when the epic of its issue has no customer and budget', function () {
    // Given
    $jira = Integration::factory()->create(['type' => 'jira', 'config' => ['access_token' => 'token', 'cloud_id' => 'cloud-1', 'expires_at' => now()->addHour()->timestamp]]);
    Integration::factory()->create(['type' => 'tempo', 'config' => ['api_token' => 'tempo-token', 'jira_integration_id' => $jira->id, 'sync_to_timatic' => true, 'worklog_sync_updated_since' => 1794873600000, 'worklog_sync_deleted_since' => 1794873600000]]);
    $supportBudget = Budget::factory()->has(BudgetVersion::factory()->state(['effective_from' => now()->subYear(), 'effective_to' => null]))->create();
    ProjectMapping::query()->create(['integration_id' => $jira->id, 'project_key' => 'SUP', 'project_name' => 'Support', 'customer_id' => $supportBudget->customer_id, 'budget_id' => $supportBudget->id, 'is_mapped_per_epic' => true]);
    EpicMapping::query()->create(['integration_id' => $jira->id, 'epic_key' => 'SUP-3', 'epic_name' => 'Acme']);
    User::factory()->create(['email' => 'ann@example.com']);
    MockClient::global([
        GetWorklogsRequest::class => MockResponse::make(['metadata' => ['count' => 1], 'results' => [[
            'tempoWorklogId' => 70007,
            'issue' => ['id' => 21840],
            'timeSpentSeconds' => 3600,
            'startDateTimeUtc' => '2026-11-18T08:00:00Z',
            'description' => '',
            'updatedAt' => '2026-11-18T12:00:00Z',
            'author' => ['accountId' => 'acc-1'],
        ]]]),
        GetDeletedWorklogsRequest::class => MockResponse::make(['metadata' => ['count' => 0], 'results' => []]),
        GetIssuesRequest::class => MockResponse::make(['issues' => [[
            'id' => '21840',
            'key' => 'SUP-12',
            'fields' => ['summary' => 'Website offline', 'issuetype' => ['name' => 'Task', 'hierarchyLevel' => 0], 'created' => '2026-09-01T10:00:00.000+0000', 'parent' => ['key' => 'SUP-3']],
        ]]]),
        GetUserByAccountIdRequest::class => MockResponse::make(['accountId' => 'acc-1', 'emailAddress' => 'ann@example.com']),
    ]);

    // When
    $this->artisan('tempo:sync-worklogs')->assertSuccessful();

    // Then
    $entry = Entry::query()->sole();
    expect($entry->customer_id)->toBe($supportBudget->customer_id)
        ->and($entry->budget_id)->toBe($supportBudget->id);
});

it('books a worklog on a sub-task of an epic on that epic', function () {
    // Given
    $jira = Integration::factory()->create(['type' => 'jira', 'config' => ['access_token' => 'token', 'cloud_id' => 'cloud-1', 'expires_at' => now()->addHour()->timestamp]]);
    Integration::factory()->create(['type' => 'tempo', 'config' => ['api_token' => 'tempo-token', 'jira_integration_id' => $jira->id, 'sync_to_timatic' => true, 'worklog_sync_updated_since' => 1794873600000, 'worklog_sync_deleted_since' => 1794873600000]]);
    $budget = Budget::factory()->has(BudgetVersion::factory()->state(['effective_from' => now()->subYear(), 'effective_to' => null]))->create();
    ProjectMapping::query()->create(['integration_id' => $jira->id, 'project_key' => 'SUP', 'project_name' => 'Support', 'is_mapped_per_epic' => true]);
    EpicMapping::query()->create(['integration_id' => $jira->id, 'epic_key' => 'SUP-3', 'epic_name' => 'Acme', 'customer_id' => $budget->customer_id, 'budget_id' => $budget->id]);
    User::factory()->create(['email' => 'ann@example.com']);
    $subTask = ['id' => '21841', 'key' => 'SUP-13', 'fields' => ['summary' => 'Restore the backup', 'issuetype' => ['name' => 'Sub-task', 'hierarchyLevel' => -1], 'created' => '2026-09-01T10:00:00.000+0000', 'parent' => ['key' => 'SUP-3']]];
    $epic = ['id' => '21830', 'key' => 'SUP-3', 'fields' => ['summary' => 'Acme', 'issuetype' => ['name' => 'Epic', 'hierarchyLevel' => 1], 'created' => '2026-09-01T10:00:00.000+0000']];
    MockClient::global([
        GetWorklogsRequest::class => MockResponse::make(['metadata' => ['count' => 1], 'results' => [[
            'tempoWorklogId' => 70008,
            'issue' => ['id' => 21841],
            'timeSpentSeconds' => 3600,
            'startDateTimeUtc' => '2026-11-18T08:00:00Z',
            'description' => '',
            'updatedAt' => '2026-11-18T12:00:00Z',
            'author' => ['accountId' => 'acc-1'],
        ]]]),
        GetDeletedWorklogsRequest::class => MockResponse::make(['metadata' => ['count' => 0], 'results' => []]),
        GetIssuesRequest::class => fn (PendingRequest $request) => MockResponse::make(['issues' => [$request->query()->get('jql') === 'key in ("SUP-3")' ? $epic : $subTask]]),
        GetUserByAccountIdRequest::class => MockResponse::make(['accountId' => 'acc-1', 'emailAddress' => 'ann@example.com']),
    ]);

    // When
    $this->artisan('tempo:sync-worklogs')->assertSuccessful();

    // Then
    $entry = Entry::query()->sole();
    expect($entry->ticket_number)->toBe('SUP-13')
        ->and($entry->customer_id)->toBe($budget->customer_id)
        ->and($entry->budget_id)->toBe($budget->id);
});

it('books a worklog on a mirrored issue on the project of the original, also when the linked Jira has that issue key under an epic', function () {
    // Given
    $pionect = Integration::factory()->create(['type' => 'jira', 'config' => ['access_token' => 'token', 'cloud_id' => 'cloud-1', 'expires_at' => now()->addHour()->timestamp, 'backbone_project_keys' => ['PIO']]]);
    $thesis = Integration::factory()->create(['type' => 'jira', 'config' => []]);
    Integration::factory()->create(['type' => 'tempo', 'config' => ['api_token' => 'tempo-token', 'jira_integration_id' => $pionect->id, 'sync_to_timatic' => true, 'worklog_sync_updated_since' => 1794873600000, 'worklog_sync_deleted_since' => 1794873600000]]);
    $originalBudget = Budget::factory()->has(BudgetVersion::factory()->state(['effective_from' => now()->subYear(), 'effective_to' => null]))->create();
    $epicBudget = Budget::factory()->has(BudgetVersion::factory()->state(['effective_from' => now()->subYear(), 'effective_to' => null]))->create();
    $linkedBudget = Budget::factory()->has(BudgetVersion::factory()->state(['effective_from' => now()->subYear(), 'effective_to' => null]))->create();
    ProjectMapping::query()->create(['integration_id' => $thesis->id, 'project_key' => 'ABC', 'project_name' => 'Abc', 'customer_id' => $originalBudget->customer_id, 'budget_id' => $originalBudget->id]);
    ProjectMapping::query()->create(['integration_id' => $pionect->id, 'project_key' => 'ABC', 'project_name' => 'Abc', 'is_mapped_per_epic' => true, 'customer_id' => $linkedBudget->customer_id, 'budget_id' => $linkedBudget->id]);
    EpicMapping::query()->create(['integration_id' => $pionect->id, 'epic_key' => 'ABC-3', 'epic_name' => 'Acme', 'customer_id' => $epicBudget->customer_id, 'budget_id' => $epicBudget->id]);
    User::factory()->create(['email' => 'ann@example.com']);
    $mirror = ['id' => '5001', 'key' => 'PIO-7', 'fields' => ['summary' => 'ABC-12 Fix login', 'issuetype' => ['name' => 'Task', 'hierarchyLevel' => 0], 'created' => '2026-09-01T10:00:00.000+0000'], 'properties' => ['k15t.backbone.syncinfo' => ['remoteIssueKey' => ['ABC-12']]]];
    $sameKey = ['id' => '6001', 'key' => 'ABC-12', 'fields' => ['summary' => 'Website offline', 'issuetype' => ['name' => 'Task', 'hierarchyLevel' => 0], 'created' => '2026-09-01T10:00:00.000+0000', 'parent' => ['key' => 'ABC-3']]];
    $worklog = ['timeSpentSeconds' => 3600, 'startDateTimeUtc' => '2026-11-18T08:00:00Z', 'description' => '', 'updatedAt' => '2026-11-18T12:00:00Z', 'author' => ['accountId' => 'acc-1']];
    MockClient::global([
        GetWorklogsRequest::class => MockResponse::make(['metadata' => ['count' => 2], 'results' => [
            [...$worklog, 'tempoWorklogId' => 70009, 'issue' => ['id' => 5001]],
            [...$worklog, 'tempoWorklogId' => 70010, 'issue' => ['id' => 6001]],
        ]]),
        GetDeletedWorklogsRequest::class => MockResponse::make(['metadata' => ['count' => 0], 'results' => []]),
        GetIssuesRequest::class => fn (PendingRequest $request) => MockResponse::make(['issues' => match ($request->query()->get('jql')) {
            'key = "5001"' => [$mirror],
            'key in ("PIO-7")' => [$mirror],
            default => [$sameKey],
        }]),
        GetUserByAccountIdRequest::class => MockResponse::make(['accountId' => 'acc-1', 'emailAddress' => 'ann@example.com']),
    ]);

    // When
    $this->artisan('tempo:sync-worklogs')->assertSuccessful();

    // Then
    $mirrored = Entry::query()->where('external_id', '70009')->sole();
    expect($mirrored->ticket_number)->toBe('ABC-12')
        ->and($mirrored->ticket_title)->toBe('Fix login')
        ->and($mirrored->budget_id)->toBe($originalBudget->id)
        ->and(Entry::query()->where('external_id', '70010')->sole()->budget_id)->toBe($epicBudget->id);
});
