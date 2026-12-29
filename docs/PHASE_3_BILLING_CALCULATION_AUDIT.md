# Phase 3 — Billing calculation audit and manual tax treatment

## Scope

This update centralizes quotation and invoice line calculations and supports manual tax treatment per line. Both tax-inclusive and tax-exclusive pricing can be selected on each new quotation or standalone invoice. The Business Settings pricing choice is the default for new documents.

## Manual tax components

Each line item supports:
- No tax
- CGST + SGST
- IGST
- VAT
- Other tax

Enter the combined GST rate for CGST + SGST. The calculation engine splits the calculated tax amount equally between CGST and SGST, assigning any one-paisa rounding remainder to SGST. Select the applicable component manually; the application does not infer intra-state or inter-state treatment from addresses.

Saved active tax rates in Business Settings prefill the editable rate field when a component is selected. The user can override the rate for an individual line.

## Calculation rules

For each line:
1. Gross amount = quantity × unit price, rounded to 2 decimal places.
2. Discount = gross amount × discount percentage, rounded to 2 decimal places.
3. Amount after discount = gross amount − discount.
4. Tax-exclusive: taxable value = amount after discount; tax is calculated on taxable value; line total = taxable value + tax.
5. Tax-inclusive: line total = amount after discount; taxable value = line total ÷ (1 + tax rate); included tax = line total − taxable value.
6. Document totals are sums of individually rounded line values.

The shared implementation is includes/billing.php. Both quotations.php and invoices.php use the same functions.

## Historical records

Migration 006 adds tax_inclusive to quotations and invoices, and tax_component to quotation and invoice line items.

Existing documents keep their recorded monetary totals and line amounts. If an older document has a tax-inclusive value in its business JSON snapshot, migration 006 copies it. If the historical mode is not available, the migration leaves it NULL (unknown) rather than guessing. Existing generic tax line items receive OTHER as their component and are not recalculated.

Quotation-to-invoice conversion copies the quotation's saved tax mode and line item tax component/rate/amounts.

## Payments

Payment recording now locks the invoice row, recalculates the outstanding balance inside the transaction and rejects payments against draft or cancelled invoices. Only sent, partial or overdue invoices can receive payments. The invoice row lock serializes concurrent payment submissions for the same invoice.

## Regression test

Run:

    php tests/billing_calculation_test.php

The test covers inclusive/exclusive calculations, discount ordering, GST split, no-tax lines and document aggregation.

## Migration rollout

1. Pull the latest main branch.
2. Back up the database.
3. Apply database/migrations/006_explicit_tax_treatment.sql exactly once.
4. Confirm version 006_explicit_tax_treatment exists in schema_migrations.
5. Run PHP lint and the billing calculation regression test.
6. Test a tax-inclusive quotation, tax-exclusive quotation, accepted-quotation conversion, standalone invoice and partial/final payments.

Do not rerun migrations 001–005. Do not issue new invoices until migration 006 and the tests have passed.