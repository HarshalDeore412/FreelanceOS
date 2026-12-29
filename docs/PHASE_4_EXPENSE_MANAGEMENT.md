# Phase 4 — Expense management

## Scope

Migration 007 extends the existing workspace-scoped `expenses` table. It preserves existing descriptions, amounts, dates, categories, project links and notes.

New fields:
- Vendor/payee.
- ISO currency code (INR, USD, GBP, EUR, AUD).
- Tax component, rate and tax amount for reference.
- Payment method and transaction/receipt reference.
- Paid, unpaid and cancelled status.
- Creator and updated timestamp.

Existing rows retain their original amounts and dates and are classified as paid, consistent with the original `spent_on` expense record model. No historical amounts are recalculated.

## User workflow

- Open Expenses from the sidebar.
- Add expense opens a popup form.
- Expenses can be general workspace expenses or linked to a project in the same workspace.
- Search by description, vendor, category or reference.
- Filter by status and date range.
- Edit active expense records.
- Cancel an expense with confirmation. Cancelled rows remain visible and are not deleted.
- The entered amount is the total expense amount including any tax. Tax amount and rate are reference fields and are not added to the total a second time.
- Summaries remain separated by currency; different currencies are never added together.

## Security

- All records are scoped to the active workspace.
- Project IDs are checked against the active workspace.
- CSRF verification and server-side role permissions apply.
- Create, update and cancellation actions are written to the activity log.
- Cancelled records cannot be edited through the expense form.

## Local rollout

1. Pull the latest `main`.
2. Back up the database and verify the backup.
3. Apply `database/migrations/007_expense_management.sql` once.
4. Verify the migration record and new columns.
5. Run PHP lint.
6. Manually test add, edit, filters, cancellation, currency separation and project association.

## Current limitations

- Receipt file uploads are not included yet.
- CSV export and recurring expenses are deferred.
- Tax details are recorded as entered; the module does not calculate recoverable/input GST or accounting treatment.
- Expense totals are operational summaries, not statutory accounting reports.
