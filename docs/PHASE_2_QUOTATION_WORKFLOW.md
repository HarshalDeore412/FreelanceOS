# Phase 2 — Quotation workflow

This milestone introduces workspace-scoped quotations with client selection, line items, tax/discount calculations, unique numbering and a controlled status lifecycle.

## Migration 004
Back up the database and verify the backup before applying the migration. Apply it once only.

```bash
cd /home/FreelanceOS
git pull origin main
mkdir -p ~/FreelanceOS-backups
sudo mysqldump --single-transaction --no-tablespaces freelanceos > ~/FreelanceOS-backups/freelanceos-before-migration004.sql
ls -lh ~/FreelanceOS-backups/freelanceos-before-migration004.sql
```

After confirming a non-empty backup:

```bash
sudo mysql < database/migrations/004_quotation_workflow.sql
```

## Verify
```bash
sudo mysql
```

```sql
USE freelanceos;
SHOW TABLES LIKE 'quotations';
SHOW TABLES LIKE 'quotation_items';
SELECT version, applied_at FROM schema_migrations ORDER BY applied_at;
EXIT;
```

## Browser acceptance tests
1. Pull the latest repository changes and run PHP lint across all PHP files.
2. Open http://localhost:8000/quotations.php as Owner.
3. Confirm the quotation list loads and the create button is visible.
4. Create a draft quotation for an existing client with two line items, quantities, prices, discounts and tax rates.
5. Confirm a unique quotation number is assigned and the draft appears in the list.
6. Refresh and confirm the record and totals persist.
7. Create a second quotation and confirm its number increments without collision.
8. Mark a draft Sent, then Accepted. Confirm invalid transitions are not offered.
9. Sign in as Read-only and confirm creation and status updates are denied server-side.
10. Sign in as Member and confirm allowed create/update permissions match the current role policy.
11. Open a quotation with View / Print. Confirm it shows the captured business/client snapshots and itemized totals. Use Print / Save PDF and inspect the A4 preview.
11. Try invalid values (negative quantity/price/tax, discount above 100%, invalid client ID, invalid dates); server validation must reject them.

## Calculation rules in this milestone
- Line subtotal = quantity × unit price.
- Discount is applied per line before tax.
- Tax-exclusive mode adds tax to the discounted taxable amount.
- Tax-inclusive mode extracts the tax component from the discounted gross line amount.
- Amounts are rounded to two decimal places and persisted in DECIMAL columns.
- Each quotation stores its currency and snapshots of the business and client details as they were when the quotation was created.
- The quotation number is allocated inside a database transaction while locking the business profile sequence row.

Tax rates and tax treatment must be configured appropriately for each service and jurisdiction. The application does not determine legal tax treatment.

## Current limitations
- Quotations are draft-first; status is advanced manually.
- PDF export/print view, revision history, editing, accepted-quotation conversion and invoice generation are later milestones.
- Current currency choices are INR, USD, GBP, EUR and AUD.
- Do not use these quotations as final tax-compliant invoices.