# Integrations

All third-party integrations (Jira, Bitbucket, …) are path-based Composer packages under `/integrations/{name}/`. Each package:

1. Has a `ServiceProvider` that registers in `IntegrationTypeRegistry` (type string → Filament UI pages) plus one registry per capability it supplies. Each capability lives in `app/Integrations/{Capability}/` with its interface, registry and service; package classes are named after the capability:
   - `Tickets/` — `TicketProviderRegistry` → `TicketProvider implements TicketProviderInterface`
   - `Git/` — `GitProviderRegistry` → `GitProvider implements GitProviderInterface`
   - `Exports/` — `ExportProviderRegistry` → `ExportProvider implements ExportProviderInterface`
   - `Suggestions/` — `SuggestionProviderRegistry` → `SuggestionProvider implements SuggestionProviderInterface`
2. Implements OAuth 2.0 via an `OAuthService` (tokens stored encrypted in `Integration.config`)
3. Has a mapping model (e.g. `ProjectMapping` in Jira) linking provider resources to Timatic customers/budgets
4. Uses Saloon for API requests

A package may register several types when they are sources of the same provider and share its OAuth client, e.g. `google_calendar` and `google_meet`. Each type then has its own settings page and suggestion provider (`MeetSuggestionProvider`), so admins enable and users connect them separately.


## Rules (always enforced)

These apply when reading or writing any code in `/integrations/`:

- **All HTTP calls via Saloon `Request` classes** — no Guzzle, no `Http` facade
- **Every Saloon request implements `createDtoFromResponse()`** returning typed DTOs, never raw arrays
- **A lookup that only enriches an event never stops it from being stored** — when the lookup still fails on the last try of the job, store the event without it (`SyncUserMeetCallsJob`)
- **Connector credentials bound in `ServiceProvider::register()`** via a typed credentials class — `app(Connector::class)` must resolve without manual credential passing

OAuth proxy flow and callback implementation details: see `docs/integration-oauth.md`.
