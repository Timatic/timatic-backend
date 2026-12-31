---
name: timatic-integration
description: "Use when building a new third-party integration for Timatic or working in /integrations/. Integrations are path-based Composer packages under /integrations/{name}/ following the Jira pattern: OAuth 2.0 or API auth, Filament pages, a Saloon connector, and a mapping table linking external resources to Timatic customers and budgets."
---

# Timatic Integration Blueprint

Use skill when user want add new third-party integration to Timatic. Integrations follow Jira OAuth package pattern: path-based composer package under `/integrations/{name}/` with OAuth 2.0, Filament pages, Saloon HTTP connector, and mapping table linking external resource (project, repository, board, etc.) to Timatic customers and/or budgets.

## What to ask before starting

Ask user:
1. **Integration name** — e.g. `bitbucket`, `github`, `gitlab`
2. **Auth method** — OAuth 2.0 (redirect flow) or simple API auth (basic auth / static API token)?
3. **OAuth provider endpoints** — authorization URL, token URL, required scopes *(OAuth only)*
4. **Primary resource to map** — e.g. repositories, boards, projects (what customers/budgets link to)
5. **Map to budgets?** — Jira maps only to customers; some integrations also need budget mapping
6. **Ticket provider?** — Integration also supply tickets/issues to time-entry form? If yes, implement `App\Integrations\Tickets\TicketProviderInterface`

---

## Package structure

```
/integrations/{name}/
├── composer.json
├── config/
│   └── {name}.php
├── database/migrations/
│   └── {date}_create_{name}_{resource}_mappings_table.php
├── routes/
│   └── web.php
└── src/
    ├── ServiceProvider.php
    ├── OAuthService.php
    ├── Connector.php                    # Saloon connector
    ├── Models/
    │   └── {Resource}Mapping.php
    ├── Requests/
    │   └── Get{Resource}sRequest.php
    ├── Http/Controllers/
    │   ├── RedirectController.php
    │   └── CallbackController.php
    └── Filament/Pages/
        ├── SettingsPage.php
        └── {Resource}MappingPage.php
```

Class names carry no provider prefix, the namespace already does; the architecture tests look classes up by these names. A package with several types (see `integrations/CLAUDE.md`) prefixes the classes of its second source, see `MeetConnector`, `MeetSettingsPage` and `MeetSuggestionProvider` in `integrations/google-calendar/`.

---

## Step-by-step checklist

### 1. composer.json (package)
- `name`: `timatic/{name}-integration`
- `autoload.psr-4`: `Timatic\\{Name}\\` → `src/`
- `extra.laravel.providers`: `[ServiceProvider::class]`

### 2. Register in root composer.json
```json
{
  "repositories": [{ "type": "path", "url": "./integrations/{name}" }],
  "require": { "timatic/{name}-integration": "*" }
}
```

### 3. Config file *(OAuth only)*

Only needed for OAuth integrations. See `docs/integration-oauth.md` for config file setup and `mergeConfigFrom` instructions.

**Simple API auth** — no config file needed. All user-supplied values (base URL, credentials, etc.) are stored in `Integration.config` and read in `ServiceProvider::register()` when binding `ApiCredentials`.

### 4. Migration — mapping table
```php
Schema::create('{name}_{resource}_mappings', function (Blueprint $table) {
    $table->id();
    $table->foreignId('integration_id')->constrained()->cascadeOnDelete();
    // provider-specific identifier fields (slug, key, id, etc.)
    $table->string('{resource}_name');
    $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
    $table->foreignId('budget_id')->nullable()->constrained()->nullOnDelete(); // omit if not needed
    $table->timestamps();
    $table->unique(['integration_id', '...identifier...']);
});
```

### 5. Auth strategy

**OAuth 2.0** — follow steps 5a below (Jira/Bitbucket pattern).

**Simple API auth (basic auth / static token)** — skip steps 5a, 6, 7. Instead:
- Create typed `ApiCredentials` readonly class with required fields (e.g. `baseUrl`, `username`, `apiToken`).
- Bind in `ServiceProvider::register()` reading from `Integration::where('type', '{name}')->first()?->config[...] ?? ''`.
- Connector constructor accepts `ApiCredentials`, implements `defaultAuth()` returning appropriate Saloon authenticator (`BasicAuthenticator`, `TokenAuthenticator`, etc.). Keep `defaultHeaders()` for non-auth headers only.
- SettingsPage stores credentials in `Integration.config` (encrypted). No redirect/callback flow.
- See TOPdesk integration (`integrations/topdesk/`) as reference implementation.

For OAuth 2.0 implementation details (OAuthService pattern, controllers, routes), see `docs/integration-oauth.md`.

