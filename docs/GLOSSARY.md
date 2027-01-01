# Glossary

One definition per term. Pages in `docs/` use these words and nothing else for the same thing.

## Customers and budgets

- **Customer**: the organisation work is done for. Owns budgets, tracked domains and an optional **account manager** (the user who receives budget mail for the customer).
- **Budget**: allocated time, hours a customer bought or hours set aside for an internal project, bound to one customer and one budget type. Its type, customer, renewal frequency and start are immutable; everything that may change over time lives in budget versions.
- **Budget type**: a template that says what a budget of this kind needs (start and end date, supervisor, contract id, total price, a ticket on every entry) which renewal frequencies it allows, and whether unused hours expire.
- **Renewal frequency**: `monthly`, `yearly` or none. With a frequency the hours renew every period; without one the budget is a single pot for its whole duration (a **one-time budget**).
- **Budget version**: the mutable part of a budget (title, description, total price, initial minutes) valid from an effective-from date until an effective-to date. The version in effect at a moment is the **active version** for that moment.
- **Period**: one renewal window of a budget, computed on demand from the budget's start, end, renewal frequency and archive date. Never stored. A one-time budget has exactly one period.
- **Running balance**: the hours of all periods of a renewing budget up to and including a period, minus the hours booked in them; negative when more was booked. Absent when the budget type lets unused hours expire.
- **Credit**: the money value of remaining hours in a period: remaining minutes, as hours, times the hourly rate of the active version.
- **Mutation**: the per-budget, per-month summary of credit movement: start balance, used credit, used out of budget, expired credit, renewed credit, end balance.
- **Supervisor**: the user responsible for a budget on Timatic's side. Receives budget mail alongside the account manager.
- **Archived budget**: a budget closed early; its last period ends on the archive date and no later periods exist.
- **Shown to the customer**: a budget flag that says whether the customer may see the budget, through its share link or an external portal.
- **Share link**: a secret link, one per customer, that shows the hours of the customer's active budgets that are shown to the customer, without logging in.

## Entries

- **Entry**: a saved record of work: user, customer, ticket, start and end, description, and either a budget, "internal" or neither.
- **Internal**: the settlement of an entry (or suggestion) that no customer pays for: work for the company itself, or work for a customer that is not charged, such as excessive hours or fixing a mistake.
- **Paid per hour**: an **entry** with no budget and not internal. Only a saved entry can be paid per hour; on an event or suggestion a missing budget means the source did not know.
- **Minutes spent**: the number budgets consume. Clock minutes of the entry, raised by overtime percentages where they apply.
- **Correction**: a locked entry with negative minutes that cancels another entry, optionally paired with the entry that replaces it.
- **Locked entry**: an entry that can no longer be changed, either because a correction was made for it or because its date fell behind the locked date.
- **Locked date**: the moment before which the current user may no longer create or change entries.
- **Closed month**: the last month finance has closed. No user can edit entries in or before it.

## Planning

- **Plan**: the intention that a user works a number of hours a day for a customer, on a budget, from a start date until an end date. Not an entry and never turned into one.
- **Employment hours**: the standard week of a user, hours per weekday, valid from an effective-from date until the next one. Not "contract hours": a contract is what a customer has.
- **Working day**: a day on which the employment hours of a user are above zero. A plan only counts on working days.

## Suggestions

- **Source**: where events come from (an integration such as Jira or GitHub, the browser extension, a calendar).
- **Event**: one observed signal that work happened: a commit, an issue transition, a browser focus, a calendar meeting. Has an end or a start, an optional customer, budget and ticket, and an event type.
- **Event type**: the kind of event, either **observed** (something happened) or **planned** (someone intended it, such as a calendar item). Observed types have a **weight**: lower weight is stronger evidence of work; higher weight only fills time that no stronger evidence for that customer covers. Planned work only fills time without any observed work or booked entry.
- **Sequence**: the recurring thing an event is an occurrence of, identified by source plus external id (a recurring calendar meeting is the typical case).
- **Activity**: one stretch of work on one customer (and ticket, when known) that one or more events of the same day support, from any source and of any event type. Projected from the day's events; never edited by hand.
- **Suggestion**: a proposed entry for one user and one day, made of one or more activities that chain together. Accepting it creates an entry, which hides it from the list; dismissing it soft-deletes it.
- **Dismissed suggestion**: a suggestion the user rejected. Its customer, budget, ticket and internal flag form a key; a rebuild projects no new suggestion with that key on that day.
- **Unused suggestion**: an open suggestion of a past week that has no entry for the same ticket on its day. Users get a weekly reminder of these.
- **Rebuild** (of a user-day): throwing away the activities and open suggestions of one user on one day and projecting them again from that day's events.
- **Tracked domain**: a website (host plus optional path) mapped to a customer and optional budget, so the browser extension can label its focus events.
