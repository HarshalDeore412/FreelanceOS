# Phase 5 — Financial Reports

## Scope

The Reports page provides a date-filtered financial overview for the current workspace.

- Invoices issued during the selected period, excluding drafts and cancelled invoices.
- Payments collected during the selected period, based on payment date.
- Paid and unpaid expenses during the selected period, excluding cancelled expenses.
- Outstanding invoice balances as of the selected end date.
- Paid expense totals by category and currency.
- Recent payment collections.
- Print-friendly report layout.

## Currency safety

Every financial result is grouped by invoice or expense currency. INR, USD, GBP, EUR and AUD are never added together. The net cash movement shown is a simple operational measure:

`payments received in the period - expenses marked paid in the period`

It is not accounting profit, taxable income, or a bank reconciliation.

## Data and permissions

- Uses existing invoices, payments, expenses, clients and workspace IDs.
- No database migration is required.
- Requires the existing `view` permission.
- Queries are workspace-scoped and use prepared statements.
- Outstanding balance is calculated using payments received on or before the selected end date.

## Local verification

After pulling the changes:

1. Run PHP lint on all PHP files.
2. Open Reports from the sidebar.
3. Check default current-month dates and custom date ranges.
4. Confirm invoices marked Draft or Cancelled are excluded from invoiced totals.
5. Confirm payments are grouped under their invoice currency.
6. Confirm paid and unpaid expenses appear separately; cancelled expenses are excluded.
7. Confirm outstanding balances include invoices issued on or before the selected end date and payments received on or before that date.
8. Confirm different currencies are never summed together.
9. Use Print report and verify the report is readable on A4.

No local runtime or database test is claimed until these checks are run against the user's database.
