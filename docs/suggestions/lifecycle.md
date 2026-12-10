# Suggestion lifecycle

Read this when you change when a day is rebuilt, how long raw signals are kept, or how users are reminded.

## Goal

Activities and open suggestions are derived state. They are rebuilt per **user-day** whenever that day's evidence changes, so a late-arriving event or a changed rule never leaves a stale picture, while the user's decisions (entries, dismissals) are the only state that persists.

## Rules

- **A day is rebuilt a minute after its evidence changes.** A new event, or an entry that is saved, moved or deleted, queues a rebuild of every day it touches. The minute lets a burst of events collapse into one rebuild that reads them all. A change arriving while a rebuild runs queues the next one, so it is never lost. Tests: `creating an event dispatches a delayed rebuild for its day`, `saving an entry dispatches a rebuild for its day`, `moving an entry to another day dispatches a rebuild for both days`, `deleting an entry dispatches a rebuild for its day`.
- **A rebuild replaces everything open and keeps everything with an entry.** Open suggestions are removed for good and rebuilt; a suggestion with an entry and its activities survive untouched, so sequence learning keeps finding them. Tests: `rebuilding replaces the previous activities and force-deletes open suggestions of the day`, `an entry blocks its period and entry-backed suggestions and their activities survive the rebuild`.
- **An entry whose suggestion vanished is saved without the link.** A rebuild can remove a suggestion while the user is booking it from a screen loaded earlier. The booked time matters more than the link, so a new entry is stored without it and an updated entry keeps the link it had.
- **Events and activities live 30 days; suggestions live forever.** Events and activities are raw observation of a person's day and are pruned nightly once the day is booked. An accepted suggestion is part of its entry's history and a dismissed one must keep suppressing. A rebuild of a pruned day therefore finds no events and produces nothing. Tests: `deletes events that are older than the retention period`, `deletes activities that are older than the retention period`.
- **Unused suggestions get one gentle reminder a week.** A suggestion is unused while it is open, has no entry of its own and no entry exists for the same user, ticket and day. On Monday a user with unused suggestions from the previous week gets one mail saying that time can still be recorded with little effort. It is not a warning about untracked hours: Timatic reduces the strain of recording time rather than adding noise. An entry booked by hand for the ticket silences the reminder. Tests: `reminds a user of 2 unused suggestions last week`, `does not remind about suggestions when there are manual entries for the same ticket`, `does not remind about a suggestion that was booked`.

## Where in the code

- `app/Listeners/DispatchActivityRebuild.php`, `app/Jobs/RebuildUserDay.php` (a queued job unique per user and day until it starts), `app/Console/Commands/RebundleSuggestionsCommand.php` (rebuilds a date range, for testing rule changes locally), `app/Models/Event.php` and `app/Models/Activity.php` (`RETENTION_DAYS`, `prunable`), `app/Jobs/RemindUsersOfUnusedSuggestions.php`, `app/Queries/UnusedSuggestionsPerWeek.php`, `app/Integrations/Suggestions/`, `routes/console.php` (schedule)
- Tests: `tests/Integration/Activity/DispatchActivityRebuildTest.php`, `tests/Integration/Activity/RebuildUserDayTest.php`, `tests/Integration/RebundleSuggestionsCommandTest.php`, `tests/Feature/Privacy/PruneRawActivityTest.php`, `tests/Integration/RemindUsersOfUnusedSuggestionsTest.php`, `tests/Feature/SuggestionIntegrations/IndexTest.php`
