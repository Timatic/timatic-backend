# Suggestions

Read this when you change how activities become suggestions, how a suggestion fills in its customer, budget or ticket, or what accepting and dismissing do.

## Goal

A suggestion is a proposed entry for one user on one day: one customer, and a ticket, budget and internal flag that are either known or still unknown. Activities of the same customer chain into one suggestion when nothing contradicts, so a user sees "2h on TIC-1 for X" instead of five fragments. What must stay true: **a suggestion never combines contradicting facts**, and **the user's decision on a suggestion survives every rebuild**: an accepted suggestion is frozen with its entry, a dismissed one stays dismissed.

## Rules

### Chaining activities

- **Same ticket, and budget and internal flag equal or unknown.** In chronological order, each activity joins the day's first suggestion of its customer with the same ticket, or with no ticket when it has none itself, while budget and internal flag are each equal or unknown on one side. Anything else starts a new suggestion. Customerless activities chain with nothing. Tests: `activities with conflicting budgets do not chain even without ticket numbers`, `internal and external activities on the same ticket get separate suggestions`, `an activity with an unknown internal flag chains onto a known one, and the suggestion keeps the flag`, `customerless activities never bundle with each other`.
- **All work on one ticket in a day is one suggestion**, even after work on another ticket in between; the user books a ticket once, not per stretch. Activities still split on another ticket (see [activities](activities.md)), suggestions don't. Test: `work on another ticket in between does not split a ticket into two suggestions`.
- **Ticketless work never joins a ticket; it is one suggestion per customer per day.** Nothing says the work between two tickets belongs to either of them, and a customer can hold unrelated work, such as the own organisation. A guess would put time on the wrong ticket and hand the ticket a budget it doesn't have, while one suggestion of what is left is easy to book or dismiss. The neighbouring work still counts when it runs on without a gap (see [activities](activities.md)). Tests: `ticketless work stays out of the suggestion of a ticket`, `a ticketless activity between two tickets joins neither`, `a ticket does not take the budget of ticketless work`, `ticketless work of a customer is one suggestion, even with work on a ticket in between`.
- **Unknown becomes known from a later activity and is never overwritten.** Tests: `a suggestion takes the ticket id and type from a later activity on the same ticket`, `a budgetless activity chains onto a budgeted activity of the same ticket, and the suggestion keeps the budget`.
- **Parts of one event end up in one suggestion**, recognised by the shared event, even when they were customerless. An event split by stronger evidence (see [activities](activities.md)) must not show up as three proposals. Test: `customerless parts of one split event bundle into one suggestion`.
- **Minutes spent counts overlapping activities once.** Test: `overlapping activities are counted once in the minutes spent`.

### Describing the ticket

- **A suggestion describes its ticket as the ticket system last did.** The id, type and title belong to the ticket, not to the work on it, and sources differ in what they know: a commit arrives with the whole ticket, the browser extension and Claude Code only with its number. Every ticket fetched from a ticket system is therefore remembered under its number, together with the integration it came from (a disconnected ticket system takes its tickets along), and a suggestion offers what is remembered for its ticket number as its ticket, next to the id and type its own events knew. Which activities and suggestions a day has never depends on the ticket system, and a ticket learned later also describes the suggestions that were already there. A renamed ticket keeps its old title until it is fetched again, which the next event on it does after a day (see [events](events.md)); the entry form looks the ticket up and shows the current one. Tests: `includes the ticket of a suggestion as the ticket system last described it`, `resolves a bare issue reference in a commit message against the delivering repository`.

### Learning from an earlier booking

- **An event without a customer takes customer, budget, ticket and internal flag from the latest entry booked on any occurrence of the same sequence**, for example last week's instance of a recurring meeting. An event that knows its customer takes only the budget and ticket it lacks, and only from an entry for that customer. A learned ticket keeps meetings the user books on different tickets apart; it can be outdated when the meeting moves to another ticket, until the user books it there once. Stated assumption: a sequence belongs to one customer. A recurring meeting that alternates customers has not been seen, so the latest booking is the right teacher for every occurrence, including a past day rebuilt after a later booking. Tests: `a customerless event is booked like the previous entry of its event sequence`, `an event takes the budget and ticket it lacks from the previous sequence entry of the same customer`, `an event with a ticket of its own keeps it`, `an event with a customer of its own ignores a previous sequence entry of another customer`.

### Dismissing and accepting

- **Dismissing suppresses the key, not the time.** The dismissed suggestion's customer, budget, ticket and internal flag form a key; every later rebuild of that user-day projects no suggestion with that key, while the activities are still built and saved, so the time stays visible. A suggestion with a different ticket is a different key. Tests: `no suggestion is projected when a dismissed suggestion matches the group key`, `a dismissed suggestion with a different ticket does not suppress the group`, `a dismissed suggestion suppresses its group but the activity is still saved`.
- **Accepting keeps the suggestion; its entry hides it.** Only dismissing soft-deletes. The list leaves out a suggestion that has an entry, so deleting that entry brings the suggestion back at once, and the rebuild that follows refreshes it. Test: `leaves out a suggestion that has an entry until that entry is deleted`.
- **A suggestion proposes a settlement only when it knows one.** With no budget and no internal flag it proposes neither; the user picks budget, internal or paid per hour when accepting. See [entries](../entries/overview.md).

## Where in the code

- `app/Services/SuggestionProjector.php`, `app/Models/EntrySuggestion.php` (`addActivity`, `minutesSpent`, `ticket`), `app/Models/Ticket.php`, `app/Integrations/Tickets/TicketService.php` (`fetchTicketByKey` remembers), `app/Queries/PreviousBookingsOfSequences.php`, `app/Http/Controllers/Suggestions/EntrySuggestionController.php`
- Tests: `tests/Unit/Services/SuggestionProjectorTest.php`, `tests/Unit/Models/EntrySuggestionTest.php`, `tests/Integration/Activity/RebuildUserDayTest.php`, `tests/Feature/EntrySuggestions/IndexTest.php`, `tests/Integration/GitHub/TicketMatchingWebhookJobTest.php`
