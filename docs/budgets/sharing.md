# Sharing budgets with the customer

Read this when you change what a customer sees of its budgets without logging in, or which budgets are shown to the customer.

## Goal

A customer wants to see how its hours are spent without a customer portal or an account. Each customer gets at most one secret **share link**, which shows the hours of all its budgets that are shown to the customer. One link per customer means one link to send, and a budget that is added later shows up without a new link. **Shown to the customer** is the only switch for whether a budget is visible. External portals filter on the same flag, so the link and the portals always agree.

## Rules

- **Off until an installation enables it.** `BUDGET_PORTAL_ENABLED=true` turns on the share links and the budget portal, the page they open. While it is off, no link can be created and existing links are refused, but they can still be revoked. Links that were not revoked work again once it is turned back on. The frontend reads the switch as `budgetPortalIsEnabled` from `GET settings`. Tests: `refuses existing and new share links while the budget portal is disabled, but still revokes them`, `returns whether the budget portal is enabled`.
- **The share link only reads.** It sees the customer's active budgets that are shown to the customer, with their periods and time spent totals, never entries, prices, contract or change ids, or the customer's hourly rate. Tests: `lists only the active budgets shown to the customer, whatever the share token filters on`, `reads a budget of its customer with a share token, without prices`, `hides period prices from a share token while users keep seeing them`.
- **Hiding a budget hides it from the link without revoking the link.** Showing it again brings it back on the same link. Test: `hides a budget from the share link while it is hidden from the customer, without revoking the link`.
- **An archived budget drops off the link.** Test: `denies a share token everything but reading the visible budgets of its customer`.
- **The link never reveals which budgets exist.** A budget that is hidden, archived, belongs to another customer or does not exist all get the same refusal. Test: `denies a share token everything but reading the visible budgets of its customer`.
- **Only a hash of the secret is stored.** The secret is shown once when the link is created, and creating a new link invalidates the old one. Tests: `creates a share link and stores only the hash of its token`, `invalidates the previous token when a new share link is created`.
- **The secret sits in the link's fragment**, so it never reaches server or analytics logs, and the frontend sends it as an `Authorization: ShareToken` header, which error trackers and proxies scrub like a bearer token. Test: `creates a share link and stores only the hash of its token`.

## Where in the code

- `app/Http/Controllers/Customers/CustomerShareLinkController.php`, `app/Http/Middleware/RestrictShareTokenToSharedCustomer.php`, `app/Support/Auth/SharedCustomerViewer.php`, the `share_token` guard in `app/Providers/AppServiceProvider.php`
- Tests: `tests/Feature/Customers/ShareLinkTest.php`
