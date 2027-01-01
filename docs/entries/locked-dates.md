# Locked dates

Read this when you change how far back a user may create or edit entries, or when finance closes a month.

## Goal

Hours are invoiced per month. Once finance has closed a month, no entry in it may move, and even inside the open month a user may only touch recent days, so forgotten hours get booked promptly instead of months later. The **locked date** is the single moment before which the current user may not create or change entries; every entry check compares against it.

## Rules

- **A default user edits 10 days back (`ENTRIES_LOCKED_AFTER_DAYS`); a user with the previous-month permission edits back to the first of the previous month, or further when the number of days reaches further.** The short window is deliberate: it forces prompt booking. The permission exists for finance and backoffice fixing last month before invoicing. Tests: `returns entry editable date for default users`, `returns entry editable date for users that can update entries from previous month`.
- **The closed month always wins.** No permission reaches into a closed month. Test: `denies to update a two month old entry when edited with proper permissions`.
- **A month closes on a day of the next month, later for privileged users.** Before the closing day (the 6th by default) the previous month is still open; from that day on it is closed. Users with the previous-month permission get the extended closing day (the 15th by default), so they can finish corrections after everyone else is locked out. Tests: `returns closed month date correctly when today is before month end closing day of month`, `returns closed month date correctly when today is after month end closing day of month`.
- **An organisation that does not close its months turns the closing off** with `MONTHS_ARE_CLOSED=false`. The first rule then stands on its own, so `ENTRIES_LOCKED_AFTER_DAYS=365` opens a year for every user. Invoiced entries in that period can then be changed too: only the closed month protected them. Test: `lets every user edit back to the configured number of days when months are not closed`.
- **A Tempo sync ignores the locked date.** Tempo is leading for the hours booked there, so a worklog changed or deleted in Tempo after its month closed still updates the entry; otherwise Timatic and Tempo drift apart without anyone noticing. Only invoiced and corrected entries stay as they are. Test: `updates the entry of a worklog that was changed in Tempo after its month was closed`.

## Where in the code

- `app/Services/EntryLockedDateService.php`, `app/Services/ClosedMonthDateService.php`, `app/Policies/EntryPolicy.php`, `integrations/tempo/src/WorklogImporter.php`, `config/timatic.php` (`entries_locked_after_days`, `months_are_closed`, `month-end_closing_day_of_month`, `extended_closing_day_of_month`)
- Tests: `tests/Unit/Services/EntryLockedDateServiceTest.php`, `tests/Unit/Services/ClosedMonthDateServiceTest.php`, `tests/Feature/Entries/UpdateTest.php`, `tests/Feature/Permissions/MeTest.php` (locked date in the me response), `tests/Integration/Tempo/SyncWorklogsCommandTest.php`
