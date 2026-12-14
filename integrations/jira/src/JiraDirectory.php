<?php

namespace Timatic\Jira;

use App\Models\Integration;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Timatic\Jira\DataTransferObjects\JiraIssue;
use Timatic\Jira\DataTransferObjects\JiraUser;
use Timatic\Jira\Models\UserMapping;
use Timatic\Jira\Requests\GetIssuesRequest;
use Timatic\Jira\Requests\GetUserByAccountIdRequest;
use Timatic\Jira\Requests\GetUserByEmailRequest;

/**
 * Looks up issues and accounts of a connected Jira instance for other integrations,
 * so they never deal with Jira's connector, token refresh or requests themselves.
 */
final class JiraDirectory
{
    /** @var array<int, Connector> */
    private array $connectors = [];

    public function __construct(private readonly OAuthService $oauthService) {}

    /** @phpstan-assert-if-true Integration $jira */
    public function isConnected(?Integration $jira): bool
    {
        return Connector::hasCredentials($jira->config ?? []);
    }

    public function findIssueId(Integration $jira, string $issueKey): ?int
    {
        return Cache::rememberForever('jira.issue_id.'.strtoupper($issueKey), function () use ($jira, $issueKey): ?int {
            /** @var array<int, JiraIssue> $issues */
            $issues = $this->connector($jira)->send(new GetIssuesRequest('key = "'.strtoupper($issueKey).'"'))->dto();
            $id = $issues[0]->id ?? null;

            return $id === null ? null : (int) $id;
        });
    }

    /**
     * Projects whose issues are copies that Backbone Issue Sync mirrors from another Jira instance, where the original is leading
     *
     * @return array<int, string>
     */
    public function backboneProjectKeys(Integration $jira): array
    {
        return $jira->config['backbone_project_keys'] ?? [];
    }

    /** The copy of an issue that Backbone Issue Sync mirrors from another Jira instance */
    public function findMirroredIssueId(Integration $jira, string $originalKey): ?int
    {
        $originalKey = strtoupper($originalKey);
        $projects = collect($this->backboneProjectKeys($jira))->map(fn (string $key): string => '"'.$key.'"')->implode(', ');

        $cacheKey = "jira.backbone_copy_id.{$jira->id}.{$originalKey}";
        $cachedId = Cache::get($cacheKey);

        if ($cachedId !== null) {
            return $cachedId === 0 ? null : $cachedId;
        }

        /** @var array<int, JiraIssue> $issues */
        $issues = $this->connector($jira)->send(new GetIssuesRequest('issue.property[k15t.backbone.syncinfo].remoteIssueKey = "'.$originalKey.'" AND project in ('.$projects.')'))->dto();
        $id = isset($issues[0]->id) ? (int) $issues[0]->id : null;
        // A copy only appears once Backbone has synced the original, so a miss is remembered for a while only
        Cache::put($cacheKey, $id ?? 0, $id === null ? now()->addHour() : null);

        return $id;
    }

    /**
     * @param  Collection<int, string>  $issueKeys
     * @return Collection<string, non-falsy-string> the key of the counterpart in another Jira instance per issue key, without the issues Backbone Issue Sync does not mirror
     */
    public function remoteIssueKeys(Integration $jira, Collection $issueKeys): Collection
    {
        return $this->issuesByKey($jira, $issueKeys)
            ->map(fn (JiraIssue $issue): ?string => $issue->remoteIssueKey)
            ->filter();
    }

    /**
     * @param  Collection<int, string>  $issueKeys
     * @return Collection<string, non-falsy-string> the epic key per issue key, without the issues that have no epic
     */
    public function epicKeys(Integration $jira, Collection $issueKeys): Collection
    {
        $issues = $this->issuesByKey($jira, $issueKeys);
        // A sub-task hangs under a story or task that hangs under the epic, or under the epic itself
        $parents = $this->issuesByKey($jira, $issues->where('hierarchyLevel', '<', 0)->pluck('parentKey')->filter());
        $epicKey = fn (?JiraIssue $issue): ?string => $issue !== null && $issue->hierarchyLevel > 0 ? $issue->key : $issue?->parentKey;

        return $issues
            ->map(fn (JiraIssue $issue): ?string => $epicKey($issue->hierarchyLevel < 0 ? $parents->get($issue->parentKey) : $issue))
            ->filter();
    }

    /**
     * @param  Collection<int, string>  $accountIds
     * @return Collection<string, User> keyed by account id, without the accounts that have no Timatic user
     */
    public function timaticUsers(Integration $jira, Collection $accountIds): Collection
    {
        $mappings = UserMapping::query()->where('integration_id', $jira->id)->whereIn('account_id', $accountIds)->get()->keyBy('account_id');

        return $accountIds->unique()
            ->mapWithKeys(function (string $accountId) use ($jira, $mappings): array {
                $existing = $mappings->get($accountId);
                $mapping = $existing !== null
                    ? $this->linkByEmail($existing)
                    : $this->remember($jira, $this->connector($jira)->send(new GetUserByAccountIdRequest($accountId))->dto());

                return [$accountId => $mapping->user];
            })
            ->filter();
    }

    public function findAccountId(Integration $jira, User $user): ?string
    {
        $accountId = UserMapping::query()->where('integration_id', $jira->id)->where('user_id', $user->id)->value('account_id');

        if ($accountId !== null) {
            return $accountId;
        }

        /** @var ?JiraUser $jiraUser */
        $jiraUser = $this->connector($jira)->send(new GetUserByEmailRequest($user->email))->dto();

        return $jiraUser === null ? null : $this->remember($jira, $jiraUser)->account_id;
    }

    /**
     * @param  Collection<int, string>  $issueKeys
     * @return Collection<string, JiraIssue>
     */
    private function issuesByKey(Integration $jira, Collection $issueKeys): Collection
    {
        // In chunks, because the keys travel in the query string
        return $issueKeys->unique()->chunk(100)
            ->flatMap(function (Collection $keys) use ($jira): array {
                /** @var iterable<int, JiraIssue> $issues */
                $issues = (new GetIssuesRequest('key in ("'.$keys->implode('","').'")'))->paginate($this->connector($jira))->items();

                return iterator_to_array($issues, preserve_keys: false);
            })
            ->keyBy(fn (JiraIssue $issue): string => $issue->key);
    }

    private function connector(Integration $jira): Connector
    {
        return $this->connectors[$jira->id] ??= new Connector($this->oauthService->refreshIfExpired($jira)->config);
    }

    private function remember(Integration $jira, JiraUser $user): UserMapping
    {
        $mapping = UserMapping::query()->updateOrCreate(
            ['integration_id' => $jira->id, 'account_id' => $user->accountId],
            ['display_name' => $user->displayName !== '' ? $user->displayName : $user->accountId, 'email' => $user->emailAddress !== '' ? $user->emailAddress : null],
        );

        return $this->linkByEmail($mapping);
    }

    private function linkByEmail(UserMapping $mapping): UserMapping
    {
        if ($mapping->user_id === null && $mapping->email !== null) {
            $mapping->user()->associate(User::query()->where('email', $mapping->email)->first())->save();
        }

        return $mapping;
    }
}
