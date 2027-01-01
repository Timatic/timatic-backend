# Budgets

Read this when you touch anything that creates, changes, archives or reads a budget, or that books hours on one.

## Goal

A budget is allocated time: hours a customer bought, or hours set aside for an internal project. Users book entries on it, and the business needs to know at any moment, and for any past month, how much was bought, used, overrun and left. Two things must stay true:

- **History never changes.** A price or hours change applies from a date forward; every earlier month still reports what was true then. That is why the mutable fields live in [versions](versions.md).
- **Nothing about a period is stored.** [Periods](periods.md) are derived from the budget's start, end, renewal frequency and archive date, so they can never disagree with those fields.

```
Customer
  └── Budget            immutable: type, customer, renewal frequency, start
        └── Version     mutable: title, description, total price, initial minutes; valid from/to
              └── Period   computed renewal window; carries spent minutes and remaining credit
                    └── Entry   consumes minutes spent from the period it starts in
```

The budget type is the template: it lists the renewal frequencies a budget may have and which fields and rules apply (end date, supervisor, contract id, total price, a ticket on every entry), and whether unused hours expire at the end of a [period](periods.md).

## Rules

- **The four immutable fields are silently ignored on update**, not rejected: budget type, customer, renewal frequency and start date. A client that sends them gets a success response and an unchanged budget. Test: `does not update budget fields`.
- **The hourly rate is derived, never entered**: total price of the active version divided by its initial minutes as hours, so a change of price or hours changes the rate from that version on. Test: `returns hourly rate with budget`.
- **Archiving ends a budget early.** The archive date closes the last period, whatever the end date says, so credit stops renewing from that day. Tests: `it can archive budgets and set archived at`, `periods should not be created after budget is archived`.
- **An empty allowed-users list means everyone**, not no one. Test: `stores an entry if the budget has no allowed users`.
- **The id of a budget type comes from its first title and never changes**, because budgets and ledger mappings refer to it. Test: `updates a budget type and keeps its id`.
- **A budget type is archived, never deleted**, because its budgets and their reports keep needing it. Test: `cannot delete a budget type`.
- **The renewal frequencies, total price and expiry of a budget type are locked once a customer has a budget of that type**, archived budgets included, because these settings decide what a customer pays for, and a change of the expiry also alters what earlier months reported. Budgets of the own organisation do not lock it: nobody pays for those. Whoever needs other settings creates a new type and archives the old one. Tests: `refuses to change the financial settings once a customer has a budget of the type`, `still changes the financial settings when only the own organisation has budgets of the type`.

## Where in the code

- `app/Models/Budget.php` (immutable fields, hourly rate, period generation), `app/Models/BudgetType.php`, `app/Http/Controllers/Budgets/BudgetTypeController.php`, `app/Policies/EntryPolicy.php` (allowed users)
- Tests: `tests/Feature/Budgets/StoreTest.php`, `tests/Feature/Budgets/IndexTest.php`, `tests/Feature/Budgets/AssignUsersToBudgetsTest.php`, `tests/Feature/BudgetTypes/StoreTest.php`, `tests/Feature/Entries/StoreTest.php`, `tests/Integration/Entry/HourlyRateTest.php`, `tests/Feature/Periods/GetFromBudgetTest.php`
