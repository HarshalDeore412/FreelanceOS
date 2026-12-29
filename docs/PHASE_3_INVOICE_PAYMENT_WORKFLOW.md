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
