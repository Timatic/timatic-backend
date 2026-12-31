# Time spent totals

Read this when you change the totals per week or month that the dashboards show, for a team, a user or a budget.

## Goal

The team dashboard shows a chart of the time a team spent per week or month, split into internal and billable minutes, and per budget how many minutes remained after each unit. The endpoint exists for that chart. The totals come from a database view over entries that carries the settlement split, so a week or a team can be queried directly and **the totals are always consistent with the entries**.

## Where in the code

- `app/Services/TimeSpentTotalsService.php`, `app/Models/UserCustomerHoursRecord.php` (a database view over entries with the settlement split), `app/Http/Controllers/Reports/GetTimeSpentTotalsController.php`, `app/Http/Controllers/Budgets/GetBudgetTimeSpentTotalsController.php`
- Tests: `tests/Integration/TimeSpentTotalsServiceTest.php`, `tests/Feature/Entries/TimeSpentTotalsEndpointTest.php`, `tests/Feature/Budgets/BudgetTimeSpentTotalsTest.php`
