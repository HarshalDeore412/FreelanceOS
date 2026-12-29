# Phase 3 — Invoice and Payment Workflow

## Purpose
Extend the existing invoice and payment tables for a complete invoice workflow. Existing financial records are preserved.

## Migration 005
File: `database/migrations/005_invoice_payment_workflow.sql`

Before applying:
1. Take and verify a database backup.
2. Confirm migration 004 is recorded in `schema_migrations`.
3. Apply migration 005 exactly once.
4. Verify the new invoice columns and `invoice_items` table.

The migration adds quotation linkage, currency, discount and grand totals, terms, business/client snapshots, creator attribution, invoice items, and a cancelled status. It backfills existing invoice grand totals from their existing subtotal and tax fields and assigns the workspace default currency.

## Planned application workflow
- Create invoices directly or from accepted quotations.
- Preserve the source quotation and its snapshots.
- Generate invoice numbers from business profile settings.
- Record partial and full payments against invoices.
- Calculate outstanding balance as invoice grand total less recorded payments.
- Print invoices in an A4 layout.

## Important
The migration is a one-time schema change and is not safe to run twice. Take a verified backup first. Application code and local testing are a separate step; do not treat the migration alone as a completed invoice workflow.

## Application implementation

The first application screens are now available:
- `invoices.php`: invoice register, standalone invoice creation, accepted-quotation conversion, payment totals and balance.
- `invoice_view.php`: invoice detail, A4 browser print / Save PDF, payment history and payment recording.
- Navigation links have been added across the main workspace pages.

### Current behavior
- New invoices are saved as drafts and receive the next configured invoice number.
- Accepted quotations can be converted once; their saved line items and business/client snapshots are copied.
- Payments are recorded in the existing `payments` table and cannot exceed the outstanding invoice balance.
- Invoice status becomes Partial or Paid after a payment; draft invoices can be marked Sent or Cancelled.
- Print output uses the browser print dialog; it is not a server-generated PDF download.

### Local verification required
Run PHP lint after pulling. Then test standalone invoice creation, accepted quote conversion, sequential numbering, partial payment, final payment, overpayment rejection, print layout and read-only permissions. Do not issue a real invoice until totals, tax and customer details are verified.
