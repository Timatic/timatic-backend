# Periods

Read this when you change how periods are derived, when an entry is counted in a period, or anything that shows remaining minutes or credit.

## Goal

A period is one renewal window of a budget: the hours of the active version are available in it, and it never takes over hours from another period. Unless unused hours expire, the budget also has a running balance over all its periods. Periods are computed from the budget every time they are needed, so **a budget and its periods can never disagree**, and a change to a start, end or archive date reshapes the periods immediately. A one-time budget is the degenerate case with a single period from start to end.

## Rules

- **Periods run one renewal step past today.** A user who creates a budget version starting in the next period must see it in effect, otherwise they cannot tell whether the new version was saved. Beyond that step a long-running budget produces no future periods, unless a later date is asked for, as the [planning](../planning/overview.md) does. Tests: `the last period of a budget with a monthly renewal frequency should end when the budget ends`, `gives the periods and their balance up to a later date`.
- **Monthly periods align to calendar months by default**, with a partial first period for a budget starting mid-month. Legacy alignment (the `align_periods_to_month_start` flag off) keeps the start's day of month for every period, for tenants whose reporting grew around it. Both modes are supported on purpose. Tests: `a mid-month budget has a partial first period and all subsequent periods start on the first of the month`, `a mid-month budget with legacy period alignment keeps periods on the same day of month`.
- **Boundaries are midnight in the preferred timezone**, across daylight-saving transitions, so a period never starts at 23:00 or 01:00 after a clock change. Tests: `a budget starting on the first of the month in summertime starts each period on the first across DST transitions`, `a mid-month budget has a partial first period and subsequent periods start at 00:00 after the winter to summer DST transition`.
- **The first period also counts entries before the budget's start, the last period also counts entries after its end.** Hours booked slightly outside the budget's dates still land on the budget instead of vanishing. Test: `takes entries before the budget start date and after budget end date into account`.
- **A renewing budget keeps a running balance, unless its budget type lets unused hours expire.** A contract for a number of hours a month is settled over a longer time, so the sum of all hours left and over matters, also across a new year. A prepaid card loses what is left. The setting means nothing for a one-time budget. Test: `keeps a running balance over the periods of a budget unless unused hours expire`.
- **The running balance stands beside a period, never inside it.** A month of 10 hours stays a month of 10 hours, whatever earlier months left; mixing the two confused users. The balance runs up to and including the period, with all of its hours.
- **Every period since the budget's start counts in the balance, also one without entries.** A budget that is entered long after its start therefore has the hours of all those periods in its balance. A custom entry settles them.
- **Changing the setting of a budget type rewrites the balance of past periods**, because nothing about a period is stored. Reports of closed months change with it.
- **Users see a negative balance; only the export for Finance stops at zero.** An overrun budget shows how far it is over. In the ledger of Finance a balance can't be negative, so that export reports the overrun apart from the balance, see [usage](usage.md).

## Where in the code

- `app/Models/Budget.php` (`periods`, `getPeriodAt`), `app/Models/Period.php` (`setAggregates`, `getRemainingMinutes`, `getBalanceMinutes`, `getRemainingCredit`, `travelTo`), `app/Listeners/InvalidatePeriodCache.php`, `config/timatic.php` (`feature.align_periods_to_month_start`, `preferred_timezone`)
- Tests: `tests/Unit/BudgetPeriodsTest.php`, `tests/Feature/Periods/GetFromBudgetTest.php`, `tests/Feature/Periods/BalanceTest.php`, `tests/Feature/Budgets/BudgetPeriodSpentMinutesTest.php`
