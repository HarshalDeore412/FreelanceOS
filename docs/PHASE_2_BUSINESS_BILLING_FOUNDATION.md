# Phase 2 — Business profile and billing foundation

This milestone adds the business identity and billing defaults required before quotation and invoice workflows. It is intentionally scoped to the existing workspace; it does not add workspace switching or multi-organization workflows.

## What this migration adds
- One business_profiles row per existing workspace.
- Business legal/display name, contact details and address.
- Country, GSTIN, PAN and tax registration classification.
- Default document currency and reporting currency (INR by default).
- Timezone and financial-year start date.
- Invoice and quotation prefixes and next sequence values.
- Default payment terms and tax-inclusive pricing preference.
- Configurable tax components (CGST, SGST, IGST, VAT and Other), with no assumed tax rates.

Existing leads, clients, projects, tasks and financial records are not rewritten by this migration.

## Before you begin
1. Pull the latest code.
2. Create a database backup outside the repository.
3. Confirm the backup file is non-empty.
4. Apply migration 003 exactly once.

```bash
cd /home/FreelanceOS
git pull origin main
mkdir -p ~/FreelanceOS-backups
sudo mysqldump --single-transaction --no-tablespaces freelanceos > ~/FreelanceOS-backups/freelanceos-before-migration003.sql
ls -lh ~/FreelanceOS-backups/freelanceos-before-migration003.sql
```

Only after confirming a non-zero backup file:

```bash
cd /home/FreelanceOS
sudo mysql < database/migrations/003_business_billing_foundation.sql
```

Do not run this migration again if it has already been applied. It is a one-time schema migration.

## Verify the migration
```bash
sudo mysql
```

```sql
USE freelanceos;
SHOW TABLES LIKE 'business_profiles';
SHOW TABLES LIKE 'business_tax_rates';
SELECT version, applied_at FROM schema_migrations ORDER BY applied_at;
SELECT workspace_id, legal_name, display_name, country_code, default_currency, reporting_currency, financial_year_start_month, financial_year_start_day FROM business_profiles;
EXIT;
```

Expected: both new tables exist; migration 003 appears once; a default profile exists for the current workspace; currency defaults are INR and the financial year begins on 1 April.

## Browser test
1. Sign in as the Owner or Administrator.
2. Open Business settings from the sidebar or visit http://localhost:8000/settings.php.
3. Confirm the existing workspace name appears as the initial legal/display name.
4. Enter your own business details if you are ready. Otherwise use clearly marked test values; do not enter a client's sensitive information.
5. Check country, currency, timezone and financial-year controls.
6. Save and confirm the success message.
7. Refresh the page and confirm the saved values remain.
8. Try invalid email, website URL, currency, prefix, date values and tax rates; invalid values should be rejected.
9. Sign in as a Member or Read-only user and confirm Business settings is not available and direct access is denied.

## Important billing notes
- Currency options currently exposed are INR, USD, GBP, EUR and AUD. Each future financial document must store its own currency.
- Reporting currency is a summary preference; historical invoice/payment amounts must not be silently revalued.
- GST/VAT rates are deliberately not pre-populated. Tax applicability and rates must be confirmed for each service/transaction with a qualified tax professional.
- The numbering prefixes and next sequence values are configuration only. Atomic, collision-safe document number allocation will be implemented with quotation/invoice creation.
- This milestone does not yet issue quotations, invoices, PDFs or receipts.