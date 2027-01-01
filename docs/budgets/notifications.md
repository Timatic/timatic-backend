# Budget notifications

Read this when you change who gets mailed about a budget, when, or what the mail says.

## Goal

The account manager of the customer and the supervisor of the budget must hear about a budget running out before the customer does, and must get a monthly picture of every budget they are responsible for. Two mails serve that: a **usage warning** the moment an entry pushes a period over a threshold, and a **monthly balance overview** on the first of each month.

## Rules

- **One-time budgets warn at 70, 90 and 100 percent; renewing budgets only at 100.** Renewing hours come back next period, so an early warning would only be noise. Tests: `mail for budget usage of one time budget is sent on 70 procent used`, `mail for budget usage of recurring budget is not sent on 70 procent used`, `mail for budget usage of recurring budget is sent on 100 procent used`.
- **The monthly overview flags a budget above 80 percent (one-time) or above 100 percent (renewing).** These differ from the warning thresholds on purpose: the overview is a heads-up, the warning an alarm. Test: `send email`.
- **Percentages count the hours a period can use.** Hours carried over are added to those of the version; a shortage counts as hours already used, so a period can open above zero percent. Test: `hours carried over from earlier periods postpone the warning of a recurring budget`.
- **Editing a budget never sends a warning, on purpose.** Lowering a version's hours can push a period over a threshold, but only an entry triggers the mail. A threshold crossed by the edit itself is not reported afterwards either.

## Where in the code

- `app/Listeners/BudgetUsageWarning.php`, `app/Mail/BudgetUsageWarning.php`, `app/Console/Commands/SendBudgetBalanceOverviewCommand.php`, `app/Mail/BudgetMonthlyBalance.php`, `routes/console.php` (schedule), `config/timatic.php` (`account_management_mail_address`)
- Tests: `tests/Feature/Budgets/BudgetUsageWarningTest.php`, `tests/Feature/Reports/BudgetBalanceOverviewTest.php`
