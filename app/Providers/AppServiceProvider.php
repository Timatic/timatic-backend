<?php

namespace App\Providers;

use App\Integrations\Exports\ExportProviderRegistry;
use App\Integrations\Exports\ExportService;
use App\Integrations\Git\GitProviderRegistry;
use App\Integrations\IntegrationTypeRegistry;
use App\Integrations\Settings\SettingsRegistry;
use App\Integrations\Suggestions\ChromeExtensionSuggestionProvider;
use App\Integrations\Suggestions\SuggestionProviderRegistry;
use App\Integrations\Tickets\TicketProviderRegistry;
use App\Integrations\Tickets\TicketService;
use App\Models\ApiToken;
use App\Models\Customer;
use App\Models\User;
use App\Policies\PermissionPolicy;
use App\Support\Auth\SharedCustomerViewer;
use App\Support\Scramble\QueryBuilderParametersExtractor;
use App\Support\Scramble\RenamePathParametersTransformer;
use BezhanSalleh\FilamentShield\Facades\FilamentShield;
use Dedoc\Scramble\Configuration\ParametersExtractors;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Dedoc\Scramble\Support\OperationExtensions\ParameterExtractor\FormRequestParametersExtractor;
use Dedoc\Scramble\Support\OperationExtensions\ParameterExtractor\PathParametersExtractor;
use Dedoc\Scramble\Support\OperationExtensions\ParameterExtractor\ValidateCallParametersExtractor;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\AnonymousResourceCollection as JsonApiResourceCollection;
use Illuminate\Routing\Route;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use SocialiteProviders\Auth0\Provider as Auth0Provider;
use SocialiteProviders\Azure\Provider as AzureProvider;
use SocialiteProviders\Google\Provider as GoogleProvider;
use SocialiteProviders\Manager\SocialiteWasCalled;
use Spatie\Permission\Models\Permission;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(IntegrationTypeRegistry::class);
        $this->app->singleton(TicketProviderRegistry::class);
        $this->app->singleton(GitProviderRegistry::class);
        $this->app->singleton(TicketService::class);
        $this->app->singleton(ExportProviderRegistry::class);
        $this->app->singleton(ExportService::class);
        $this->app->singleton(SuggestionProviderRegistry::class);
        $this->app->singleton(SettingsRegistry::class);
    }

    public function boot(SuggestionProviderRegistry $suggestionProviders): void
    {
        $suggestionProviders->register('chrome_extension', ChromeExtensionSuggestionProvider::class);

        Gate::policy(Permission::class, PermissionPolicy::class);

        $this->app->booted(function () {
            if (! Schema::hasTable('permissions')) {
                return;
            }

            $shieldKeys = collect(FilamentShield::getAllResourcePermissionsWithLabels())->keys();

            config([
                'filament-shield.custom_permissions' => Permission::whereNotIn('name', $shieldKeys)->pluck('name')->toArray(),
            ]);
        });

        FilamentShield::buildPermissionKeyUsing(function (string $subject, string $affix): string {
            $action = match ($affix) {
                'viewAny', 'view' => 'read',
                'deleteAny' => 'delete',
                'restoreAny' => 'restore',
                'forceDeleteAny' => 'force-delete',
                default => Str::kebab($affix),
            };

            return Str::plural(Str::kebab($subject)).'.'.$action;
        });

        // Keep the camelCase pagination meta the API exposed before the native JsonApiResource
        JsonApiResourceCollection::macro('paginationInformation', function (Request $request, array $paginated, array $default): array {
            // Macros are shared by every JsonResource, so leave non JSON:API collections alone
            if (! $this instanceof JsonApiResourceCollection) { // @phpstan-ignore instanceof.alwaysTrue
                return $default;
            }

            return [
                'links' => $default['links'],
                'meta' => Arr::mapWithKeys($default['meta'], fn (mixed $value, string $key) => [Str::camel($key) => $value]),
            ];
        });

        Relation::enforceMorphMap([
            'user' => User::class,
            'api_token' => ApiToken::class,
        ]);

        $this->bootAuth();

        URL::forceHttps();

        Scramble::configure()
            ->preferPatchMethod()
            // Document includes from each controller's allowedIncludes() only, not every nested relation of the resource
            ->withParametersExtractors(fn (ParametersExtractors $extractors) => $extractors->use([
                PathParametersExtractor::class,
                FormRequestParametersExtractor::class,
                ValidateCallParametersExtractor::class,
                QueryBuilderParametersExtractor::class,
            ]))
            ->withDocumentTransformers(RenamePathParametersTransformer::class)
            ->withDocumentTransformers(function (OpenApi $openApi) {
                $openApi->secure(
                    SecurityScheme::http('bearer')
                );
            });

        Scramble::routes(function (Route $route) {
            return in_array('api', $route->gatherMiddleware());
        });
    }

    private function bootAuth(): void
    {
        Auth::viaRequest('api_token', function (Request $request) {
            $key = $request->bearerToken() ?? $request->header('api-key');

            if ($key === null) {
                return null;
            }

            /** @var ApiToken $token */
            $token = ApiToken::notExpired()
                ->where('key', hash('sha512', $key))
                ->firstOr(fn () => abort(401));

            $token->touchLastUsed();

            return $token->user ?? $token;
        });

        Auth::viaRequest('share_token', function (Request $request) {
            $authorization = (string) $request->header('Authorization');

            if (! config()->boolean('timatic.feature.budget_portal') || ! str_starts_with($authorization, 'ShareToken ')) {
                return null;
            }

            $token = Str::after($authorization, 'ShareToken ');
            $customer = Customer::query()->where('share_token_hash', hash('sha256', $token))->first();

            return $customer === null ? null : new SharedCustomerViewer($customer);
        });

        RateLimiter::for('share-token', function (Request $request): Limit {
            $viewer = $request->user();

            return $viewer instanceof SharedCustomerViewer
                ? Limit::perMinute(120)->by('share-token:'.$viewer->customer->id)
                : Limit::none();
        });

        Event::listen(function (SocialiteWasCalled $event) {
            $event->extendSocialite('azure', AzureProvider::class);
            $event->extendSocialite('auth0', Auth0Provider::class);
            $event->extendSocialite('google', GoogleProvider::class);
        });
    }
}
