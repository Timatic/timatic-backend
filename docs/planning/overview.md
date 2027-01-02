# Capacity planning

Read this when you change plans, employment hours or the expected balance of a budget.

## Goal

A team must be able to answer two questions: is everyone planned on the days they work, and will each budget end with too many or too few hours? A plan is an intention and never becomes an entry by itself, so **planned hours and booked hours are never counted for the same day of a budget**. The feature is off unless an installation turns it on with `CAPACITY_PLANNING`.

## Rules

- **A plan is stored as one range; its days follow from the employment hours.** A change of those hours reshapes existing plans immediately, and a plan can be extended over a day off without splitting it. Test: `adds up the planned hours of a budget per month`.
- **A plan never takes more of a day than the employee works that day.** Two plans together may exceed it: that is the overbooking the planning has to show. Test: `adds up the planned hours of a budget per month`.
- **A change of employment hours is a new standard week, not an edit of the old one**, so earlier weeks keep the hours that applied then. An employee without a standard week works on no day at all. Test: `keeps the earlier standard week when the employment hours change`.
- **Only the own organisation can be planned without a budget.** Such a plan takes time of the employee and belongs to no budget. Its description says what it is for. Support for all customers is planned this way: which customer it will be for is unknown beforehand, so it lowers no customer's balance until it is booked. Test: `requires a budget, except for the own organization`.
- **Planned hours count from tomorrow; everything booked counts.** Of today only the booked hours count, so what is planned for today disappears from the balance until it is booked. Test: `adds up the planned hours of a budget per month`.
- **A budget planning month holds planned hours only.** Booked hours, new hours and balances come from the [periods](../budgets/periods.md) of the budget, so the planning and the budget page can never show different numbers. The frontend combines the two. Test: `adds up the planned hours of a budget per month`.
- **Booked hours are shown per period, so only a monthly budget shows them per month.** A yearly or one-time budget shows one total over the past months of its period.
- **Plans follow the balance of the period.** With a running balance all planned hours up to a month come off the balance; when unused hours expire only those since the period started. A period counts from the month it starts in, months are never split.
- **The balance users see is that at the end of the last planned month**, or of the current month when nothing is planned, so it says how the budget stands once everything planned is done. The frontend picks that month.

## Where in the code

- `app/Models/Plan.php`, `app/Models/EmploymentHours.php`, `app/Models/User.php` (employment minutes on a day), `app/Services/BudgetPlanningService.php`, `app/Http/Controllers/Planning/`
- Tests: `tests/Feature/Planning/`
