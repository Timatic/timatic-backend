<?php

declare(strict_types=1);

namespace Timatic\AzureDevOps\Http\Controllers;

use App\Models\Integration;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Timatic\AzureDevOps\Jobs\ProcessPullRequestCommentWebhookJob;
use Timatic\AzureDevOps\Jobs\ProcessPullRequestWebhookJob;
use Timatic\AzureDevOps\Jobs\ProcessPushWebhookJob;
use Timatic\AzureDevOps\Jobs\ProcessWorkItemCommentWebhookJob;
use Timatic\AzureDevOps\Models\RepositoryMapping;

class WebhookController extends Controller
{
    public const string SECRET_HEADER = 'X-Timatic-Secret';

    public const array EVENT_TYPES = [
        'git.push' => ProcessPushWebhookJob::class,
        'git.pullrequest.created' => ProcessPullRequestWebhookJob::class,
        'git.pullrequest.updated' => ProcessPullRequestWebhookJob::class,
        'ms.vss-code.git-pullrequest-comment-event' => ProcessPullRequestCommentWebhookJob::class,
        'workitem.commented' => ProcessWorkItemCommentWebhookJob::class,
    ];

    public function __invoke(Request $request, Integration $integration): Response
    {
        $secret = (string) ($integration->config['webhook_secret'] ?? '');

        // Service hooks sign nothing, so the subscription sends a shared secret as a header
        if ($secret === '' || ! hash_equals($secret, (string) $request->header(self::SECRET_HEADER))) {
            abort(403);
        }

        $payload = $request->json()->all();
        $job = self::EVENT_TYPES[$payload['eventType'] ?? ''] ?? null;

        if ($job === null) {
            return response('', 200);
        }

        $repositoryId = $payload['resource']['repository']['id'] ?? $payload['resource']['pullRequest']['repository']['id'] ?? null;

        $mapping = is_string($repositoryId)
            ? RepositoryMapping::where('integration_id', $integration->id)->where('repository_id', $repositoryId)->first()
            : null;

        $job::dispatch($payload, $mapping);

        return response('', 200);
    }
}
