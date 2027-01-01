# Budget usage

Read this when you change the monthly usage report, the budget mutation export or anything that reports used, expired or renewed credit per month.

## Goal

Finance needs, per budget and per month, how the credit moved: what the month started with, what was used inside the budget, what was used beyond it, what expired when a period ended, what came in when a period renewed, and what was left. The report is computed from the periods observed at the first and the last day of the month, so **it is reproducible for any past month** without storing anything.

A mutation holds six amounts in credit (money):

| amount | meaning |
| --- | --- |
| start balance | what was left when the month began, before a renewal on the first; for a budget that starts in or with the month, the credit it starts with |
| used credit | credit consumed while the balance was still positive |
| used out of budget | credit consumed after the balance reached zero |
| expired credit | what was left in a period that ended during the month, only when unused hours expire |
| renewed credit | the total price of the version of the new period, when a period after the first one started during the month; with a running balance also the change in value of the hours already in it |
| end balance | what was left when the month ended, before a renewal on the first of the next month |

While a budget stays within its credit, `start balance − used credit − expired credit + renewed credit = end balance`. Overrun is reported separately as used out of budget and never pushes the end balance below zero.

The situations the report covers in one month:

```mermaid
gantt
    title Budget situations in a month (December)
    dateFormat  YYYY-MM-DD
    section One-time budgets
    running through the month        : 2020-11-30, 2021-01-01
    starting mid-month               : 2020-12-15, 2021-01-01
    ending mid-month                 : 2020-11-30, 2020-12-15
    section Monthly renewing
    period aligned to the month      : 2020-12-01, 2020-12-31
    period renewing mid-month (old)  : 2020-11-30, 2020-12-15
    period renewing mid-month (new)  : 2020-12-15, 2021-01-01
    section Yearly renewing
    period spanning the month        : 2020-11-30, 2021-01-01
```

## Rules

- **A month runs from midnight on the first to midnight on the next first, in the preferred timezone.** An entry at midnight on the first, such as a settlement, belongs to the month that starts, in summer and winter time. The entries dump and the monthly summary per user use the same boundaries. Tests: `reports an entry at midnight on the first and the renewal in the month they start`, `books an entry at midnight on the first in the month it starts`, `exports an entry at midnight on the first in the month and year it starts`.
- **A renewal is reported in the month the new period starts, also when that is the first.** The hours of May are May's renewed credit, never part of April's end balance. The first period of a budget is no renewal: its credit is the start balance. Test: `reports an entry at midnight on the first and the renewal in the month they start`.
- **When unused hours expire, whatever a period has left when it ends is expired and the end balance is zero.** The same when a one-time budget ends, or when the budget is archived during the month. Tests: `budget usage service has expire credit for budgets with ended at`, `budget usage service has expire credit for archived budgets`.
- **Without expiry the amounts follow the running balance of the budget, and it never expires, not even when the budget ends or is archived.** The hours stay as the end balance of the last month, because only a settlement with the customer decides what happens to them. Test: `keeps the balance of a budget that ends or is archived`.
- **An overrun is paid from the next renewal.** A renewal brings new hours into the running balance, so Finance books an overrun as used credit as soon as new hours cover them. With calendar months that is the month after the overrun. When the overrun was reported in an earlier month, used out of budget turns negative by the amount that moves to used credit, so the two still sum to the entries. Tests: `lets the balance of calendar months run on from month to month`, `counts usage before and after a renewal once and pays an overrun from the renewed hours`.
- **The running balance is kept in hours, not money.** After a price change those hours are worth the new rate, and the difference is part of the renewed credit. Test: `values the hours in the balance at the new rate from the renewal on`.
- **A renewal inside the month counts both periods**: the old one's usage and expiry, the new one's renewed credit and usage up to the month's end. With monthly periods aligned to the calendar month a renewal falls on the first and the old period belongs to the month before, so both periods only count for yearly budgets and for monthly budgets on legacy alignment. A budget that is archived after the renewal still reports it. Tests: `reports the renewal of a budget that is archived later that month`, `budget that renews during the month has renewed credit`, `correct values are used from start and end periods from budget that renews during the month`.
- **Corrections show as negative usage in the bucket they reverse.** A correction on an overrun budget reduces used out of budget; on a budget still in credit it shows as negative used credit. That is deliberate: the report must sum to the entries. Tests: `budget with negative balance will not report correction entry as used budget`, `budget with negative balance will not report partial correction entry as used budget`, `a correction entry on a new budget should show as used credit`.

## Where in the code

- `app/Services/BudgetUsageService.php`, `app/DataTransferObjects/BudgetMutation.php`, `app/Exports/MonthlyBudgetsExport.php`, `app/Queries/BudgetsRenewingInMonth.php`
- Tests: `tests/Feature/BudgetUsage/RecurringBudgetTest.php`, `tests/Feature/BudgetUsage/RunningBalanceTest.php`, `tests/Feature/BudgetUsage/OutOfBudgetTest.php`, `tests/Feature/BudgetUsage/NegativeUsageTest.php`, `tests/Feature/BudgetUsage/ArchivedBudgetsTest.php`, `tests/Feature/Exports/BudgetMutationsExportTest.php`, `tests/Feature/Exports/MonthBoundariesTest.php`, `integrations/exact-globe/tests/BudgetsExactExportTest.php`
