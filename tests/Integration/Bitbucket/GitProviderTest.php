<?php

declare(strict_types=1);

use App\DataTransferObjects\GitRemote;
use App\Integrations\Git\GitRepositoryService;
use App\Models\Budget;
use App\Models\Customer;
use App\Models\Event;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Timatic\Bitbucket\Models\RepositoryMapping;

uses(RefreshDatabase::class);

it('finds the customer and budget a Bitbucket repository is mapped to', function () {
    // Given
    /** @var Budget $budget */
    $budget = Budget::factory()->create();
    $integration = Integration::create(['title' => 'Bitbucket', 'type' => 'bitbucket', 'config' => []]);
    RepositoryMapping::create([
        'integration_id' => $integration->id,
        'workspace_slug' => 'acme',
        'repository_slug' => 'Shop',
        'repository_name' => 'Shop',
        'customer_id' => $budget->customer_id,
        'budget_id' => $budget->id,
    ]);

    // When
    $mapping = app(GitRepositoryService::class)->findMappingByRemote(GitRemote::fromUrl('git@bitbucket.org:acme/shop.git'));

    // Then
    expect($mapping?->repository)->toBe('bitbucket.org/acme/shop')
        ->and($mapping?->customer_id)->toBe($budget->customer_id)
        ->and($mapping?->budget_id)->toBe($budget->id);
});

it('ignores an archived Bitbucket repository', function () {
    // Given
    /** @var Customer $customer */
    $customer = Customer::factory()->create();
    $integration = Integration::create(['title' => 'Bitbucket', 'type' => 'bitbucket', 'config' => []]);
    RepositoryMapping::create([
        'integration_id' => $integration->id,
        'workspace_slug' => 'acme',
        'repository_slug' => 'shop',
        'repository_name' => 'shop',
        'customer_id' => $customer->id,
        'is_archived' => true,
    ]);

    // When
    $mapping = app(GitRepositoryService::class)->findMappingByRemote(GitRemote::fromUrl('git@bitbucket.org:acme/shop.git'));

    // Then
    expect($mapping)->toBeNull();
});

it('returns the commits and pull request activity Bitbucket delivered for a ticket', function () {
    // Given
    Integration::create(['title' => 'Bitbucket', 'type' => 'bitbucket', 'config' => []]);
    $commit = Event::factory()->create(['source_id' => 'bitbucket', 'event_type_id' => 'commit_created', 'ticket_id' => 'EB-389', 'title' => 'fix: accept a password with spaces']);
    $pullRequest = Event::factory()->create(['source_id' => 'bitbucket', 'event_type_id' => 'pr_approved', 'ticket_id' => 'EB-389']);
    $commitOfAgent = Event::factory()->create(['source_id' => 'bitbucket', 'event_type_id' => 'commit_created_by_agent', 'ticket_id' => 'EB-389', 'title' => 'test: log in with a password with spaces']);
    Event::factory()->create(['source_id' => 'bitbucket', 'event_type_id' => 'commit_created', 'ticket_id' => 'EB-390']);
    Event::factory()->create(['source_id' => 'bitbucket', 'event_type_id' => 'branch_created', 'ticket_id' => 'EB-389']);

    // When
    $actions = app(GitRepositoryService::class)->findTicketActions('EB-389');

    // Then
    expect($actions->pluck('id')->sort()->values()->all())->toBe(['event-'.$commit->id, 'event-'.$pullRequest->id, 'event-'.$commitOfAgent->id])
        ->and($actions->firstWhere('id', 'event-'.$commit->id)?->text)->toBe('fix: accept a password with spaces')
        ->and($actions->firstWhere('id', 'event-'.$commitOfAgent->id)?->text)->toBe('test: log in with a password with spaces')
        ->and($actions->firstWhere('id', 'event-'.$commitOfAgent->id)?->kind)->toBe('commit');
});