### 6. Saloon Connector
- Extend `Saloon\Http\Connector`
- **OAuth 2.0**: add `Saloon\Traits\OAuth2\AuthorizationCodeGrant` trait + implement `defaultOauthConfig()`; auth applied via `$connector->authenticate($authenticator)` before sending requests
- **Simple auth**: implement `defaultAuth()` returning the appropriate Saloon authenticator (`TokenAuthenticator` for Bearer, `HeaderAuthenticator` for custom schemes like `Token`, `BasicAuthenticator` for basic auth)
- Base URL: provider API root (use provider-specific identifier, e.g. `cloud_id`, from `integration.config`)
- Paginated endpoints: use a paginator from `saloonphp/pagination-plugin`, never a hand-written loop or page DTO. Put it on the connector (`HasPagination`, see `integrations/rework/`) when the whole API paginates one way, on the request (`HasRequestPagination` + `Paginatable`, see `integrations/tempo/`) when endpoints paginate differently

### 7. Filament pages

**Menu (sub-navigation):**
- `IntegrationResource::getRecordSubNavigation()` builds the menu from the pages the type registered in its ServiceProvider. A page joins the menu by being registered, nothing else.
- Every page defines `public static function getNavigationLabel(): string` with a `nav_label` key from the lang file of the package.
- Never override `getSubNavigation()` or `getSubNavigationPosition()` on a page.
- The menu follows the registration order, so register Settings first.
- An integration with one page shows no menu.

**SettingsPage:**
- `name` field — rename integration.
- Connected callout (workspace/account info)
- Not-connected callout
- "Connect" action → OAuth redirect route
- "Disconnect" action → calls `oauthService->disconnect()`
- "Delete" action —> deletes Integration record
-- For actions, use `$this->redirect(request()->url());` in callback to refresh page.

**MappingPage:**
- `mount()`: sync resources from provider API only when connected and the integration has no mappings yet; after that only the "Refresh" action syncs
- Table columns: identifier, name, customer.name, (budget.title if applicable)
- Bulk action "Assign customer" — always
- Bulk action "Assign budget" — only if budget mapping enabled (budget select lists the budgets of the selected customer via reactive, is `->disabled()` until a customer is chosen, and is cleared when the customer changes; a disabled field is left out of the form data, so read it with `?? null`)
- Row action `assign` on every row — icon button (`heroicon-o-link`) that opens the form of the bulk action, filled with the values of that row (`->fillForm()`), so one row is linked without selecting it. A click on the row opens it too (`->recordAction('assign')`). Bulk and row action share one private `assignmentSchema()`.
- Filters: one per linked field, never a single "unmapped" filter — `without_customer` (`common.filter_without_customer`, `No customer linked`) and, if budget mapping enabled, `without_budget` (`common.filter_without_budget`, `No budget linked`). Only the filter of the last field a mapping needs is `->default()`: budget when enabled, otherwise customer.
- Header action "Refresh"
- Last sync time: after a successful sync, re-read the integration and merge `{resources}_synced_at` (unix timestamp) into `Integration.config`. Show it under the table heading with `->description(fn () => ...)` as a closure, so the time is current in the response of the "Refresh" action itself: lang key `common.last_synced` (`Last refreshed: :at.`), formatted `d-m-Y H:i` in `config('timatic.preferred_timezone')`. Return `null` while no time is stored. See `integrations/jira/src/Filament/Pages/ProjectMappingPage.php`.

### 8. ServiceProvider
```php
// register(): the order of the pages is the order of the menu
$types->register('{name}', [
    '{name}.settings'    => SettingsPage::class,
    '{name}.{resources}' => {Resource}MappingPage::class,
]);
// The integration opens on the first registered page. To open on another one:
// ->landingPage(fn (): string => {Resource}MappingPage::class)

// boot()
$this->loadMigrationsFrom(__DIR__.'/../database/migrations');
$this->loadRoutesFrom(__DIR__.'/../routes/web.php');
$this->mergeConfigFrom(__DIR__.'/../config/{name}.php', '{name}');
$this->loadTranslationsFrom(__DIR__.'/../resources/lang', '{name}');
// optional: $ticketProviders->register('{name}', TicketProvider::class);
```

---

## Optional: TicketProvider

Integration should supply tickets to time-entry form? Add `src/TicketProvider.php` implementing `App\Integrations\Tickets\TicketProviderInterface`. Other capabilities follow the same shape: `GitProvider`, `ExportProvider`, `SuggestionProvider`, each implementing the interface in `app/Integrations/{Git,Exports,Suggestions}/`.
```php
public function fetchTickets(?Customer $customer, ?string $search, ?User $user): Collection;
public static function fromConfig(array $config): static;
```
Register in ServiceProvider boot: `$ticketProviders->register('{name}', TicketProvider::class)`.

---

## Verification checklist

1. `composer update` — package installs without errors
2. `php artisan migrate` — mapping table created
3. Create Integration with `type = {name}` in Filament
4. Click Connect → OAuth consent screen opens
5. After authorization → redirect back, status shows Connected
6. Navigate to mapping page → resources load from API
7. Assign customer (+ budget if applicable) to resource
8. Verify `{name}_{resource}_mappings` table has correct values
