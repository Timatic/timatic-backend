# Capacity planning

Read this when you change plans, employment hours or the expected balance of a budget.

## Goal

A team must be able to answer two questions: is everyone planned on the days they work, and will each budget end with too many or too few hours? A plan is an intention and never becomes an entry by itself, so **planned hours and booked hours are never counted for the same day of a budget**. The feature is off unless an installation turns it on with `CAPACITY_PLANNING`.

## Rules

- **A plan is stored as one range; its days follow from the employment hours.** A change of those hours reshapes existing plans immediately, and a plan can be extended over a day off without splitting it. Test: `compares booked and planned hours per month with the hours of a monthly budget`.
- **A plan never takes more of a day than the employee works that day.** Two plans together may exceed it: that is the overbooking the planning has to show. Test: `compares booked and planned hours per month with the hours of a monthly budget`.
- **A change of employment hours is a new standard week, not an edit of the old one**, so earlier weeks keep the hours that applied then. An employee without a standard week works on no day at all. Test: `keeps the earlier standard week when the employment hours change`.
- **Only the own organisation can be planned without a budget.** Such a plan takes time of the employee and belongs to no budget. Test: `requires a budget, except for the own organization`.
- **Booked hours count until yesterday, planned hours from today.** An entry of today is left out until tomorrow, because the plan for today still covers it. Test: `compares booked and planned hours per month with the hours of a monthly budget`.
- **A custom entry counts in the month of its date, also in the future.** It is a settlement and no work, so no plan covers it. Test: `keeps one balance for a one-time budget, with a future settlement`.
- **Every month has its own start balance, new hours, booked and planned hours; what is left of them is the start balance of the next month.** That holds for every budget: a period adds its hours in the month it starts, so a one-time budget gets them once. A month only points to its budget; the title, customer and renewal frequency come from the budget itself. Tests: `compares booked and planned hours per month with the hours of a monthly budget`, `keeps one balance for a one-time budget, with a future settlement`.
- **When unused hours expire, a month in which a period starts begins at zero.** Monthly periods start on the first, so this is exact for them. Months are never split: when a period does start halfway a month (a yearly budget that started mid-month, or [legacy alignment](../budgets/periods.md)), the whole month counts for the new period. Whether hours expire follows from the [budget type](../budgets/periods.md). Tests: `starts every month at zero when unused hours expire`, `adds the hours of a yearly budget in the month it renews`.
- **The balance users see is that at the end of the last planned month**, or of the current month when nothing is planned, so it says how the budget stands once everything planned is done. The frontend picks that month.

## Where in the code

- `app/Models/Plan.php`, `app/Models/EmploymentHours.php`, `app/Models/User.php` (employment minutes on a day), `app/Services/BudgetPlanningService.php`, `app/Http/Controllers/Planning/`
- Tests: `tests/Feature/Planning/`
